<?php

/**
 * Dossiq advice request filing.
 *
 * What a new advice request writes: the adviceRequest object in OpenRegister,
 * then the decidesk `advice` Decision it is made in, whose reference is stored
 * back on the request. Fails closed when decidesk does not answer.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/remaining-decision-delegation/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\AdviceTimerInterface;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Saves a new advice request and raises the decidesk Decision it is made in.
 *
 * @spec openspec/specs/remaining-decision-delegation/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class AdviceRequestFiling {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param AdviceDelegationService   $delegation      Advice delegation to decidesk (ADR-019).
	 * @param SettingsService           $settingsService Names the adviceRequest schema.
	 * @param LoggerInterface           $logger          The logger.
	 * @param AdviceTaskStore|null      $taskStore       The advice_store gateway (advice-onto-task 4.1).
	 * @param AdviceTimerInterface|null $timer           Arms the deadline timer of a request filed on a task.
	 */
	public function __construct(
		private readonly AdviceDelegationService $delegation,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?AdviceTaskStore $taskStore = null,
		private readonly ?AdviceTimerInterface $timer = null,
	) {
	}//end __construct()

	/**
	 * Save the advice request, raise its decidesk Decision, store the reference on it and file its task.
	 *
	 * @param array{objectService: object, register: string, data: array, payload: array} $advice The OpenRegister ObjectService,
	 *        the register id, the request data and the adviceRequest payload.
	 *
	 * @return array<string, mixed> The stored record, or [] when the save answered no array.
	 *
	 * @throws RuntimeException If decidesk fails closed
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-002-delegation-fails-closed-when-decidesk-is-unavailable
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function file(array $advice): array {
		if ($this->taskStore?->writesTasks() === true) {
			return $this->fileOnTask(advice: $advice);
		}

		$savedRecord     = $this->savedAdvice(advice: $advice);
		$advice['saved'] = $savedRecord;

		// The status the row holds now: the advice timer expires a request
		// with a deadline already past on its first save.
		$status = $this->delegateAdviceDecision(advice: $advice);
		if ($status !== null) {
			$savedRecord['status'] = $status;
		}

		// Dual-run (advice-onto-task 4.2): the task beside the row, in the row's state, when advice_store says so.
		$this->taskStore?->fileAdviceRequest(
			request: array_merge($advice['payload'], array_filter(['status' => $status])),
			rowId: (string)($savedRecord['id'] ?? ($savedRecord['uuid'] ?? ''))
		);

		return $savedRecord;
	}//end file()

	/**
	 * File an advice request as its task alone, with no row beside it.
	 *
	 * The decidesk Decision is raised first, on the id the request is filed under, so a
	 * decidesk that does not answer leaves nothing behind. A task the engine does not
	 * accept fails the request: the task is the only record, not a mirror that may lag.
	 *
	 * @param array<string, mixed> $advice The request: `payload`, `data`, `register`.
	 *
	 * @return array<string, mixed> The request as filed, with its `id` and its `task`.
	 *
	 * @throws RuntimeException When decidesk does not answer, or the engine does not accept the task.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function fileOnTask(array $advice): array {
		$requestId = $this->newRequestId();

		try {
			$this->delegation->raiseAdviceDecision(
				subjectSchema: 'adviesAanvraag',
				subjectId: $requestId,
				payload: $this->decisionPayload(advice: $advice),
			);
		} catch (RuntimeException $e) {
			$this->logger->error(
				'Dossiq: requestAdvice: decidesk advice Decision raise failed, failing closed: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			throw new RuntimeException('Decision service unavailable: ' . $e->getMessage(), 0, $e);
		}

		$taskId = $this->taskStore->fileAdviceRequest(request: $advice['payload'], rowId: $requestId);
		if ($taskId === '') {
			throw new RuntimeException('The advice request could not be saved as a task');
		}

		$this->armTimer(requestId: $requestId);

		return array_merge($advice['payload'], ['id' => $requestId, 'task' => $taskId]);
	}//end fileOnTask()

	/**
	 * Arm the deadline timer of a request filed as a task, from the task's due date.
	 *
	 * No row is saved under the task store, so the row listener never fires: the
	 * filing arms the timer itself. A request already past its deadline ends
	 * through the engine's timer path (outcome `expired`). A timer that cannot be
	 * armed never fails the filing; the repair step arms it later.
	 *
	 * @param string $requestId The new request's id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function armTimer(string $requestId): void {
		if ($this->timer === null) {
			return;
		}

		try {
			$row = $this->taskStore?->lookup()?->find(adviceId: $requestId);
			if ($row === null) {
				return;
			}

			if ($this->timer->sync(advice: $row) === AdviceTimerInterface::OVERDUE) {
				$this->taskStore?->followAdviceRequest(rowId: $requestId, update: ['status' => 'expired'], row: $row);
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq advice: the deadline timer of a new request could not be armed: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
		}
	}//end armTimer()

	/**
	 * A fresh id for a request that has no row to take one from.
	 *
	 * @return string A random version 4 UUID.
	 */
	private function newRequestId(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newRequestId()

	/**
	 * The case's advice requests from the task store, or null when the schema store answers.
	 *
	 * Only tasks that stand for an `adviesAanvraag` row (their id is that row,
	 * not the task) are advice on the case; a consultation's or an objection
	 * referral's task on the same object is not. Null under `schema`, and when
	 * the engine cannot be asked, so the caller reads the rows (dual-run).
	 * Newest request first.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, array<string, mixed>>|null The request rows, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function requestsOnCase(string $caseId): ?array {
		$rows = $this->taskStore?->lookup()?->onCase(caseId: $caseId);
		if ($rows === null) {
			return null;
		}

		$requests = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] !== $row['task']));
		// Newest first, as the case card lists them: an endpoint's rows are shown in the order they come.
		usort($requests, static fn (array $a, array $b): int => strcmp((string)($b['requestedAt'] ?? ''), (string)($a['requestedAt'] ?? '')));

		return $requests;
	}//end requestsOnCase()

	/**
	 * The case's advice requests, the most recently requested first; rows without a request date last.
	 *
	 * The case advice card reads the rows from an endpoint, which applies no sort of its own.
	 *
	 * @param array<int, array<string, mixed>> $rows The advice requests.
	 *
	 * @return array<int, array<string, mixed>> The same rows, newest first.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function newestFirst(array $rows): array {
		usort(
			$rows,
			static fn (array $left, array $right): int => strcmp((string)($right['requestedAt'] ?? ''), (string)($left['requestedAt'] ?? ''))
		);

		return $rows;
	}//end newestFirst()

	/**
	 * Save the adviceRequest payload and answer the stored record.
	 *
	 * @param array{objectService: object, register: string, data: array, payload: array} $advice The OpenRegister ObjectService,
	 *        the register id, the request data and the adviceRequest payload.
	 *
	 * @return array<string, mixed> The stored record, or [] when the save answered no array.
	 *
	 * @spec openspec/changes/archive/2026-06-13-vth-module/tasks.md#task-6
	 */
	private function savedAdvice(array $advice): array {
		$saved = $advice['objectService']->saveObject(
			object: $advice['payload'],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $advice['register'], schema: $this->adviceSchema()))
		);

		// OpenRegister answers the stored ObjectEntity, not an array. Reading
		// only an array dropped every real save: the request answered `[]`,
		// the decision was raised on the case instead of the advice, and no
		// decisionRef was ever stored on it.
		$savedRecord = [];
		if (is_array($saved) === true) {
			$savedRecord = $saved;
		} else if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			$serialized = $saved->jsonSerialize();
			if (is_array($serialized) === true) {
				$savedRecord = $serialized;
			}
		}

		return $savedRecord;
	}//end savedAdvice()


	/**
	 * Raise the decidesk `advice` Decision for a new advice request and
	 * persist its reference on the saved adviceRequest.
	 *
	 * The advice request travels as requestAdvice() wrote it: `objectService` (the
	 * OpenRegister ObjectService), `register` (the register id), `data` (the advice
	 * request data), `payload` (the persisted adviceRequest payload) and `saved`
	 * (the normalized saveObject() result).
	 *
	 * @param array<string, mixed> $advice The advice request.
	 *
	 * @return string|null The status the row holds after the reference was stored, or null when not known.
	 *
	 * @throws RuntimeException If decidesk fails closed
	 */
	private function delegateAdviceDecision(array $advice): ?string {
		// REQ-PDRD-001 / REQ-PDRD-002: the advice is *made* in decidesk. Raise a
		// decidesk `advice` Decision for this request and persist its ref. Fail
		// CLOSED — never author an advice outcome locally as a fallback.
		$saved = $advice['saved'];
		$adviceId = (string)($saved['id'] ?? ($saved['uuid'] ?? ''));
		$subjectId = (string)$advice['payload']['case'];
		if ($adviceId !== '') {
			$subjectId = $adviceId;
		}

		try {
			$decisionRef = $this->delegation->raiseAdviceDecision(
				subjectSchema: 'adviesAanvraag',
				subjectId: $subjectId,
				payload: $this->decisionPayload(advice: $advice),
			);

			if ($adviceId === '') {
				return null;
			}

			return $this->storeDecisionRef(advice: $advice + ['adviceId' => $adviceId], decisionRef: $decisionRef);
		} catch (RuntimeException $e) {
			$this->logger->error(
				'Dossiq: requestAdvice: decidesk advice Decision raise failed — failing closed: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			// Failing closed also means no request is left behind: the row was
			// saved first (decidesk needs its id), so it goes again.
			$this->withdraw(advice: $advice, adviceId: $adviceId);
			// REQ-PDRD-002: fail closed; surface the error.
			throw new RuntimeException('Decision service unavailable: ' . $e->getMessage(), 0, $e);
		}//end try
	}//end delegateAdviceDecision()

	/**
	 * Delete an advice request whose decision could not be raised.
	 *
	 * A delete that fails too is logged, not thrown: the caller is told about
	 * the decision service, which is what refused.
	 *
	 * @param array<string, mixed> $advice   The filing context: objectService and register.
	 * @param string               $adviceId The saved row's id, '' when nothing was saved.
	 *
	 * @return void
	 */
	private function withdraw(array $advice, string $adviceId): void {
		if ($adviceId === '') {
			return;
		}

		try {
			$advice['objectService']->deleteObject(
				new ObjectDeletion(uuid: $adviceId, target: new ObjectFindTarget(register: $advice['register'], schema: $this->adviceSchema()))
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: requestAdvice: the advice request without a decision could not be removed: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'adviceId' => $adviceId]
			);
		}
	}//end withdraw()


	/**
	 * Persist the decidesk Decision reference on the saved adviceRequest.
	 *
	 * Only the reference is written. The first save already ran the
	 * request's listeners, and the advice timer expires a request whose
	 * deadline has passed on that save; writing the first save's copy back
	 * whole put `requested` over `expired`, which the lifecycle refuses, so
	 * asking for advice with a past deadline failed. An object service with
	 * neither a patch nor a read (no installed OpenRegister has none) keeps
	 * the whole save.
	 *
	 * @param array<string, mixed> $advice      The advice request, with its `adviceId`.
	 * @param string               $decisionRef The decidesk Decision reference.
	 *
	 * @return string|null The status the stored row holds, or null when the store did not say.
	 *
	 * @spec openspec/specs/advice-management/spec.md
	 */
	private function storeDecisionRef(array $advice, string $decisionRef): ?string {
		$service = $advice['objectService'];
		if (method_exists($service, 'patchObject') === true || method_exists($service, 'find') === true) {
			$stored = $this->patchObjectAsArray(
				objectService: $service,
				register: $advice['register'],
				schema: $this->adviceSchema(),
				id: $advice['adviceId'],
				changes: ['decisionRef' => $decisionRef]
			);
			$status = $stored['status'] ?? null;
			if (is_string($status) === false || $status === '') {
				return null;
			}

			return $status;
		}

		$service->saveObject(
			object: array_merge(array_diff_key($advice['saved'], ['@self' => true]), ['decisionRef' => $decisionRef]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $advice['register'], schema: $this->adviceSchema()),
				uuid: $advice['adviceId']
			)
		);

		return null;
	}//end storeDecisionRef()


	/**
	 * What decidesk is told about the advice request.
	 *
	 * @param array<string, mixed> $advice See {@see self::delegateAdviceDecision()}.
	 *
	 * @return array<string, string>
	 */
	private function decisionPayload(array $advice): array {
		$data = $advice['data'];

		return [
			'subjectRegister' => $advice['register'],
			'externalReference' => (string)$advice['payload']['case'],
			'subjectLabel' => (string)($data['question'] ?? 'Adviesaanvraag'),
			'question' => (string)($data['question'] ?? ''),
			'advisor' => (string)$advice['payload']['advisor'],
		];
	}//end decisionPayload()


	/**
	 * The configured advice request schema.
	 *
	 * @return string The schema id or slug.
	 */
	private function adviceSchema(): string {
		$schema = (string)$this->settingsService->getConfigValue('advies_aanvraag_schema');
		if ($schema === '') {
			return 'adviesAanvraag';
		}

		return $schema;
	}//end adviceSchema()
}//end class
