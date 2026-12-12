<?php

/**
 * Dossiq Bezwaar Advisory Committee Service.
 *
 * Domain service for the bezwaaradviescommissie (BAC) capability under
 * Awb Art. 7:13. Owns the legitimate domain operations that cannot be
 * handled by the manifest-driven CRUD path:
 *
 *  - assignToCommittee()          — referral with independence check
 *                                   (Awb Art. 7:13(3))
 *  - transitionAdviceStatus()     — one-way lifecycle transitions
 *                                   (assigned → in-deliberation → advice-issued)
 *  - autoAssignDefaultCommittee() — listener entry point used when a bezwaar
 *                                   case enters status "Advies aangevraagd"
 *
 * Per the per-app convention every mutation goes through OpenRegister via
 * the manifest renderer; this service composes those calls and writes the
 * entries on OpenRegister's audit trail of the advice request, which satisfy Archiefwet 1995.
 *
 * Identity is ALWAYS derived from `IUserSession`. Static error messages
 * only — exception details never bubble to controllers.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Objection
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Service\Objection;

use OCA\Dossiq\Kernel\Contracts\AdvisoryCommitteeServiceInterface;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\AdviceTransitionGuards;
use OCA\Dossiq\Service\Advice\AdviceTransitionWriter;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Audit\StatutoryEntryTags;
use OCA\Dossiq\Service\Governance\GovernanceBodyReader;
use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * BAC service: committee assignment + advice request lifecycle.
 *
 * STAYS IN DOSSIQ AS THE FALLBACK. Committees are the decision app's when it is
 * installed and stay local when it is not: decidiq is an optional dependency,
 * so the local committee schema is a permanent branch, not a migration window
 * (migrate-committees-to-decidiq REQ-MCD-003; Ruben, 8 Dec 2026). That is why
 * procedures-are-configuration-dossiq T10 records this C13 class as kept,
 * not moved.
 *
 * @spec openspec/specs/bezwaar-advisory-committee/spec.md
 */
class AdvisoryCommitteeService implements AdvisoryCommitteeServiceInterface {

	use SearchesObjects;
	use SavesIntoStore;

	/**
	 * Allowed advice-request lifecycle states.
	 */
	private const VALID_STATUSES = [
		'assigned',
		'in-deliberation',
		'advice-issued',
		'inadmissible',
	];

	/**
	 * Allowed one-way forward transitions (source => [allowed targets]).
	 * niet-ontvankelijk is a terminal advice the committee MAY issue from
	 * in-deliberation per Awb Art. 7:13(7).
	 */
	private const ALLOWED_TRANSITIONS = [
		'assigned' => ['in-deliberation'],
		'in-deliberation' => ['advice-issued', 'inadmissible'],
		'advice-issued' => [],
		'inadmissible' => [],
	];

	/**
	 * Default deadline in days for advice delivery (12 weeks per Awb 7:24(1)).
	 */
	private const DEFAULT_DEADLINE_DAYS = 84;

	/**
	 * The statuses the committee chair signs.
	 */
	private const SIGNED_STATUSES = ['advice-issued', 'inadmissible'];

	/**
	 * The panel and advice guards a move passes before it is written.
	 *
	 * @var AdviceTransitionGuards
	 */
	private readonly AdviceTransitionGuards $guards;

	/**
	 * Writes a move once its guards have passed.
	 *
	 * @var AdviceTransitionWriter
	 */
	private readonly AdviceTransitionWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Schema/register bridge
	 * @param LoggerInterface $logger Logger
	 * @param AdviceDelegationService $adviceDelegation Advice delegation to decidesk (ADR-019)
	 * @param RecordEntryTrail $auditTrail Writes each entry onto OpenRegister's audit trail
	 * @param PanelIndependenceChecker $independence Awb Art. 7:13 lid 3 panel check
	 * @param GovernanceBodyReader|null $governanceBodies Reads the committee back from decidiq, falling back locally
	 * @param InternalWriteMarker $internalWrites Marks the transition's own save for DeliberationStartGuard
	 * @param AdviceTaskStore|null $adviceTasks Writes the referral's advice task when `advice_store` is `task`
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		AdviceDelegationService $adviceDelegation,
		private readonly RecordEntryTrail $auditTrail,
		PanelIndependenceChecker $independence,
		private readonly ?GovernanceBodyReader $governanceBodies = null,
		InternalWriteMarker $internalWrites = new InternalWriteMarker(),
		private readonly ?AdviceTaskStore $adviceTasks = null,
	) {
		$this->guards = new AdviceTransitionGuards(
			logger: $logger,
			adviceDelegation: $adviceDelegation,
			auditTrail: $auditTrail,
			independence: $independence,
		);
		$this->writer = new AdviceTransitionWriter(auditTrail: $auditTrail, internalWrites: $internalWrites);
	}//end __construct()

	/**
	 * Assign a bezwaar case to a committee, creating a bacAdviceRequest in
	 * state `assigned`. The independence check (Awb Art. 7:13(3)) is
	 * deferred until the advance-to-in-deliberation transition because a
	 * committee MAY be valid for one bezwaar and invalid for another.
	 *
	 * @param string $objectionId UUID of the bezwaar (lifecycle)
	 * @param string $commissieId UUID of the committee
	 * @param array<string, mixed> $payload Optional extra fields
	 *                                      (panel, deadline, etc.)
	 *
	 * @return array<string, mixed> The created bacAdviceRequest record
	 *
	 * @throws RuntimeException When OpenRegister unavailable or refs invalid
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function assignToCommittee(
		string $objectionId,
		string $commissieId,
		array $payload = [],
	): array {
		$store = ($this->requestStore() ?? throw new RuntimeException('OpenRegister is not available'));
		$this->assertCommitteeAcceptsReferrals(
			committees: ['schema' => $this->committeeSchema(store: $store)] + $store,
			commissieId: $commissieId
		);

		$record = $this->newRequest(
			payload: $payload,
			referral: ['bezwaar' => $objectionId, 'committee' => $commissieId],
		);

		return $this->linkAdviceTask(store: $store, saved: $this->saveNewRequest(store: $store, record: $record));
	}//end assignToCommittee()

	/**
	 * Write the referral's advice task and reference it on the request (advice-onto-task 4.4, D5).
	 *
	 * Nothing happens while the schemas are the store. A task that could not
	 * be written leaves the referral as it is: the request is the Awb record
	 * and stands without its task during the dual-run.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The request store.
	 * @param array<string, mixed> $saved The saved request.
	 *
	 * @return array<string, mixed> The request, with `task` when one was written.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-objections-awb-record-stays-on-dossiq-req-adv-task-02
	 */
	private function linkAdviceTask(array $store, array $saved): array {
		$rowId = (string)($saved['@self']['id'] ?? ($saved['id'] ?? ($saved['uuid'] ?? '')));
		$taskId = ($this->adviceTasks?->fileObjectionReferral(request: $saved, rowId: $rowId) ?? '');
		if ($taskId === '') {
			return $saved;
		}

		try {
			return ($this->patchObjectAsArray(
				objectService: $store['objectService'],
				register: $store['register'],
				schema: $store['schema'],
				id: $rowId,
				changes: ['task' => $taskId]
			) ?? ($saved + ['task' => $taskId]));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq BAC: the advice task was written but not referenced on the request: ' . $e->getMessage(),
				['request' => $rowId, 'task' => $taskId]
			);
			return $saved;
		}
	}//end linkAdviceTask()

	/**
	 * The configured committee schema, refused when it or the store's register or schema is not configured.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The advice-request store.
	 *
	 * @return string The committee schema.
	 *
	 * @throws RuntimeException When the BAC schemas are not configured.
	 */
	private function committeeSchema(array $store): string {
		$committeeSchema = $this->settingsService->getConfigValue(
			key: 'bezwaaradviescommissie_schema'
		);

		if (in_array('', [$store['register'], $store['schema'], $committeeSchema], true) === true) {
			throw new RuntimeException(
				'BAC schemas are not configured'
			);
		}

		return $committeeSchema;
	}//end committeeSchema()

	/**
	 * The object service, register and advice-request schema, or null without OpenRegister.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null The store.
	 *
	 * @spec exclude one read shared by every write in this class
	 */
	private function requestStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		return [
			'objectService' => $objectService,
			'register' => $this->settingsService->getConfigValue(key: 'register'),
			'schema' => $this->settingsService->getConfigValue(key: 'bac_advice_request_schema'),
		];
	}//end requestStore()

	/**
	 * A new advice request in state `assigned`.
	 *
	 * @param array<string, mixed> $payload  The caller's extra fields (panel, deadline, etc.).
	 * @param array<string, string> $referral The `bezwaar` and `committee` it refers.
	 *
	 * @return array<string, mixed> The record to save.
	 *
	 * @spec exclude one step of assignToCommittee(), which carries the requirement
	 */
	private function newRequest(array $payload, array $referral): array {
		$deadline = date('Y-m-d', (int)strtotime('+' . self::DEFAULT_DEADLINE_DAYS . ' days'));

		// `bezwaar` IS THE PROPERTY NAME. `objectionProceeding` is the
		// SCHEMA it $refs — the two were confused, and every advice
		// request written since has omitted a property the schema marks
		// required while carrying an undeclared one instead. The visible
		// cost: BezwaarDetail's advice-request stats and list filter on
		// `bezwaar: @objectId` (src/manifest.json:1852, 1871, 1906), so a
		// bezwaar showed NO advice requests, however many it had.
		return array_merge(
			['panel' => [], 'deadline' => $deadline],
			$payload,
			$referral + ['status' => 'assigned', 'assignedAt' => date('c')]
		);
	}//end newRequest()

	/**
	 * Save a new advice request and put its panel on the request's own trail.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The request store.
	 * @param array<string, mixed> $record The request to save.
	 *
	 * @return array<string, mixed> The saved request, or the record when the store answers nothing.
	 *
	 * @throws RuntimeException When the save fails.
	 *
	 * @spec exclude one step of assignToCommittee(), which carries the requirement
	 */
	private function saveNewRequest(array $store, array $record): array {
		$saved = $this->createRequest(store: $store, record: $record);

		$this->recordPanel(store: $store, request: [$record, $saved]);

		return $saved;
	}//end saveNewRequest()

	/**
	 * Save a new advice request.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store  The request store.
	 * @param array<string, mixed>                                            $record The request to save.
	 *
	 * @return array<string, mixed> The saved request, or the record when the store answers nothing.
	 *
	 * @throws RuntimeException When the save fails.
	 *
	 * @spec exclude one step of assignToCommittee(), which carries the requirement
	 */
	private function createRequest(array $store, array $record): array {
		try {
			return $this->saveIntoStore(store: $store, record: $record);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq BAC: failed to create advice request: ' . $e->getMessage()
			);
			throw new RuntimeException('Could not create advice request');
		}
	}//end createRequest()

	/**
	 * Put a new request's panel on its own trail.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store   The request store.
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>}        $request The request as saved, and the stored request.
	 *
	 * @return void
	 *
	 * @spec exclude one step of assignToCommittee(), which carries the requirement
	 */
	private function recordPanel(array $store, array $request): void {
		[$record, $saved] = $request;
		// The panel composition is a row on the request's own OpenRegister
		// trail; a request whose entry cannot be written is deleted again.
		$this->auditTrail->recordForNewRecord(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			objectUuid: (string)($saved['@self']['id'] ?? ($saved['id'] ?? ($saved['uuid'] ?? ''))),
			event: 'panel-member-added',
			payload: [
				'panel' => $record['panel'],
				'commissieId' => $record['committee'],
				'objectionProceeding' => $record['bezwaar'],
			],
		);
	}//end recordPanel()

	/**
	 * Refuse a committee that does not exist or no longer accepts referrals.
	 *
	 * Decidiq holds the committee as a governance body and answers first;
	 * without decidiq, or for a committee not yet raised there, the local row
	 * answers (migrate-committees-to-decidiq task 3).
	 *
	 * @param array{objectService: object, register: string, schema: string} $committees The committee store.
	 * @param string $commissieId The committee id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the committee is missing or archived.
	 *
	 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally
	 */
	private function assertCommitteeAcceptsReferrals(array $committees, string $commissieId): void {
		// Validate committee exists and is active. find() returns an
		// ObjectEntity (never an array), so go through the array bridge.
		$committee = $this->findObjectAsArray(
			objectService: $committees['objectService'],
			register: $committees['register'],
			schema: $committees['schema'],
			id: $commissieId
		);
		if ($committee === null) {
			throw new RuntimeException('Committee not found');
		}

		// Decidiq holds the committee as a governance body and is the authority
		// for whether it is still active (migrate-committees-to-decidiq task 3).
		// Without decidiq, or for a committee not yet raised there, the local
		// row answers as before.
		$committee = ($this->governanceBodies?->resolve(row: $committee) ?? $committee);

		$active = $committee['active'] ?? true;
		if ($active === false) {
			throw new RuntimeException(
				'Committee is archived and cannot accept new bezwaaren'
			);
		}
	}//end assertCommitteeAcceptsReferrals()

	/**
	 * Advance the advice request to a new status. Enforces the one-way
	 * lifecycle (REQ-BAC-3), the independence check (REQ-BAC-2) and the
	 * advice content contract (REQ-BAC-4).
	 *
	 * @param string $requestId Advice request UUID
	 * @param string $newStatus Target status
	 * @param array<string, mixed> $payload Optional patch (advice text,
	 *                                      signatureEvidence, conclusion, ...)
	 *
	 * @return array<string, mixed> The updated advice request record
	 *
	 * @throws RuntimeException When the transition is forbidden
	 * @throws GuardFailedException When the independence check fails
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/specs/remaining-decision-delegation/spec.md
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-004-the-awb-and-idor-domain-rules-stay-in-dossiq
	 */
	public function transitionAdviceStatus(
		string $requestId,
		string $newStatus,
		array $payload = [],
	): array {
		if (in_array($newStatus, self::VALID_STATUSES, true) === false) {
			throw new RuntimeException('Invalid BAC advice status');
		}

		return $this->movedTo(requestId: $requestId, move: ['newStatus' => $newStatus, 'payload' => $payload]);
	}//end transitionAdviceStatus()

	/**
	 * Move the advice request to the new status, when the move is allowed, and store it.
	 *
	 * @param string                                                 $requestId UUID of the bacAdviceRequest
	 * @param array{newStatus: string, payload: array<string, mixed>} $move      The target status, and the extra fields.
	 *
	 * @return array<string, mixed> The updated request.
	 *
	 * @throws RuntimeException When the move is not allowed or the request cannot be stored.
	 */
	private function movedTo(string $requestId, array $move): array {
		$newStatus = $move['newStatus'];
		$request = $this->loadAdviceRequest(requestId: $requestId);
		$from = (string)($request['current']['status'] ?? 'assigned');
		$this->assertMayMove(request: $request, from: $from, newStatus: $newStatus);

		$update = $move['payload'];
		$update['status'] = $newStatus;
		$update = $this->transitionUpdate(request: $request, move: ['from' => $from, 'update' => $update]);

		return $this->applyOrFail(request: $request, change: ['update' => $update, 'requestId' => $requestId]);
	}//end movedTo()

	/**
	 * Refuse a move the lifecycle forbids, or a signing move by a caller who does not chair.
	 *
	 * @param array<string, mixed> $request   The advice request.
	 * @param string               $from      Its current status.
	 * @param string               $newStatus Target status.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the transition is forbidden
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-004-the-awb-and-idor-domain-rules-stay-in-dossiq
	 */
	private function assertMayMove(array $request, string $from, string $newStatus): void {
		$this->assertTransitionAllowed(from: $from, newStatus: $newStatus);
		if (in_array($newStatus, self::SIGNED_STATUSES, true) === true) {
			$this->assertCallerChairs(request: $request);
		}
	}//end assertMayMove()

	/**
	 * The update a transition writes, after the independence check.
	 *
	 * @param array<string, mixed>                               $request The advice request.
	 * @param array{from: string, update: array<string, mixed>} $move    Its current status, and the optional patch with the
	 *                                                                   target status.
	 *
	 * @return array<string, mixed> The update.
	 *
	 * @throws GuardFailedException When the independence check fails
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-004-the-awb-and-idor-domain-rules-stay-in-dossiq
	 */
	private function transitionUpdate(array $request, array $move): array {
		['from' => $from, 'update' => $update] = $move;

		return $this->buildTransitionUpdate(
			update: $update,
			adviceDecisionRef: $this->guards->guardMove(request: $request, move: ['from' => $from] + $update),
		);
	}//end transitionUpdate()

	/**
	 * Apply the transition, logging a failure and refusing with a plain message.
	 *
	 * @param array<string, mixed>                                $request The advice request.
	 * @param array{update: array<string, mixed>, requestId: string} $change  The update, and the advice request UUID for the log.
	 *
	 * @return array<string, mixed> The updated advice request record
	 *
	 * @throws RuntimeException When the write fails
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-004-the-awb-and-idor-domain-rules-stay-in-dossiq
	 */
	private function applyOrFail(array $request, array $change): array {
		['update' => $update, 'requestId' => $requestId] = $change;
		try {
			return $this->writer->apply(request: $request, update: $update);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq BAC: failed to transition advice request '
				. $requestId . ': ' . $e->getMessage()
			);
			throw new RuntimeException('Could not transition advice request');
		}//end try
	}//end applyOrFail()

	/**
	 * The stored advice request, null when it does not exist.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The request store.
	 * @param string $requestId Advice request UUID.
	 *
	 * @return array<string, mixed>|null The request.
	 *
	 * @spec exclude one read shared by the two request readers in this class
	 */
	private function findRequest(array $store, string $requestId): ?array {
		return $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			id: $requestId
		);
	}//end findRequest()

	/**
	 * The advice request a council deviation is recorded on, null when it cannot be read.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The request store.
	 * @param string $requestId Advice request UUID.
	 *
	 * @return array<string, mixed>|null The request, null when missing or the read fails (logged).
	 *
	 * @spec exclude one read behind recordCouncilDeviation(), which carries the requirement
	 */
	private function readForDeviation(array $store, string $requestId): ?array {
		$current = null;
		try {
			$current = $this->findRequest(store: $store, requestId: $requestId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq BAC: failed to read the advice request for a council deviation: '
				. $e->getMessage()
			);
		}

		return $current;
	}//end readForDeviation()

	/**
	 * Refuse a signature by anyone but the chair of the request's committee.
	 *
	 * @param array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} $request The stored request.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the committee or its chair cannot be read, or the caller is not the chair.
	 *
	 * @spec exclude one guard of transitionAdviceStatus(), which carries the requirement
	 */
	private function assertCallerChairs(array $request): void {
		$chair = '';
		$committeeId = (string)($request['current']['committee'] ?? '');
		if ($committeeId !== '') {
			$committee = $this->findObjectAsArray(
				objectService: $request['objectService'],
				register: $request['register'],
				schema: $this->settingsService->getConfigValue(key: 'bezwaaradviescommissie_schema'),
				id: $committeeId
			);
			if ($committee !== null) {
				$committee = ($this->governanceBodies?->resolve(row: $committee) ?? $committee);
				$chair = (string)($committee['chair'] ?? '');
			}
		}

		if ($chair === '' || $chair !== $this->auditTrail->resolveActor()) {
			throw new RuntimeException('Only the chair of the committee can sign the advice', self::NOT_CHAIR);
		}
	}//end assertCallerChairs()

	/**
	 * The stored advice request with the store it lives in.
	 *
	 * @param string $requestId Advice request UUID.
	 *
	 * @return array{objectService: object, register: string, schema: string, id: string, current: array<string, mixed>} The request.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the request is missing.
	 *
	 * @spec exclude one read behind transitionAdviceStatus(), which carries the requirement
	 */
	private function loadAdviceRequest(string $requestId): array {
		$store = ($this->requestStore() ?? throw new RuntimeException('OpenRegister is not available'));
		$current = $this->findRequest(store: $store, requestId: $requestId);
		if ($current === null) {
			throw new RuntimeException('Advice request not found', self::NOT_FOUND);
		}

		// Keyed on the stored request's own id, so a slug or other id form the
		// store resolves still names the object the guard sees being saved.
		return $store + ['id' => (string)($current['id'] ?? ($current['@self']['id'] ?? $requestId)), 'current' => $current];
	}//end loadAdviceRequest()

	/**
	 * Listener entry-point: when a bezwaar enters status
	 * "Hearing planned", auto-assign the default committee for the
	 * bezwaar's jurisdiction.
	 *
	 * @param string $objectionId The bezwaar (lifecycle) UUID
	 *
	 * @return array<string, mixed>|null The created advice request, or
	 *                                   null when no default committee
	 *                                   is configured.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function autoAssignDefaultCommittee(string $objectionId): ?array {
		$defaultId = $this->settingsService->getConfigValue(
			key: 'bac_default_committee'
		);
		if ($defaultId === '') {
			$this->logger->info(
				'Dossiq BAC: no default committee configured; '
				. 'skipping auto-assignment for bezwaar ' . $objectionId
			);
			return null;
		}

		try {
			return $this->assignToCommittee(
				objectionId: $objectionId,
				commissieId: $defaultId,
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq BAC: auto-assignment failed for bezwaar '
				. $objectionId . ': ' . $e->getMessage()
			);
			return null;
		}
	}//end autoAssignDefaultCommittee()

	/**
	 * Record a council-deviation event on the linked advice request after
	 * the parent bezwaar-lifecycle finalises a besluit op bezwaar with
	 * `motivatieAfwijkingAdvies` set (REQ-BAC-5).
	 *
	 * @param string $requestId Advice request UUID
	 * @param string $decisionId Besluit op bezwaar UUID
	 * @param string $rationaleRef Reference / hash of the motivation
	 *
	 * @return void
	 *
	 * @throws RuntimeException A EntryNotWrittenException when the entry could not be written; the caller logs it with the entry.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/specs/bezwaar-awb-audit-trail/spec.md
	 */
	public function recordCouncilDeviation(
		string $requestId,
		string $decisionId,
		string $rationaleRef,
	): void {
		$store = $this->requestStore();
		if ($store === null) {
			return;
		}

		if ($this->readForDeviation(store: $store, requestId: $requestId) === null) {
			return;
		}

		// Outside the try on purpose: an entry that cannot be written goes to
		// the caller, which logs it with the entry (REQ-BAT-003).
		$this->recordDeviationEntry(
			store: $store,
			entry: ['request' => $requestId, 'decision' => $decisionId, 'motivatie' => $rationaleRef]
		);
	}//end recordCouncilDeviation()

	/**
	 * Write the council-deviation entry on the advice request's audit trail.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The advice-request store.
	 * @param array{request: string, decision: string, motivatie: string}     $entry The advice request, the besluit op bezwaar
	 *                                                                               and the motivation reference.
	 *
	 * @return void
	 *
	 * @throws RuntimeException A EntryNotWrittenException when the entry could not be written.
	 */
	private function recordDeviationEntry(array $store, array $entry): void {
		$this->auditTrail->record(
			register: $store['register'],
			schema: $store['schema'],
			objectUuid: $entry['request'],
			event: 'council-deviation-recorded',
			payload: [
				'decision' => $entry['decision'],
				'motivatie' => $entry['motivatie'],
			],
			tag: StatutoryEntryTags::TAG_BAC_REFERRAL,
		);
	}//end recordDeviationEntry()

	/**
	 * Assert that the requested advice-status transition is permitted by the
	 * one-way lifecycle (REQ-BAC-3).
	 *
	 * @param string $from Current advice-request status
	 * @param string $newStatus Requested target status
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the transition is not permitted
	 */
	private function assertTransitionAllowed(string $from, string $newStatus): void {
		$allowed = self::ALLOWED_TRANSITIONS[$from] ?? [];

		if (in_array($newStatus, $allowed, true) === false) {
			throw new RuntimeException(
				'Transition from ' . $from . ' to ' . $newStatus . ' is not permitted'
			);
		}
	}//end assertTransitionAllowed()

	/**
	 * Guard a move into in-deliberation (REQ-BAC-2) for a request as it will be saved.
	 *
	 * Called by DeliberationStartGuard on every single-object save that moves
	 * an advice request into in-deliberation.
	 *
	 * @param array<string, mixed> $request   The advice request as it will be saved
	 * @param string               $requestId Advice request UUID
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is not available, or no panel has been set
	 * @throws GuardFailedException When a panel member is not independent, or independence cannot be verified
	 *
	 * @spec openspec/specs/bezwaar-advisory-committee/spec.md#requirement-every-single-object-save-that-starts-deliberation-runs-the-panel-check
	 */
	public function guardDeliberationStart(array $request, string $requestId): void {
		$store = ($this->requestStore() ?? throw new RuntimeException('OpenRegister is not available'));
		$this->guards->guardPanel(request: $store + ['id' => $requestId, 'current' => $request]);
	}//end guardDeliberationStart()

	/**
	 * Compose the advice-request patch for a lifecycle transition, stamping
	 * the issue timestamp on terminal states. The chair's signature is recorded
	 * on the request's trail by transitionAdviceStatus(), before this patch lands.
	 *
	 * @param array<string, mixed> $update Caller-supplied patch with the target `status`
	 * @param string $adviceDecisionRef decidesk Decision reference, or ''
	 *
	 * @return array<string, mixed> The patch to persist
	 */
	private function buildTransitionUpdate(array $update, string $adviceDecisionRef): array {
		if ($adviceDecisionRef !== '') {
			$update['decisionRef'] = $adviceDecisionRef;
		}

		if (in_array($update['status'], self::SIGNED_STATUSES, true) === false) {
			return $update;
		}

		$update['adviceIssuedAt'] = date('c');

		return $update;
	}//end buildTransitionUpdate()

}//end class
