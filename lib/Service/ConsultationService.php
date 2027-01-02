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
		$this->rules->assertRequiredFields(data: $data);

		// Generate unique consultation number.
		$data['consultationNumber'] = $this->records->repository->nextConsultationNumber(
			objectService: $objectService,
			register: $register,
			schema: $schema,
		);

		// Set defaults.
		$data['status'] = 'open';
		$data['createdAt'] = $this->dates->nowAsMoment();

		return $this->storeConsultation(data: $data);
	}//end createConsultation()

	/**
	 * Store a new consultation as its task only, or as a row (and the task beside it).
	 *
	 * @param array<string, mixed> $data The validated consultation data, with number and defaults
	 *
	 * @return array<string, mixed> Created consultation with ID and number
	 *
	 * @throws \RuntimeException If decidesk refuses or the store fails
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function storeConsultation(array $data): array {
		if ($this->records->writesTasks() === true) {
			return $this->createTaskConsultation(data: $data);
		}

		[$register, $schema] = $this->requireConsultationSchema();
		$store = ['objectService' => $this->requireObjectService(), 'register' => $register, 'schema' => $schema];
		$target = new ObjectFindTarget(register: $register, schema: $schema);
		$saved = $store['objectService']->saveObject(object: $data, options: new ObjectSaveOptions(target: $target));
		$consultationId = (string)$this->records->savedId(consultation: $saved, data: $data);

		// REQ-PDRD-001 / REQ-PDRD-002: a consultatie is an advice request that
		// is *decided* in decidesk. Raise a decidesk `advice` Decision and
		// persist its ref. Fail CLOSED: never author the consultation advice
		// outcome locally as a fallback, and leave no request behind when the
		// raise refuses (the row was saved first because the raise needs its id).
		$decisionRef = $this->raiseAndPersistAdviceDecision(store: $store, consultation: ['id' => $consultationId, 'data' => $data]);

		// The advice request is the first obligation, placed after the raise so a refused request places none;
		// dual-run (advice-onto-task 4.2): the task beside the row, when advice_store says so.
		$this->records->followRow(consultationId: $consultationId, data: $data);

		return $this->createdSummary(consultationId: $consultationId, data: $data, decisionRef: $decisionRef);
	}//end storeConsultation()

	/**
	 * Create a consultation as its advice task only, without a consultation row.
	 *
	 * @param array<string, mixed> $data The validated consultation data, with number and defaults
	 *
	 * @return array<string, mixed> Created consultation with ID and number
	 *
	 * @throws \RuntimeException If decidesk refuses or the task cannot be written
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function createTaskConsultation(array $data): array {
		$register = (string)$this->settingsService->getConfigValue('register');
		$filed = $this->records->taskFiling(rules: $this->rules)->file(
			data: $data,
			hooks: [
				'raise'  => fn (string $id): string => $this->raiseConsultationAdvice(register: $register, consultationId: $id, data: $data),
				'refuse' => fn (\RuntimeException $error): RuntimeException => $this->failedClosed(error: $error),
			]
		);

		return $this->createdSummary(consultationId: $filed['id'], data: $data, decisionRef: $filed['decisionRef']);
	}//end createTaskConsultation()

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

		$updateData = $this->statusChanges(newStatus: $newStatus);
		$this->records->writeRow(consultationId: (string)$consultationId, changes: $updateData);

		// Advice-onto-task 4.3: an answer or a withdrawal follows onto the consultation's task.
		$this->followOntoTask(consultationId: (string)$consultationId, update: $updateData);

		// Meeting the obligation is what RELEASES the case, and it happens on
		// the same act that answers the advice request rather than on a sweep
		// that would notice later. A status this service treats as still
		// blocking leaves the obligation exactly as it is.
		$stored = $this->getConsultation(consultationId: $consultationId) ?? [];
		$this->records->settlement->settle(consultationId: (string)$consultationId, row: ['status' => $newStatus] + $stored);

		$this->logger->info(
			'Consultation ' . $consultationId . ' status updated to ' . $newStatus,
			['app' => AppIdentity::APP_ID],
		);

		return ['id' => $consultationId, 'status' => $newStatus];
	}//end updateStatus()

	/**
	 * Follow a status change onto the consultation's task, refusing a close that nothing records.
	 *
	 * A task-only consultation has no row, so a close whose processed mark the task did not record would
	 * answer `closed` and store nothing.
	 *
	 * @param string               $consultationId The consultation UUID
	 * @param array<string, mixed> $update         The patch the transition wrote
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the close is not recorded anywhere.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function followOntoTask(string $consultationId, array $update): void {
		$followed = $this->records->taskStore?->consultationFollower()->follow(rowId: $consultationId, update: $update);
		$rowless = $this->records->keepsRow(consultationId: $consultationId) === false;
		if (($update['status'] ?? '') === 'closed' && $this->records->taskStore !== null && $rowless === true && $followed !== true) {
			throw new RuntimeException('The consultation could not be closed: its task did not record that the advice was processed');
		}
	}//end followOntoTask()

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

		$updateData = $this->adviceChanges(advies: $advies, response: $response);
		$this->records->writeAnswer(consultationId: $consultationId, changes: $updateData);

		// The answer is what the obligation waits on, as for a status move: an
		// answered mandatory advice that left its obligation open withheld the
		// step to the decision for ever (case-type-advice-types 4.1, live).
		$this->records->settlement->settle(consultationId: (string)$consultationId, row: ['status' => $updateData['status'], 'advice' => $advies]);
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
		// Advice-onto-task: a consultation held as a task is withdrawn by cancelling that task; it has no row to delete.
		$cancelled = $this->records->taskStore?->consultationFollower()->follow(
			rowId: (string)$consultationId,
			update: ['status' => 'withdrawn']
		) === true;
		if ($cancelled === true) {
			return $this->deleteRowOfCancelledTask(consultationId: $consultationId);
		}

		// Its task was cancelled when it was withdrawn, and the engine refuses a second cancel; there is no row.
		return $this->records->isWithdrawnTaskOnly(consultationId: $consultationId) === true
			|| $this->records->repository->deleteConsultation(consultationId: $consultationId);
	}//end deleteConsultation()

	/**
	 * Delete the row of a consultation whose task was just cancelled, if it has one.
	 *
	 * @param string $consultationId The consultation UUID
	 *
	 * @return bool Always true: a task-only consultation has no row, and the cancelled task is the whole delete.
	 */
	private function deleteRowOfCancelledTask(string $consultationId): bool {
		try {
			$this->records->repository->deleteConsultation(consultationId: $consultationId);
		} catch (\Throwable) {
			// A task-only consultation has no row.
			return true;
		}

		return true;
	}//end deleteRowOfCancelledTask()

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
		$blocking = [];

		foreach ($this->guardedConsultations(caseId: $caseId) as $consultation) {
			if ($this->consultationBlocks(consultation: $consultation) === true) {
				$blocking[] = $consultation;
			}
		}

		return $blocking;
	}//end getBlockingConsultations()

	/**
	 * The case's consultations the blocking guard reads.
	 *
	 * Under `task` no row is written, so they come from their tasks
	 * (advice-onto-task 4.10d); under `schema` the guard keeps reading the
	 * rows, which hold the obligations it settles (4.3).
	 *
	 * @param string $caseId The parent case UUID
	 *
	 * @return array<int, array<string, mixed>> The consultations.
	 */
	private function guardedConsultations(string $caseId): array {
		if ($this->records->writesTasks() === true) {
			return $this->records->repository->consultationsOnCase(caseId: $caseId);
		}

		return $this->records->repository->getConsultationsForCase(caseId: $caseId);
	}//end guardedConsultations()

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
		$updateData = [
			'extensionRequestedAt' => $this->dates->nowAsMoment(),
			'extensionJustification' => $justification,
			'extensionApproved' => false,
		];
		$this->recordExtension(consultationId: (string)$consultationId, updateData: $updateData);

		$this->logger->info('Extension requested for consultation ' . $consultationId, ['app' => AppIdentity::APP_ID]);

		return [
			'id' => $consultationId,
			'extensionRequestedAt' => $updateData['extensionRequestedAt'],
			'extensionJustification' => $justification,
		];
	}//end requestExtension()

	/**
	 * Record an extension request on the row, when there is one, and on the task.
	 *
	 * @param string               $consultationId The consultation UUID.
	 * @param array<string, mixed> $updateData     The extension keys.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the consultation has no row and its task did not record the request.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function recordExtension(string $consultationId, array $updateData): void {
		$recorded = $this->records->taskStore?->consultationFollower()->requestExtension(rowId: $consultationId, request: $updateData);
		// Under the task store a consultation opened there has no row; its task alone records the request.
		if ($this->records->keepsRow(consultationId: $consultationId) === true) {
			$target = [$this->settingsService->getConfigValue('register'), $this->settingsService->getConfigValue('consultation_schema')];
			$this->patchObjectAsArrayUnscoped(objectService: $this->requireObjectService(), target: $target, id: $consultationId, changes: $updateData);
			return;
		}

		if ($recorded !== true) {
			throw new RuntimeException('The extension request could not be recorded on the consultation\'s task');
		}
	}//end recordExtension()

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

		$this->patchExtendedRow(consultationId: (string)$consultationId, newDeadline: $newDeadline);
		$this->records->taskStore?->consultationFollower()->extend(rowId: (string)$consultationId, newDeadline: $newDeadline);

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
	 * Store the approved deadline on the consultation's row, when it has one.
	 *
	 * Under the task store a consultation opened there has no row; its task carries the deadline.
	 *
	 * @param string $consultationId The consultation UUID
	 * @param string $newDeadline    The new deadline date (Y-m-d)
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If OpenRegister is unavailable
	 */
	private function patchExtendedRow(string $consultationId, string $newDeadline): void {
		$objectService = $this->requireObjectService();
		if ($this->records->writesTasks() === true && $this->records->repository->findRow(consultationId: $consultationId) === null) {
			return;
		}

		$this->patchObjectAsArrayUnscoped(
			objectService: $objectService,
			target: [$this->settingsService->getConfigValue('register'), $this->settingsService->getConfigValue('consultation_schema')],
			id: $consultationId,
			changes: ['latestResponseDate' => $newDeadline, 'extensionApproved' => true]
		);
	}//end patchExtendedRow()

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
		$decisionRef = $this->raiseOrWithdraw(register: $store['register'], consultation: $consultation);
		$this->persistDecisionRef(store: $store, consultation: $consultation + ['decisionRef' => $decisionRef]);

		return $decisionRef;
	}//end raiseAndPersistAdviceDecision()

	/**
	 * Raise the advice Decision, or take the saved consultation back when decidesk refuses.
	 *
	 * @param string                                        $register     The register slug
	 * @param array{id: string, data: array<string, mixed>} $consultation The freshly created consultation UUID and its data
	 *
	 * @return string The decidesk decision reference
	 *
	 * @throws \RuntimeException If decidesk is unavailable (REQ-PDRD-002)
	 */
	private function raiseOrWithdraw(string $register, array $consultation): string {
		try {
			return $this->raiseConsultationAdvice(register: $register, consultationId: $consultation['id'], data: $consultation['data']);
		} catch (\RuntimeException $e) {
			// The row was saved first because the raise needs its id: take it back, or,
			// when even that fails, place the obligation so the case stays held (live, 7 Dec).
			$this->records->adviceObligations(rules: $this->rules)->withdrawOrHold(consultationId: $consultation['id'], data: $consultation['data']);

			throw $this->failedClosed(error: $e);
		}
	}//end raiseOrWithdraw()

	/**
	 * Write the raised Decision's ref onto the consultation, or hold the case when that fails.
	 *
	 * @param array{objectService: object, register: string, schema: string}         $store        The OpenRegister object service, register and schema
	 * @param array{id: string, data: array<string, mixed>, decisionRef: string}    $consultation The consultation and the ref decidesk answered
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If the ref cannot be written
	 */
	private function persistDecisionRef(array $store, array $consultation): void {
		if ($consultation['id'] === '') {
			return;
		}

		try {
			$this->patchObjectAsArray(objectService: $store['objectService'], register: $store['register'], schema: $store['schema'],
				id: $consultation['id'], changes: ['decisionRef' => $consultation['decisionRef']]);
		} catch (\RuntimeException $e) {
			// The Decision exists in decidesk, so the row stays as its subject;
			// the obligation holds the case until the advice is settled.
			$this->records->adviceObligations(rules: $this->rules)->place(consultationId: $consultation['id'], data: $consultation['data']);

			throw $this->failedClosed(error: $e);
		}
	}//end persistDecisionRef()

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
