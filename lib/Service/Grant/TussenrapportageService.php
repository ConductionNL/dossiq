<?php

/**
 * Dossiq Tussenrapportage Service.
 *
 * Interim-report (tussenrapportage) workflow within a grant execution
 * (REQ-SUB-004). Owns auto-creation cadence (jaarlijks/halfjaarlijks),
 * the report status lifecycle, assessment deadline (termijn) binding,
 * approval — which releases conditionally dependent voorschotten — and the
 * partial-approval (gedeeltelijk_goedgekeurd) resubmission path. The
 * cadence and termijn math are pure and unit-tested; persistence delegates
 * to OpenRegister via SettingsService.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Grant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Grant;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TussenrapportageServiceInterface;
use OCA\Dossiq\Service\ConfiguredSchemaLookup;
use OCA\Dossiq\Service\Obligations\CadencePeriods;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\TermTimerService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Interim-report cadence, termijn binding and approval.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
 */
class TussenrapportageService implements TussenrapportageServiceInterface {

	use SearchesObjects;

	/**
	 * Valid report status values.
	 *
	 * @var array<int, string>
	 */
	public const STATUSES = [
		'expected',
		'submitted',
		'in_assessment',
		'approved',
		'rejected',
		'gedeeltelijk_approved',
	];

	/**
	 * Default assessment term for an interim report, in weeks.
	 */
	public const DEFAULT_TERMIJN_WEKEN = 22;

	/**
	 * The package whose case type declares the interim-report cadences.
	 *
	 * @var string
	 */
	private const PACKAGE_ID = 'subsidie';

	/**
	 * The obligation kind an interim report is declared as.
	 *
	 * @var string
	 */
	private const REPORT_KIND = 'interim-report';

	/**
	 * Per assessment status, the operation a failed write is logged under and the sentence it refuses with.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const ASSESSMENT_FAILURES = [
		'approved' => ['approveReport', 'Kon tussenrapportage niet goedkeuren'],
		'gedeeltelijk_approved' => ['partialApprove', 'Kon tussenrapportage niet gedeeltelijk goedkeuren'],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Schema/register bridge.
	 * @param IUserSession $userSession Acting identity source.
	 * @param LoggerInterface $logger Logger.
	 * @param TermTimerService|null $timerService The engine calendar bridge; a
	 *        statutory term end lands on a day the administered calendar works.
	 * @param CadencePeriods|null $cadences The reporting cadences the subsidie
	 *        package declares; read from the shipped package when not given.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?TermTimerService $timerService = null,
		private readonly ?CadencePeriods $cadences = null,
	) {
	}//end __construct()

	/**
	 * Compute the assessment deadline for an interim report (REQ-SUB-004):
	 * the reporting period end plus the regeling-configured term.
	 *
	 * @param DateTimeImmutable $periodEnd The reporting period end.
	 * @param int $termWeken The regeling assessment term.
	 *
	 * @return DateTimeImmutable The assessment deadline, on a working day.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function computeBeoordelingstermijn(DateTimeImmutable $periodEnd, int $termWeken): DateTimeImmutable {
		$termWeken = max(1, $termWeken);
		$deadline = $periodEnd->add(new DateInterval('P' . ($termWeken * 7) . 'D'));

		return ($this->timerService?->rollTermEndFor(date: $deadline) ?? $deadline);
	}//end computeBeoordelingstermijn()

	/**
	 * Compute the reporting-period boundaries for a frequentie within a year
	 * (REQ-SUB-004). The periods are the cadence the `subsidie` package
	 * declares on its `interim-report` obligation kind; a cadence it does not
	 * declare ("on_milestone", "none") yields no automatic periods.
	 *
	 * @param string $frequency The cadence name, as the package declares it.
	 * @param int $year The calendar year.
	 *
	 * @return array<int, array{start: string, eind: string}> The reporting periods.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function periodsForFrequentie(string $frequency, int $year): array {
		$cadences = ($this->cadences ?? new CadencePeriods());
		$declared = ($cadences->declaredFor(packageId: self::PACKAGE_ID, kind: self::REPORT_KIND)[$frequency] ?? []);
		$periods  = $cadences->periodsIn(declared: $declared, year: $year);

		return array_map(
			static fn (array $period): array => ['start' => $period['start'], 'eind' => $period['end']],
			$periods
		);
	}//end periodsForFrequentie()

	/**
	 * Create an interim report in status "expected" (REQ-SUB-004).
	 *
	 * @param string $uitvoeringId The execution id.
	 * @param array<string, mixed> $payload The report properties.
	 *
	 * @return array<string, mixed> The created report record.
	 *
	 * @throws OCSBadRequestException When OpenRegister is unavailable/unconfigured.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-004-tussenrapportage-as-typed-sub-zaak
	 */
	#[Override]
	public function createExpected(string $uitvoeringId, array $payload): array {
		$payload = array_diff_key($payload, CallerIdentity::KEYS);
		[$objectService, $register, $schema] = $this->resolve();

		$record = array_merge(
			$payload,
			[
				'subsidieuitvoering' => $uitvoeringId,
				'status' => 'expected',
				'amendmentNumerator' => 0,
			]
		);

		try {
			return ($this->saveObjectAsArray(objectService: $objectService, register: $register, schema: $schema, object: $record) ?? $record);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: createExpected tussenrapportage failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon tussenrapportage niet aanmaken');
		}
	}//end createExpected()

	/**
	 * Approve an interim report (REQ-SUB-004). Records the assessor (from
	 * session, never the body), the assessment date, and sets the status to
	 * goedgekeurd. The caller surfaces the report id so the voorschot engine
	 * can release conditionally dependent disbursements.
	 *
	 * @param string $reportId The report id.
	 * @param string|null $beoordelingsoordeel Optional assessment narrative.
	 * @param float|null $approvedAmount Optional approved amount.
	 *
	 * @return array<string, mixed> The approved report record.
	 *
	 * @throws OCSBadRequestException When unauthenticated or persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-004-tussenrapportage-as-typed-sub-zaak
	 */
	#[Override]
	public function approveReport(string $reportId, ?string $beoordelingsoordeel = null, ?float $approvedAmount = null): array {
		return $this->assessed(
			reportId: $reportId,
			patch: $this->approvalPatch(beoordelingsoordeel: $beoordelingsoordeel, approvedAmount: $approvedAmount)
		);
	}//end approveReport()

	/**
	 * The patch that approves a report, with the judgement and the amount when given.
	 *
	 * @param string|null $beoordelingsoordeel The judgement, or null.
	 * @param float|null  $approvedAmount      The approved amount, or null.
	 *
	 * @return array<string, mixed> The patch.
	 */
	private function approvalPatch(?string $beoordelingsoordeel, ?float $approvedAmount): array {
		$patch = [
			'status' => 'approved',
			'assessor' => $this->assessorId(),
			'beoordelingsdatum' => (new DateTimeImmutable())->format(DateTimeImmutable::ATOM),
		];
		if ($beoordelingsoordeel !== null) {
			$patch['beoordelingsoordeel'] = $beoordelingsoordeel;
		}

		if ($approvedAmount !== null) {
			$patch['approvedAmount'] = $approvedAmount;
		}

		return $patch;
	}//end approvalPatch()

	/**
	 * Partially approve an interim report with required corrections
	 * (REQ-SUB-004), permitting resubmission and incrementing the amendment
	 * counter.
	 *
	 * @param string $reportId The report id.
	 * @param string $correctionRequest The required-corrections text.
	 * @param int $currentTeller The current amendment count.
	 *
	 * @return array<string, mixed> The updated report record.
	 *
	 * @throws OCSBadRequestException When the corrections text is empty or persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-004-tussenrapportage-as-typed-sub-zaak
	 */
	public function partialApprove(string $reportId, string $correctionRequest, int $currentTeller): array {
		if (trim($correctionRequest) === '') {
			throw new OCSBadRequestException('Een correctieverzoek is verplicht bij gedeeltelijke goedkeuring');
		}

		return $this->assessed(reportId: $reportId, patch: $this->correctionPatch(correctionRequest: $correctionRequest, currentTeller: $currentTeller));
	}//end partialApprove()

	/**
	 * The patch that approves a report in part and asks for a correction.
	 *
	 * @param string $correctionRequest What must be corrected.
	 * @param int    $currentTeller     The current amendment numerator.
	 *
	 * @return array<string, mixed> The patch.
	 */
	private function correctionPatch(string $correctionRequest, int $currentTeller): array {
		return [
			'status' => 'gedeeltelijk_approved',
			'correctionRequest' => $correctionRequest,
			'amendmentNumerator' => ($currentTeller + 1),
			'assessor' => $this->assessorId(),
			'beoordelingsdatum' => (new DateTimeImmutable())->format(DateTimeImmutable::ATOM),
		];
	}//end correctionPatch()

	/**
	 * The signed-in assessor's uid, or a refusal.
	 *
	 * @return string The uid.
	 *
	 * @throws OCSBadRequestException When nobody is signed in.
	 */
	private function assessorId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSBadRequestException('Authenticatie vereist om te beoordelen');
		}

		return $user->getUID();
	}//end assessorId()

	/**
	 * Write an assessment onto a report, or refuse in the assessment's own words.
	 *
	 * @param string               $reportId The report id.
	 * @param array<string, mixed> $patch    The assessment; its `status` names the failure sentence.
	 *
	 * @return array<string, mixed> The stored report, or the patch when nothing was read back.
	 *
	 * @throws OCSBadRequestException When OpenRegister or the schema is missing, or the write fails.
	 */
	private function assessed(string $reportId, array $patch): array {
		[$objectService, $register, $schema] = $this->resolve();
		try {
			return ($this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $reportId,
				changes: $patch
			) ?? $patch);
		} catch (Throwable $e) {
			throw $this->assessmentRefusal(status: $patch['status'], e: $e);
		}
	}//end assessed()

	/**
	 * Log a failed assessment write under its operation, and the refusal in its own words.
	 *
	 * @param string    $status The assessment status written.
	 * @param Throwable $e      Why the write failed.
	 *
	 * @return OCSBadRequestException The refusal to throw.
	 */
	private function assessmentRefusal(string $status, Throwable $e): OCSBadRequestException {
		[$operation, $sentence] = self::ASSESSMENT_FAILURES[$status];
		$this->logger->error('Dossiq subsidie: ' . $operation . ' failed: ' . $e->getMessage());

		return new OCSBadRequestException($sentence);
	}//end assessmentRefusal()

	/**
	 * Resolve the ObjectService and register/schema ids.
	 *
	 * @return array{0: object, 1: string, 2: string} ObjectService, register, schema.
	 *
	 * @throws OCSBadRequestException When OpenRegister is unavailable or unconfigured.
	 */
	private function resolve(): array {
		$lookup = new ConfiguredSchemaLookup(settingsService: $this->settingsService);
		return $lookup->resolve(schemaConfigKey: 'tussenrapportage_schema', unconfiguredMessage: 'Tussenrapportage-schema is niet geconfigureerd');
	}//end resolve()
}//end class
