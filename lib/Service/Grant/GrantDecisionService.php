<?php

/**
 * Dossiq Beschikking Service.
 *
 * Grant-decision (beschikking) lifecycle: drafting with a validated
 * voorschot-schema (sum must equal verleend bedrag, REQ-SUB-001),
 * verplichting (condition) management, beschikkingnummer generation,
 * digital-signature recording, and publication that stamps the
 * bezwaartermijn. Persistence delegates to OpenRegister via SettingsService.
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
use OCA\Dossiq\Service\ConfiguredSchemaLookup;
use OCA\Dossiq\Service\DecisionDocument\PackageKindMoves;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Grant-decision drafting, validation, signing and publication.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
 */
class GrantDecisionService {

	use SearchesObjects;

	/**
	 * Bezwaartermijn (objection window) in weeks (AWB 6:7).
	 */
	public const BEZWAARTERMIJN_WEKEN = 6;

	/**
	 * The package that declares the grant decision as a kind, and the kind's name in it.
	 */
	public const PACKAGE = 'subsidie';

	public const KIND = 'subsidieBeschikking';

	/**
	 * The statuses the older `status` field holds; any other current status shows there as `draft`.
	 *
	 * @var array<int, string>
	 */
	public const OLDER_STATUSES = ['draft', 'granted', 'withdrawn'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Schema/register bridge.
	 * @param GrantService $subsidyService Core service (voorschot validation, nummers).
	 * @param IUserSession $userSession Acting identity source.
	 * @param LoggerInterface $logger Logger.
	 * @param PackageKindMoves $moves The grant decision on the decision-document core, as the subsidie package declares it.
	 * @param TermTimerService|null $timerService The engine calendar bridge; a
	 *        statutory term end lands on a day the administered calendar works.
	 * @param StaatssteunClassifier $stateAid Which state-aid ground a grant sits
	 *        on (REQ-SUB-008). Defaulted for the same reason the validator beside
	 *        it is: this service is constructed directly in several suites.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly GrantService $subsidyService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly PackageKindMoves $moves,
		private readonly ?TermTimerService $timerService = null,
		private readonly StaatssteunClassifier $stateAid = new StaatssteunClassifier(),
	) {
	}//end __construct()

	/**
	 * Compute the bezwaartermijn end date from a publication date.
	 *
	 * @param DateTimeImmutable $publication The publication date.
	 *
	 * @return DateTimeImmutable The bezwaartermijn end, on a working day.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function computeBezwaartermijn(DateTimeImmutable $publication): DateTimeImmutable {
		$end = $publication->add(new DateInterval('P' . (self::BEZWAARTERMIJN_WEKEN * 7) . 'D'));

		return ($this->timerService?->rollTermEndFor(date: $end) ?? $end);
	}//end computeBezwaartermijn()

	/**
	 * Validate a draft beschikking payload (REQ-SUB-001).
	 *
	 * @param array<string, mixed> $payload The beschikking properties.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException When validation fails.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	public function assertDraftValid(array $payload): void {
		$granted = (float)($payload['grantedAmount'] ?? 0);
		if ($granted <= 0.0) {
			throw new OCSBadRequestException('verleendBedrag moet positief zijn');
		}

		$schema = $payload['advanceSchema'] ?? [];
		if (is_string($schema) === true) {
			$schema = (json_decode($schema, true) ?? []);
		}

		if (is_array($schema) === true && $schema !== []) {
			if ($this->subsidyService->voorschotSchemaReconciles(advanceSchema: $schema, grantedAmount: $granted) === false) {
				throw new OCSBadRequestException(
					'De som van de voorschotten moet gelijk zijn aan het verleende bedrag'
				);
			}
		}
	}//end assertDraftValid()

	/**
	 * Create a draft beschikking with a generated beschikkingnummer.
	 *
	 * @param string $requestId The application id.
	 * @param array<string, mixed> $payload The beschikking properties.
	 * @param int $sequence The running beschikking sequence.
	 *
	 * @return array<string, mixed> The created beschikking record.
	 *
	 * @throws OCSBadRequestException When validation/persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-001-multi-year-beschikking-with-voorschot-schema
	 */
	public function createDraft(string $requestId, array $payload, int $sequence): array {
		$payload = array_diff_key($payload, CallerIdentity::KEYS);
		$this->assertDraftValid(payload: $payload);
		$store = $this->resolve();
		$record = $this->draftRecord(payload: $payload, numbering: ['requestId' => $requestId, 'sequence' => $sequence]);

		return $this->savedDraft(store: $store, record: $record);
	}//end createDraft()

	/**
	 * The draft beschikking record: the properties with its application, number, type, status and state-aid category.
	 *
	 * @param array<string, mixed>                    $payload   The validated beschikking properties.
	 * @param array{requestId: string, sequence: int} $numbering The application id and the running beschikking sequence.
	 *
	 * @return array<string, mixed> The record, without signature or publication fields.
	 */
	private function draftRecord(array $payload, array $numbering): array {
		$record = array_merge(
			$payload,
			[
				'subsidieaanvraag' => $numbering['requestId'],
				'beschikkingnummer' => $this->subsidyService->generateBeschikkingnummer(sequence: $numbering['sequence']),
				'beschikkingtype' => (string)($payload['beschikkingtype'] ?? 'verleningsbeschikking'),
				'status' => 'draft',
				'currentStatus' => 'draft',
				'stateAidCategory' => $this->stateAidCategoryFor(payload: $payload),
			]
		);
		foreach (['signedBy', 'signedOn', 'publicationDate', 'approvedBy', 'approvedAt', 'signedAt', 'sentAt'] as $unsigned) {
			unset($record[$unsigned]);
		}

		return $record;
	}//end draftRecord()

	/**
	 * Save the draft beschikking.
	 *
	 * @param array{0: object, 1: string, 2: string} $store  ObjectService, register, schema.
	 * @param array<string, mixed>                   $record The draft record.
	 *
	 * @return array<string, mixed> The created beschikking record.
	 *
	 * @throws OCSBadRequestException When persistence fails.
	 */
	private function savedDraft(array $store, array $record): array {
		[$objectService, $register, $schema] = $store;

		try {
			return ($this->saveObjectAsArray(objectService: $objectService, register: $register, schema: $schema, object: $record) ?? $record);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: createDraft beschikking failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon beschikking niet aanmaken');
		}
	}//end savedDraft()

	/**
	 * Which state-aid ground this grant sits on.
	 *
	 * `StaatssteunClassifier` has answered this since the subsidy chain shipped
	 * and nothing asked it, so `subsidieBeschikking.stateAidCategory` was a
	 * declared field that no code ever wrote: a grant above the de-minimis
	 * ceiling looked exactly like one below it.
	 *
	 * 🔴 A CATEGORY THE HANDLER TYPED WINS. The classifier answers from the
	 * amounts, and a handler who has asserted an AGVV article or a DAEB has
	 * looked at something the amounts do not contain. Overwriting their answer
	 * would make the field unusable the moment anybody used it.
	 *
	 * @param array<string, mixed> $payload The beschikking as drafted.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md
	 */
	private function stateAidCategoryFor(array $payload): string {
		$declared = trim((string)($payload['stateAidCategory'] ?? ''));
		if ($declared !== '') {
			return $declared;
		}

		$article = trim((string)($payload['agvvArtikel'] ?? ''));
		$agvvArtikel = null;
		if ($article !== '') {
			$agvvArtikel = $article;
		}

		return $this->stateAid->classify(
			amount: (float)($payload['grantedAmount'] ?? 0),
			eerdereDeMinimis: (float)($payload['eerdereDeMinimis'] ?? 0),
			agvvArtikel: $agvvArtikel,
			isDaeb: (($payload['isDaeb'] ?? false) === true),
		);
	}//end stateAidCategoryFor()

	/**
	 * Record a digital signature on a beschikking (REQ — security policy).
	 * The signer identity is always derived from the session, never trusted
	 * from the request body.
	 *
	 * @param string $decisionId The beschikking id.
	 *
	 * @return array<string, mixed> The signed beschikking record.
	 *
	 * @throws OCSBadRequestException When unauthenticated or persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-001-multi-year-beschikking-with-voorschot-schema
	 */
	public function sign(string $decisionId): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSBadRequestException('Authenticatie vereist om te ondertekenen');
		}

		[$objectService, $register, $schema] = $this->resolve();
		$current = $this->stored(store: [$objectService, $register, $schema], decisionId: $decisionId, action: 'sign');

		$now = new DateTimeImmutable();
		$patch = $this->signingPatch(current: $current, signer: $user->getUID(), now: $now);

		try {
			return ($this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: (string)$decisionId,
				changes: $patch
			) ?? array_merge($current, $patch));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: sign beschikking failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon beschikking niet ondertekenen');
		}
	}//end sign()

	/**
	 * The patch that signs a draft grant: the core approves it as the signer and then marks it signed.
	 *
	 * @param array<string, mixed> $current The stored beschikking.
	 * @param string               $signer  The signer's UID, from the session.
	 * @param DateTimeImmutable    $now     The moment of signing.
	 *
	 * @return array<string, mixed> The patch.
	 *
	 * @throws OCSBadRequestException When the core refuses the move (an already signed or granted grant).
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	private function signingPatch(array $current, string $signer, DateTimeImmutable $now): array {
		$document = array_merge($current, ['currentStatus' => $this->moves->storedStatusOf(decision: $current)]);
		$approved = $this->moves->move(document: $document, to: 'approved', actor: $signer, now: $now);
		$signed = $this->moves->move(document: array_merge($document, $approved), to: 'signed', actor: $signer, now: $now);

		return $this->moves->withLegacyStatus(patch: array_merge(
			$approved,
			$signed,
			['signedBy' => $signer, 'signedOn' => $now->format(DateTimeImmutable::ATOM)]
		));
	}//end signingPatch()

	/**
	 * The stored beschikking, or a 400 when it cannot be found.
	 *
	 * @param array{0: object, 1: string, 2: string} $store      ObjectService, register, schema.
	 * @param string                                 $decisionId The beschikking id.
	 * @param string                                 $action     What was being done, for the log.
	 *
	 * @return array<string, mixed> The beschikking.
	 *
	 * @throws OCSBadRequestException When it is not found.
	 */
	private function stored(array $store, string $decisionId, string $action): array {
		[$objectService, $register, $schema] = $store;

		// OpenRegister's find() THROWS on a missing object rather than returning a non-array,
		// so the lookup sits inside a try and answers a clean 400.
		try {
			$current = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $decisionId);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: ' . $action . ' beschikking lookup failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Beschikking niet gevonden');
		}

		if ($current === null) {
			throw new OCSBadRequestException('Beschikking niet gevonden');
		}

		return $current;
	}//end stored()

	/**
	 * Publish a beschikking, stamping the publicatiedatum and bezwaartermijn.
	 *
	 * @param string $decisionId The beschikking id.
	 *
	 * @return array<string, mixed> The published beschikking record.
	 *
	 * @throws OCSBadRequestException When the beschikking is unsigned or persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-006-subsidieregister-publication-feed
	 */
	public function publish(string $decisionId): array {
		[$objectService, $register, $schema] = $this->resolve();
		$current = $this->stored(store: [$objectService, $register, $schema], decisionId: $decisionId, action: 'publish');

		self::assertSigned(current: $current);
		$now = new DateTimeImmutable();
		$granted = $this->moves->move(
			document: array_merge($current, ['currentStatus' => $this->moves->storedStatusOf(decision: $current)]),
			to: 'sent',
			actor: (string)($this->userSession->getUser()?->getUID() ?? ''),
			now: $now
		);
		$patch = $this->moves->withLegacyStatus(patch: array_merge($this->publicationPatch(now: $now), $granted));

		try {
			return ($this->patchObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: (string)$decisionId,
				changes: $patch
			) ?? array_merge($current, $patch));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: publish beschikking failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon beschikking niet publiceren');
		}
	}//end publish()

	/**
	 * Refuse a beschikking that is not yet signed.
	 *
	 * @param array<string, mixed> $current The stored beschikking.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException When it is not signed.
	 */
	private static function assertSigned(array $current): void {
		if (((string)($current['signedBy'] ?? '')) === '') {
			throw new OCSBadRequestException('Beschikking moet eerst worden ondertekend');
		}
	}//end assertSigned()

	/**
	 * The patch that grants a beschikking: today as its publication day and its bezwaartermijn.
	 *
	 * @param DateTimeImmutable $now The moment of publication.
	 *
	 * @return array{publicationDate: string, objectionPeriodEnd: string} The patch.
	 */
	private function publicationPatch(DateTimeImmutable $now): array {
		return [
			'publicationDate' => $now->format('Y-m-d'),
			'objectionPeriodEnd' => $this->computeBezwaartermijn(publication: $now)->format('Y-m-d'),
		];
	}//end publicationPatch()

	/**
	 * Resolve the ObjectService and register/schema ids.
	 *
	 * @return array{0: object, 1: string, 2: string} ObjectService, register, schema.
	 *
	 * @throws OCSBadRequestException When OpenRegister is unavailable or unconfigured.
	 */
	private function resolve(): array {
		$lookup = new ConfiguredSchemaLookup(settingsService: $this->settingsService);
		return $lookup->resolve(schemaConfigKey: 'subsidie_beschikking_schema', unconfiguredMessage: 'Beschikking-schema is niet geconfigureerd');
	}//end resolve()
}//end class
