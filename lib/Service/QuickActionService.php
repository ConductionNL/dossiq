<?php

/**
 * Dossiq KCC Quick-Action Service.
 *
 * Executes the standard KCC handelingen in one step: status terugkoppelen
 * (render a status text for medewerker confirmation), nieuwe zaak (create a
 * case from the contact context), klacht registreren (create an Awb 9:1 klacht
 * case with a six-week deadline), and bel terug inplannen. Doorverbinden is
 * delegated to DoorverbindingService.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\QuickActionServiceInterface;
use OCA\Dossiq\Service\CaseType\CaseTypeReferenceResolver;
use OCA\Dossiq\Service\Support\CastArray;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Executes configured KCC quick-actions against the case register.
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
 */
class QuickActionService implements QuickActionServiceInterface {

	use RequiresObjectService;
	use SearchesObjects;

	/**
	 * Case type identifier used for klacht cases (Awb hoofdstuk 9).
	 *
	 * The register ships the Awb 9:1 complaint type as `klacht-behandeling`
	 * (six weeks, initial status `klacht-ontvangen`). The former code
	 * `klacht_ex_artikel_9_1_awb` named no shipped type, so every complaint
	 * was refused before it was written.
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
	 */
	private const KLACHT_ZAAKTYPE = 'klacht-behandeling';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service.
	 * @param ContactMomentService $contactMomentService The contactmoment service.
	 * @param LoggerInterface $logger The logger.
	 * @param CaseDateNormaliser $dates The one date write path.
	 * @param CaseTypeReferenceResolver $caseTypes The case type code, to its row.
	 * @param TermTimerService|null $timerService The engine calendar bridge; a
	 *        statutory term end lands on a day the administered calendar works.
	 * @param CaseRelationServiceInterface|null $relations Links a complaint to the case it is about, on both sides.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ContactMomentService $contactMomentService,
		private readonly LoggerInterface $logger,
		private readonly CaseDateNormaliser $dates,
		private readonly CaseTypeReferenceResolver $caseTypes,
		private readonly ?TermTimerService $timerService = null,
		private readonly ?CaseRelationServiceInterface $relations = null,
	) {
	}//end __construct()

	/**
	 * Render a "Status terugkoppelen" draft text for medewerker confirmation.
	 *
	 * Returns a draft only; the activity is recorded by the caller after the
	 * medewerker confirms the status was communicated.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array{caseId: string, draftText: string, status: string}
	 *
	 * @throws RuntimeException When the case cannot be loaded.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	public function executeStatusTerugkoppelen(string $caseId): array {
		$case = $this->loadCase(caseId: $caseId);
		$status = (string)($case['status'] ?? 'unknown');
		$title = (string)($case['title'] ?? ($case['titel'] ?? 'uw aanvraag'));

		$draft = sprintf(
			'Uw aanvraag "%s" heeft op dit moment de status: %s. Wij houden u op de hoogte van de voortgang.',
			$title,
			$status,
		);

		return ['caseId' => $caseId, 'draftText' => $draft, 'status' => $status];
	}//end executeStatusTerugkoppelen()

	/**
	 * Create a new case from the KCC contact context.
	 *
	 * @param string $caseType The target case type slug.
	 * @param string $burgerId The identified burger reference.
	 * @param array<string, mixed> $details The intake details (location, etc.).
	 *
	 * @return array{caseId: string}
	 *
	 * @throws RuntimeException When input is invalid or the write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	public function executeNieuweZaak(string $caseType, string $burgerId, array $details): array {
		$caseType = trim($caseType);
		if ($caseType === '') {
			throw new RuntimeException('zaaktype is required');
		}

		$store = $this->resolveCase();

		$record = $this->caseTypeFields(reference: $caseType) + self::callerFields(burgerId: $burgerId) + [
			'startDate' => $this->dates->todayAsCalendarDate(),
			'title' => (string)($details['title'] ?? ('Melding via KCC: ' . $caseType)),
			'description' => (string)($details['description'] ?? ''),
		];

		return ['caseId' => $this->createdCaseId(store: $store, record: $record)];
	}//end executeNieuweZaak()

	/**
	 * Write a new case and answer its id; a failed write is logged.
	 *
	 * @param array{0: object, 1: string, 2: string} $store  The object service, register and case schema.
	 * @param array<string, mixed>                   $record The case to write.
	 *
	 * @return string The new case's id.
	 *
	 * @throws RuntimeException When the write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function createdCaseId(array $store, array $record): string {
		[$objectService, $register, $caseSchema] = $store;
		try {
			$created = ($this->saveObjectAsArray(
				objectService: $objectService,
				write: new ObjectWrite(register: $register, schema: $caseSchema, object: $record)
			) ?? []);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to create case via quick-action: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			throw new RuntimeException('Could not create case');
		}

		return (string)($created['id'] ?? ($created['uuid'] ?? ''));
	}//end createdCaseId()

	/**
	 * Register a klacht as an Awb 9:1 case linked to the original case.
	 *
	 * @param string $caseId The case being complained about (may be empty).
	 * @param string $summary The klacht text.
	 * @param string $burgerId The identified burger reference.
	 *
	 * @return array{klachtCaseId: string, deadline: string}
	 *
	 * @throws RuntimeException When the klacht text is empty or the write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	public function executeKlachtRegistreren(string $caseId, string $summary, string $burgerId): array {
		$summary = $this->requiredKlachtSummary(summary: $summary);

		[$objectService, $register, $caseSchema] = $this->resolveCase();

		$deadline = $this->klachtDeadline();
		$record = $this->klachtRecord(summary: $summary, burgerId: $burgerId, deadline: $deadline);

		try {
			$created = ($this->saveObjectAsArray(
				objectService: $objectService,
				write: new ObjectWrite(register: $register, schema: $caseSchema, object: $record)
			) ?? []);
		} catch (Throwable $e) {
			throw $this->klachtNotRegistered(error: $e);
		}

		$complaintId = (string)($created['id'] ?? ($created['uuid'] ?? ''));
		$this->noteKlachtOnCase(caseId: $caseId, complaintId: $complaintId);
		$this->relateKlachtToCase(caseId: $caseId, complaintId: $complaintId);

		return ['klachtCaseId' => $complaintId, 'deadline' => $deadline];
	}//end executeKlachtRegistreren()

	/**
	 * The klacht text, trimmed, or an error when it is empty.
	 *
	 * @param string $summary The klacht text.
	 *
	 * @return string The trimmed text.
	 *
	 * @throws RuntimeException When the klacht text is empty.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function requiredKlachtSummary(string $summary): string {
		$summary = trim($summary);
		if ($summary === '') {
			throw new RuntimeException('Klacht samenvatting is required');
		}

		return $summary;
	}//end requiredKlachtSummary()

	/**
	 * The klacht decision deadline as a calendar date.
	 *
	 * @return string The deadline.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function klachtDeadline(): string {
		// Awb 9:11: six weeks (42 days) decision term, landing on a day the
		// organisation's calendar calls a working day (Awt art. 1).
		$raw = $this->dates->today()->modify('+42 days');
		return $this->dates->formatCalendarDate(
			moment: ($this->timerService?->rollTermEndFor(date: $raw) ?? $raw)
		);
	}//end klachtDeadline()

	/**
	 * The klacht case record to write.
	 *
	 * @param string $summary The klacht text.
	 * @param string $burgerId The identified burger reference.
	 * @param string $deadline The decision deadline.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function klachtRecord(string $summary, string $burgerId, string $deadline): array {
		return $this->caseTypeFields(reference: self::KLACHT_ZAAKTYPE) + self::callerFields(burgerId: $burgerId) + [
			'startDate' => $this->dates->todayAsCalendarDate(),
			'deadline' => $deadline,
			'title' => 'Klacht (Awb 9:1)',
			'description' => $summary,
		];
	}//end klachtRecord()

	/**
	 * Who called and how, in the case schema's own fields.
	 *
	 * The case schema has no `initiator` or `sourceChannel`: OpenRegister dropped
	 * both on save, so the voorblad never found the caller's cases. The burger
	 * reference is a BSN from the identified call, so the initiator is a person.
	 *
	 * @param string $burgerId The identified burger reference.
	 *
	 * @return array<string, string> The fields.
	 */
	private static function callerFields(string $burgerId): array {
		$fields = ['intakeChannel' => 'phone'];
		if (trim($burgerId) !== '') {
			$fields['initiatorType'] = 'person';
			$fields['initiatorSourceId'] = trim($burgerId);
		}

		return $fields;
	}//end callerFields()

	/**
	 * Log a failed klacht write and describe it as the error to throw.
	 *
	 * @param Throwable $error Why the write failed.
	 *
	 * @return RuntimeException The error.
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function klachtNotRegistered(Throwable $error): RuntimeException {
		$this->logger->error(
			'Dossiq: failed to register klacht: ' . $error->getMessage(),
			['app' => AppIdentity::APP_ID],
		);
		return new RuntimeException('Could not register klacht');
	}//end klachtNotRegistered()

	/**
	 * Record the registered klacht as an activity on the original case, when there is one.
	 *
	 * @param string $caseId The case being complained about (may be empty).
	 * @param string $complaintId The klacht case id (may be empty).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	private function noteKlachtOnCase(string $caseId, string $complaintId): void {
		if ($caseId !== '' && $complaintId !== '') {
			$this->contactMomentService->recordActivity(
				$caseId,
				[
					'type' => 'klacht_geregistreerd',
					'interactionId' => '',
					'employee' => 'KCC',
					'summary' => 'Klacht geregistreerd als zaak ' . $complaintId,
				],
			);
		}
	}//end noteKlachtOnCase()

	/**
	 * Link the klacht to the case it is about, as a related case on both sides.
	 *
	 * The complained-about case is the subject of the klacht (RGBZ aard
	 * `onderwerp`). The klacht stands whether or not the link lands: a refused
	 * link is logged, not thrown.
	 *
	 * @param string $caseId      The case being complained about (may be empty).
	 * @param string $complaintId The klacht case id (may be empty).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md
	 */
	private function relateKlachtToCase(string $caseId, string $complaintId): void {
		if ($caseId === '' || $complaintId === '' || $this->relations === null) {
			return;
		}

		try {
			$result = $this->relations->addRelation(caseId: $complaintId, targetId: $caseId, natureRelationship: 'onderwerp');
		} catch (Throwable $e) {
			$result = ['ok' => false, 'reason' => $e->getMessage()];
		}

		if (($result['ok'] ?? false) !== true) {
			$this->logger->warning(
				'Dossiq: the klacht could not be linked to its case',
				['case' => $caseId, 'klacht' => $complaintId, 'reason' => ($result['reason'] ?? '')]
			);
		}
	}//end relateKlachtToCase()

	/**
	 * Schedule a callback (bel terug inplannen) for the burger.
	 *
	 * @param string $burgerId The identified burger reference.
	 * @param string $window The preferred callback window.
	 *
	 * @return array{burgerId: string, window: string, scheduledAt: string}
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T07
	 */
	public function executeBelTerug(string $burgerId, string $window): array {
		$this->logger->info(
			'Dossiq: callback scheduled',
			[
				'app' => AppIdentity::APP_ID,
				'burgerId' => $burgerId,
				'window' => $window,
			],
		);

		return ['burgerId' => $burgerId, 'window' => $window, 'scheduledAt' => $this->dates->nowAsMoment()];
	}//end executeBelTerug()

	/**
	 * Load a case record by id.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> The case record.
	 *
	 * @throws RuntimeException When the case cannot be loaded.
	 */
	private function loadCase(string $caseId): array {
		if ($caseId === '') {
			throw new RuntimeException('caseId is required');
		}

		[$objectService, $register, $caseSchema] = $this->resolveCase();

		try {
			return $this->toArray(result: $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $caseSchema)));
		} catch (Throwable $e) {
			throw new RuntimeException('Case not found');
		}
	}//end loadCase()

	/**
	 * The case type and opening status a new case is written with.
	 *
	 * The case schema declares both as uuid references. A caller holds a
	 * code (a catalogue identifier, a zaaktype URL or the uuid itself), so it
	 * is resolved here; a code that names no case type is refused before
	 * anything is written. The status is the type's initial status type,
	 * because the type's prefill block fills a form and does not run on a
	 * write.
	 *
	 * @param string $reference The case type code.
	 *
	 * @return array{caseType: string, status?: string} The fields.
	 *
	 * @throws RuntimeException When no case type answers to the code.
	 */
	private function caseTypeFields(string $reference): array {
		$caseType = $this->caseTypes->resolve(reference: $reference);
		$caseTypeId = $this->caseTypes->idOf(caseType: $caseType);
		if ($caseTypeId === '') {
			throw new RuntimeException('No case type answers to "' . $reference . '"');
		}

		$fields = ['caseType' => $caseTypeId];
		$initial = $this->caseTypes->initialStatusOf(caseType: $caseType);
		if ($initial !== '') {
			$fields['status'] = $initial;
		}

		return $fields;
	}//end caseTypeFields()

	/**
	 * Resolve the ObjectService, register and case schema.
	 *
	 * @return array{0: object, 1: string, 2: string}
	 *
	 * @throws RuntimeException When OpenRegister or the case schema is unavailable.
	 */
	private function resolveCase(): array {
		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$caseSchema = $this->settingsService->getConfigValue('case_schema');
		if ($register === '' || $caseSchema === '') {
			throw new RuntimeException('Case schema is not configured');
		}

		return [$objectService, $register, $caseSchema];
	}//end resolveCase()

	/**
	 * Normalise an ObjectService result into a plain array.
	 *
	 * @param mixed $result The ObjectService result.
	 *
	 * @return array<string, mixed> The normalised record.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function toArray($result): array {
		return (new CastArray())->toArray(value: $result);
	}//end toArray()
}//end class
