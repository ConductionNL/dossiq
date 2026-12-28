<?php

/**
 * Dossiq Consultation Service
 *
 * Service for managing inter-departmental consultations (adviesaanvragen).
 * Consultations are first-class entities linked to parent cases with their
 * own lifecycle, document exchange, and structured responses per Awb 3:5-3:9.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ConsultationServiceInterface;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationStatusRules;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for consultation (adviesaanvraag) management.
 *
 * Handles the full consultation lifecycle: creation with auto-generated numbers,
 * status transitions, advice responses, deadline extensions, and dependency
 * cycle detection per Awb 3:5-3:9.
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ConsultationService implements ConsultationServiceInterface {

	use SearchesObjects;
	use RequiresObjectService;

	/**
	 * The Adviseringsbeheer settings.
	 *
	 * @var ConsultationTerms
	 */
	private ConsultationTerms $terms;

	/**
	 * The status graph, the advice types and the blocking rule.
	 *
	 * @var ConsultationStatusRules
	 */
	private ConsultationStatusRules $rules;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service
	 * @param LoggerInterface $logger Logger
	 * @param AdviceDelegationService $adviceDelegation Advice delegation to decidesk (ADR-019)
	 * @param ConsultationRecords $records The consultation repository, the dependency graph and the obligations.
	 * @param CaseDateNormaliser $dates The one date write path.
	 * @param ConsultationTerms|null $terms The Adviseringsbeheer settings; read from the settings when not given.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly AdviceDelegationService $adviceDelegation,
		private readonly ConsultationRecords $records,
		private readonly CaseDateNormaliser $dates,
		?ConsultationTerms $terms = null,
	) {
		$this->terms = ($terms ?? new ConsultationTerms(settingsService: $settingsService));
		$this->rules = new ConsultationStatusRules();
	}//end __construct()

	/**
	 * The Adviseringsbeheer settings, read and applied.
	 *
	 * @return ConsultationTerms
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function terms(): ConsultationTerms {
		return $this->terms;
	}//end terms()

	/**
	 * Create a consultation linked to a parent case.
	 *
	 * Generates a unique consultation number in the format ADV-{year}-{seq}.
	 *
	 * @param array<string, mixed> $data Consultation data
	 *
	 * @return array<string, mixed> Created consultation with ID and number
	 *
	 * @throws \RuntimeException If OpenRegister unavailable, required fields missing, or decidesk fails closed
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/specs/remaining-decision-delegation/spec.md
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-002-delegation-fails-closed-when-decidesk-is-unavailable
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function createConsultation(array $data): array {
		$data = array_diff_key($data, CallerIdentity::KEYS);
		$objectService = $this->requireObjectService();

		[$register, $schema] = $this->requireConsultationSchema();

		// A request without a deadline gets the default term (Adviseringsbeheer).
		$data['latestResponseDate'] = $this->terms->deadlineFor(given: (string)($data['latestResponseDate'] ?? ''));

		// Validate required fields.
		$this->assertRequiredConsultationFields(data: $data);

		// Generate unique consultation number.
		$data['consultationNumber'] = $this->records->repository->nextConsultationNumber(
			objectService: $objectService,
			register: $register,
			schema: $schema,
		);

		// Set defaults.
		$data['status'] = 'open';
		$data['createdAt'] = $this->dates->nowAsMoment();

		$consultation = $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		$consultationId = $this->idOf(consultation: $consultation, data: $data);

		// 🔑 THE ADVICE REQUEST IS THE FIRST OBLIGATION, NOT A SPECIAL CASE.
		// Everything this service knew about blocking a case lived in
		// `getBlockingConsultations()`: the right behaviour written inside the
		// one thing that happened to need it. Placing an obligation here is
		// what makes the second kind, a fee, an inspection, an external
		// approval, a line of configuration rather than a class. Only a
		// MANDATORY consultation places one, because only a mandatory one ever
		// blocked.
		//
		// It is placed BEFORE the decidesk raise. The consultation row is
		// already saved, so a raise that fails leaves an open mandatory advice
		// request on the case; without its obligation nothing withheld the step
		// to the decision, and the job's retry skips a subject already present,
		// so the case stayed unheld for good (live, 7 Dec, no decidesk). Failing
		// closed means the case waits, never that it moves on.
		$this->placeAdviceObligation(consultationId: (string)$consultationId, data: $data);

		// REQ-PDRD-001 / REQ-PDRD-002: a consultatie is an advice request that
		// is *decided* in decidesk. Raise a decidesk `advice` Decision and
		// persist its ref. Fail CLOSED — never author the consultation advice
		// outcome locally as a fallback.
		$decisionRef = $this->raiseAndPersistAdviceDecision(
			store: ['objectService' => $objectService, 'register' => $register, 'schema' => $schema],
			consultation: ['id' => (string)$consultationId, 'data' => $data],
		);

		// Dual-run (advice-onto-task 4.2): the task beside the row, when advice_store says so.
		$this->records->taskStore?->fileConsultation(consultation: $data, rowId: (string)$consultationId);

		return $this->createdSummary(consultationId: $consultationId, data: $data, decisionRef: $decisionRef);
	}//end createConsultation()

	/**
	 * The configured register and consultation schema.
	 *
	 * @return array{0: string, 1: string} The register and the schema
	 *
	 * @throws \RuntimeException If either is not configured
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private function requireConsultationSchema(): array {
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		if (empty($register) === true || empty($schema) === true) {
			throw new RuntimeException('Consultation schema not configured');
		}

		return [$register, $schema];
	}//end requireConsultationSchema()

	/**
	 * The id of a saved consultation: the stored object's uuid, else the id it was given.
	 *
	 * @param mixed                $consultation What the save answered
	 * @param array<string, mixed> $data         The consultation data
	 *
	 * @return mixed The consultation id
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function idOf(mixed $consultation, array $data): mixed {
		$consultationId = ($data['id'] ?? '');
		if (is_object($consultation) === true) {
			$consultationId = $consultation->getUuid();
		} else if (is_array($consultation) === true && (string)($consultation['id'] ?? '') !== '') {
			// A save that answers the stored array carries the id it was stored under.
			$consultationId = $consultation['id'];
		}

		return $consultationId;
	}//end idOf()

	/**
	 * Log the created consultation and answer its summary.
	 *
	 * @param mixed                $consultationId The consultation id
	 * @param array<string, mixed> $data           The consultation data
	 * @param mixed                $decisionRef    The decidesk decision reference
	 *
	 * @return array<string, mixed> Created consultation with ID and number
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private function createdSummary(mixed $consultationId, array $data, mixed $decisionRef): array {
		$this->logger->info(
			'Consultation created: ' . $consultationId
			. ' (' . $data['consultationNumber'] . ') for case ' . $data['parentCase'],
			['app' => AppIdentity::APP_ID],
		);

		return [
			'id' => $consultationId,
			'consultationNumber' => $data['consultationNumber'],
			'status' => 'open',
			'decisionRef' => $decisionRef,
		];
	}//end createdSummary()

	/**
	 * Get all consultations for a case.
	 *
	 * @param string $caseId The parent case UUID
	 *
	 * @return array<int, array<string, mixed>> List of consultations
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function getConsultationsForCase(string $caseId): array {
		// Advice-onto-task 4.3: the task store answers when the setting names it; the rows when it does not or cannot.
		return $this->records->repository->consultationsOnCase(caseId: $caseId);
	}//end getConsultationsForCase()

	/**
	 * Get a single consultation by ID.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return array<string, mixed>|null The consultation data or null if not found
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function getConsultation(string $consultationId): ?array {
		return $this->records->repository->getConsultation(consultationId: $consultationId);
	}//end getConsultation()

	/**
	 * Whether the advisory body already answered the consultation through its portal task.
	 *
	 * @param string $caseId         The parent case UUID.
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return boolean True when the consultation's portal task is completed.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function isAnsweredInPortal(string $caseId, string $consultationId): bool {
		return $this->records->repository->answeredInPortal(caseId: $caseId, consultationId: $consultationId);
	}//end isAnsweredInPortal()

	/**
	 * Update consultation status with transition validation.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param string $newStatus The new status
	 *
	 * @return array<string, mixed> Updated consultation summary
	 *
	 * @throws \RuntimeException If invalid status, invalid transition, or OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function updateStatus(string $consultationId, string $newStatus): array {
		$this->assertValidTransition(consultationId: $consultationId, newStatus: $newStatus);

		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		$updateData = $this->statusChanges(newStatus: $newStatus);

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: (string)$consultationId, changes: $updateData);
		// Advice-onto-task 4.3: an answer or a withdrawal follows onto the consultation's task while both stores are written.
		$this->records->taskStore?->consultationFollower()->follow(rowId: (string)$consultationId, update: $updateData);

		// Meeting the obligation is what RELEASES the case, and it happens on
		// the same act that answers the advice request rather than on a sweep
		// that would notice later. A status this service treats as still
		// blocking leaves the obligation exactly as it is.
		$this->settleAdviceObligation(
			consultationId: (string)$consultationId,
			newStatus: $newStatus,
			stored: ($this->getConsultation(consultationId: $consultationId) ?? [])
		);

		$this->logger->info(
			'Consultation ' . $consultationId . ' status updated to ' . $newStatus,
			['app' => AppIdentity::APP_ID],
		);

		return [
			'id' => $consultationId,
			'status' => $newStatus,
		];
	}//end updateStatus()

	/**
	 * Refuse an unknown status, or a move the declared status graph does not allow.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param string $newStatus      The new status
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If invalid status or invalid transition
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private function assertValidTransition(string $consultationId, string $newStatus): void {
		$this->rules->assertKnownStatus(newStatus: $newStatus);

		$consultation = $this->getConsultation(consultationId: $consultationId);
		$this->rules->assertMove(current: (string)($consultation['status'] ?? ''), newStatus: $newStatus);
	}//end assertValidTransition()

	/**
	 * The changes a status update writes.
	 *
	 * @param string $newStatus The new status
	 *
	 * @return array<string, mixed> The status, and closedAt when closing
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private function statusChanges(string $newStatus): array {
		$updateData = ['status' => $newStatus];
		if ($newStatus === 'closed') {
			$updateData['closedAt'] = $this->dates->nowAsMoment();
		}

		return $updateData;
	}//end statusChanges()

	/**
	 * Submit advice response to a consultation.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param array<string, mixed> $response Response data (advies, toelichting, voorwaarden)
	 *
	 * @return array<string, mixed> Updated consultation summary
	 *
	 * @throws \RuntimeException If invalid response type or OpenRegister unavailable
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function submitResponse(string $consultationId, array $response): array {
		$advies = $this->rules->adviceOf(response: $response);

		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		$updateData = $this->adviceChanges(advies: $advies, response: $response);

		// The lifecycle takes an answer from in_handling only: a request still
		// open or received first walks the declared steps, one write each, so
		// OpenRegister's lifecycle check passes and the trail shows them.
		$stored = $this->getConsultation(consultationId: $consultationId);
		foreach ($this->rules->stepsBeforeAnswer(current: (string)($stored['status'] ?? '')) as $step) {
			$this->patchObjectAsArrayUnscoped(
				objectService: $objectService,
				target: [$register, $schema],
				id: (string)$consultationId,
				changes: ['status' => $step]
			);
		}

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: (string)$consultationId, changes: $updateData);
		// The answer is what the obligation waits on, as for a status move: an
		// answered mandatory advice that left its obligation open withheld the
		// step to the decision for ever (case-type-advice-types 4.1, live).
		$this->settleAdviceObligation(
			consultationId: (string)$consultationId,
			newStatus: (string)$updateData['status'],
			stored: ['advice' => $advies]
		);
		// Advice-onto-task 4.3: the answer completes the consultation's task while both stores are written;
		// 4.5: an answer collected from the case link is completed by dossiq.
		$this->records->taskStore?->consultationFollower()->follow(
			rowId: (string)$consultationId,
			update: $updateData,
			response: $response
		);

		$this->logger->info(
			'Consultation ' . $consultationId . ' advice submitted: ' . $advies,
			['app' => AppIdentity::APP_ID],
		);

		return ['id' => $consultationId, 'advice' => $advies, 'status' => 'advice_given'];
	}//end submitResponse()

	/**
	 * The fields an advice response writes onto the consultation.
	 *
	 * @param mixed $advies The advice type.
	 * @param array<string, mixed> $response Response data (advies, toelichting, voorwaarden)
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	private function adviceChanges(mixed $advies, array $response): array {
		$updateData = [
			'advice' => $advies,
			'notes' => $response['notes'] ?? '',
			'adviesDatum' => $this->dates->todayAsCalendarDate(),
			'status' => 'advice_given',
		];

		if (isset($response['terms']) === true) {
			$updateData['terms'] = $response['terms'];
		}

		return $updateData;
	}//end adviceChanges()

	/**
	 * A case worker takes note of a negative advice, which releases the case it held.
	 *
	 * Records who and when on the request, then settles the obligation the
	 * unacknowledged advice kept open.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $userId         The case worker taking note.
	 *
	 * @return array<string, mixed> The acknowledgement: id, who and when.
	 *
	 * @throws \RuntimeException If the request holds no unacknowledged negative advice.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function acknowledgeNegativeAdvice(string $consultationId, string $userId): array {
		$stored = $this->getConsultation(consultationId: $consultationId);
		if ($stored === null) {
			throw new RuntimeException('Consultation not found');
		}

		if ($this->rules->negativeAdviceAwaitsAcknowledgement(consultation: $stored) === false) {
			throw new RuntimeException('No negative advice awaits acknowledgement');
		}

		$objectService = $this->requireObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('consultation_schema');
		$changes       = [
			'negativeAdviceAcknowledgedBy' => $userId,
			'negativeAdviceAcknowledgedAt' => $this->dates->nowAsMoment(),
		];

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: $consultationId, changes: $changes);
		$this->settleAdviceObligation(
			consultationId: $consultationId,
			newStatus: (string)($stored['status'] ?? ''),
			stored: array_merge($stored, $changes)
		);

		$this->logger->info(
			'Consultation ' . $consultationId . ' negative advice acknowledged by ' . $userId,
			['app' => AppIdentity::APP_ID],
		);

		return ['id' => $consultationId] + $changes;
	}//end acknowledgeNegativeAdvice()

	/**
	 * The requests on a case that hold a negative advice no case worker has acknowledged yet.
	 *
	 * @param string $caseId The parent case UUID.
	 *
	 * @return array<int, array<string, mixed>> The pending requests: `id` and `adviceAuthority`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function pendingNegativeAdvice(string $caseId): array {
		$pending = [];
		foreach ($this->getConsultationsForCase(caseId: $caseId) as $consultation) {
			if ($this->rules->negativeAdviceAwaitsAcknowledgement(consultation: $consultation) === false) {
				continue;
			}

			$pending[] = [
				'id'              => (string)($consultation['id'] ?? $consultation['consultationId'] ?? ''),
				'adviceAuthority' => (string)($consultation['adviceAuthority'] ?? ''),
			];
		}

		return $pending;
	}//end pendingNegativeAdvice()

	/**
	 * Delete a consultation by ID.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return bool True on success
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function deleteConsultation(string $consultationId): bool {
		return $this->records->repository->deleteConsultation(consultationId: $consultationId);
	}//end deleteConsultation()

	/**
	 * Get overdue consultations (past deadline with open/in_behandeling status).
	 *
	 * @param callable|null $mayRead Keeps a request the caller may see; asked of each before the list is built.
	 *
	 * @return array<int, array<string, mixed>> List of overdue consultations
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function getOverdueConsultations(?callable $mayRead = null): array {
		$overdue = $this->records->repository->getOverdueConsultations();
		if ($mayRead === null) {
			return $overdue;
		}

		return array_values(array_filter($overdue, $mayRead));
	}//end getOverdueConsultations()

	/**
	 * Get mandatory consultations that are blocking case progression.
	 *
	 * Returns consultations where mandatory=true and status is neither
	 * advice_given nor afgesloten.
	 *
	 * @param string $caseId The parent case UUID
	 *
	 * @return array<int, array<string, mixed>> Blocking consultations
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function getBlockingConsultations(string $caseId): array {
		// The blocking guard keeps reading the rows: the obligations it settles are kept on them (advice-onto-task 4.3).
		$all = $this->records->repository->getConsultationsForCase(caseId: $caseId);
		$blocking = [];

		foreach ($all as $consultation) {
			if ($this->consultationBlocks(consultation: $consultation) === true) {
				$blocking[] = $consultation;
			}
		}

		return $blocking;
	}//end getBlockingConsultations()

	/**
	 * Whether one consultation is holding its case.
	 *
	 * Unchanged from the day this service owned the whole rule: a MANDATORY
	 * request that has neither been answered nor closed. It is a method rather
	 * than a loop body because the obligation mirror has to ask exactly the
	 * same question, and two spellings of "is this still blocking" is how the
	 * two answers start disagreeing about the same advice request.
	 *
	 * @param array<string, mixed> $consultation The consultation row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function consultationBlocks(array $consultation): bool {
		return $this->rules->blocks(consultation: $consultation);
	}//end consultationBlocks()

	/**
	 * Settle the obligation behind an advice request that has been answered.
	 *
	 * `withdrawn` is a withdrawal and everything else terminal is a
	 * settlement, and the two are never recorded as each other: an advice
	 * request nobody answered is not advice that was given. Six months later
	 * that difference is the whole record.
	 *
	 * A negative advice nobody has acknowledged keeps the obligation open, so the
	 * case stays held until a case worker acknowledges it.
	 *
	 * @param string               $consultationId The consultation.
	 * @param string               $newStatus      The status it just moved to.
	 * @param array<string, mixed> $stored         What the row already holds (advice, acknowledgement).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	private function settleAdviceObligation(string $consultationId, string $newStatus, array $stored = []): void {
		$row = array_merge($stored, ['mandatory' => true, 'status' => $newStatus]);
		if ($this->consultationBlocks(consultation: $row) === true) {
			return;
		}

		$obligationId = $this->records->obligations->idForSource(source: $consultationId);
		if ($obligationId === '') {
			return;
		}

		if ($newStatus === 'withdrawn') {
			$this->records->obligations->withdraw(
				obligationId: $obligationId,
				reason: 'The advice request was withdrawn.',
			);

			return;
		}

		$this->records->obligations->meet(
			obligationId: $obligationId,
			note: 'The advice request reached ' . $newStatus . '.',
		);
	}//end settleAdviceObligation()

	/**
	 * Place the obligation that mirrors a mandatory advice request.
	 *
	 * The consultation stays the surface a handler works with, and the
	 * obligation is what the transition engine reads. One of them has to be
	 * the record of "is this case still waiting", and it is the obligation,
	 * because a fee and an inspection will never be consultations.
	 *
	 * A failure to place it does NOT fail the consultation. The advice request
	 * exists and the department has been asked; a case that could not be
	 * created because its bookkeeping row refused would be the worse outcome,
	 * and `ObligationService` logs what went wrong.
	 *
	 * @param string               $consultationId The consultation just created.
	 * @param array<string, mixed> $data           The consultation payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	private function placeAdviceObligation(string $consultationId, array $data): void {
		$obligation = $this->rules->mirroringObligation(consultationId: $consultationId, data: $data);
		if ($obligation === null) {
			return;
		}

		// What it withholds is the case type's to declare, as for an intake
		// obligation; without a declaration it blocks the closing statuses.
		$blocks = $this->records->repository->declaredObligationBlocks(caseId: $obligation['case'], kind: $obligation['kind']);
		if ($blocks !== []) {
			$obligation['blocks'] = $blocks;
		}

		$this->records->obligations->place(obligation: $obligation);
	}//end placeAdviceObligation()

	/**
	 * Validate that adding the given dependsOn list would not create a dependency cycle.
	 *
	 * Uses depth-first traversal to detect cycles. Returns true if a cycle is
	 * detected, false if the dependency graph remains acyclic.
	 *
	 * @param string $consultationId The consultation being updated
	 * @param string[] $dependsOn The proposed dependency IDs
	 *
	 * @return bool True if a cycle would be created
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function validateDependencyCycle(string $consultationId, array $dependsOn): bool {
		return $this->records->dependencyGraph->wouldCreateCycle(
			consultationId: $consultationId,
			dependsOn: $dependsOn
		);
	}//end validateDependencyCycle()

	/**
	 * Request a deadline extension for a consultation.
	 *
	 * Records the extension request timestamp and justification.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param string $justification The justification for the extension request
	 *
	 * @return array<string, mixed> Updated consultation summary
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function requestExtension(string $consultationId, string $justification): array {
		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		$updateData = [
			'extensionRequestedAt' => $this->dates->nowAsMoment(),
			'extensionJustification' => $justification,
			'extensionApproved' => false,
		];

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: (string)$consultationId, changes: $updateData);

		$this->logger->info(
			'Extension requested for consultation ' . $consultationId,
			['app' => AppIdentity::APP_ID],
		);

		return [
			'id' => $consultationId,
			'extensionRequestedAt' => $updateData['extensionRequestedAt'],
			'extensionJustification' => $justification,
		];
	}//end requestExtension()

	/**
	 * Approve a deadline extension and update the deadline.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param string $newDeadline The new deadline date (Y-m-d format)
	 *
	 * @return array<string, mixed> Updated consultation summary
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable or date format invalid
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function approveExtension(string $consultationId, string $newDeadline): array {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDeadline) !== 1) {
			throw new RuntimeException('Invalid date format; expected Y-m-d');
		}

		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('consultation_schema');

		$updateData = [
			'latestResponseDate' => $newDeadline,
			'extensionApproved' => true,
		];

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: (string)$consultationId, changes: $updateData);

		$this->logger->info(
			'Extension approved for consultation ' . $consultationId . ', new deadline: ' . $newDeadline,
			['app' => AppIdentity::APP_ID],
		);

		return [
			'id' => $consultationId,
			'latestResponseDate' => $newDeadline,
			'extensionApproved' => true,
		];
	}//end approveExtension()

	/**
	 * Assert that every field required to create a consultation is present.
	 *
	 * @param array<string, mixed> $data Consultation data to validate
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If any required field is missing or empty
	 */
	private function assertRequiredConsultationFields(array $data): void {
		if (empty($data['parentCase']) === true) {
			throw new RuntimeException('parentCase is required');
		}

		if (empty($data['adviceAuthority']) === true) {
			throw new RuntimeException('adviceAuthority is required');
		}

		if (empty($data['questionFormulation']) === true) {
			throw new RuntimeException('questionFormulation is required');
		}

		if (empty($data['latestResponseDate']) === true) {
			throw new RuntimeException('latestResponseDate is required');
		}
	}//end assertRequiredConsultationFields()

	/**
	 * Raise the decidesk advice Decision for a consultation and persist its ref.
	 *
	 * Fails CLOSED — never authors the consultation advice outcome locally.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store        The OpenRegister object service, register and schema
	 * @param array{id: string, data: array<string, mixed>}                  $consultation The freshly created consultation UUID and its data
	 *
	 * @return string The decidesk decision reference
	 *
	 * @throws \RuntimeException If decidesk is unavailable (REQ-PDRD-002)
	 */
	private function raiseAndPersistAdviceDecision(array $store, array $consultation): string {
		[$objectService, $register, $schema] = [$store['objectService'], $store['register'], $store['schema']];
		[$consultationId, $data] = [$consultation['id'], $consultation['data']];
		try {
			$decisionRef = $this->raiseConsultationAdvice(register: $register, consultationId: $consultationId, data: $data);

			if ($consultationId !== '') {
				$this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $consultationId,
					changes: ['decisionRef' => $decisionRef]);
			}
		} catch (\RuntimeException $e) {
			throw $this->failedClosed(error: $e);
		}

		return $decisionRef;
	}//end raiseAndPersistAdviceDecision()

	/**
	 * Raise the decidesk advice Decision for a consultation.
	 *
	 * @param string               $register       The register slug
	 * @param string               $consultationId The freshly created consultation UUID
	 * @param array<string, mixed> $data           Consultation data used to build the decision payload
	 *
	 * @return string The decidesk decision reference
	 *
	 * @throws \RuntimeException If decidesk is unavailable (REQ-PDRD-002)
	 */
	private function raiseConsultationAdvice(string $register, string $consultationId, array $data): string {
		return $this->adviceDelegation->raiseAdviceDecision(
			subjectSchema: 'consultation',
			subjectId: $consultationId,
			payload: [
				'subjectRegister' => $register,
				'externalReference' => (string)$data['parentCase'],
				'subjectLabel' => (string)$data['consultationNumber'],
				'question' => (string)$data['questionFormulation'],
			],
		);
	}//end raiseConsultationAdvice()

	/**
	 * Log a failed advice Decision raise, and the error that fails the consultation closed.
	 *
	 * @param \RuntimeException $error Why the raise or the persist failed.
	 *
	 * @return RuntimeException The error to throw.
	 */
	private function failedClosed(\RuntimeException $error): RuntimeException {
		$this->logger->error(
			'Dossiq: createConsultation: decidesk advice Decision raise failed — failing closed: ' . $error->getMessage(),
			['app' => AppIdentity::APP_ID],
		);
		// REQ-PDRD-002: fail closed; surface the error.
		return new RuntimeException('Decision service unavailable: ' . $error->getMessage(), 0, $error);
	}//end failedClosed()

}//end class
