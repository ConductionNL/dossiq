<?php

/**
 * A completed task wakes the run that asked for it.
 *
 * A task is an OpenRegister `Task` row owned by the flow engine, and the
 * engine announces terminality itself: `TaskService` dispatches one
 * {@see TaskTerminalEvent} after the terminal write commits. This listener is
 * therefore where the human step closes: it sees that announcement,
 * recognises a task that a flow is waiting on, and signals the run.
 *
 * It listens to the ENGINE event rather than `ObjectUpdatedEvent` because
 * nothing writes a `caseTask` object any more, so an object-update listener
 * would never fire again. A run waiting on an `openregister.user-task` task is
 * woken by OpenRegister's own `UserTaskTerminalListener`; this listener serves
 * the tasks `dossiq.createTask` writes.
 *
 * THE GUARD IS THE ENGINE'S NOW. This path used to consult the assignee rule
 * itself, because `FlowRunService::signal()` delivers unconditionally and the
 * HTTP guard was not inherited. openregister#3332 turned that duty into one
 * seam: {@see FlowRunSignalService::answerByUuid()} resolves the run, applies the
 * recorded-assignee rule (group resolution included), audits a refusal, and
 * delivers — so there is nothing left here to remember. A refusal arrives as
 * one typed {@see FlowSignalRefused}, whose reason says exactly what was
 * withheld and why.
 *
 * WHY IT NEVER BLOCKS THE UPDATE. The task is already saved by the time this
 * runs. Refusing here cannot un-complete it, so a refusal means "the task is
 * completed but the run is not resumed" — recorded loudly, because the
 * alternative (resuming anyway) is the security hole the seam exists to close.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Exception\FlowSignalRefused;
use OCA\OpenRegister\Service\Flow\FlowRunSignalService;
use OCA\OpenRegister\Service\Flow\RunSignal;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Resumes a suspended flow run when the task it is waiting on is completed.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/task-management/spec.md
 */
class TaskCompletionResumeListener implements IEventListener {
	/**
	 * The task status that means the person has answered.
	 *
	 * @var string
	 */
	private const STATUS_COMPLETED = 'completed';

	/**
	 * Constructor.
	 *
	 * @param FlowRunSignalService $signals     The engine's guarded signal seam:
	 *                                          resolve, assignee guard, audit and
	 *                                          delivery in one call.
	 * @param IUserSession         $userSession Identifies who completed the task.
	 * @param LoggerInterface      $logger      The logger.
	 */
	public function __construct(
		private readonly FlowRunSignalService $signals,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resume the run this task was blocking, if it was blocking one.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof TaskTerminalEvent) === false) {
			return;
		}

		$task = $this->completedFlowTask(event: $event);
		if ($task === null) {
			return;
		}

		$this->resume(task: $task);
	}//end handle()

	/**
	 * Answer the run the completed task names, recording a refusal or failure.
	 *
	 * @param array<string, mixed> $task The completed flow task.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function resume(array $task): void {
		$runUuid = (string)$task['flowRun'];
		$uid = $this->userSession->getUser()?->getUID();

		try {
			$this->signals->answerByUuid(runUuid: $runUuid, signal: $this->completionSignal(task: $task, uid: $uid));
		} catch (FlowSignalRefused $e) {
			$this->recordRefusal(refusal: $e, completion: ['runUuid' => $runUuid, 'task' => $task, 'uid' => $uid]);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: could not resume flow run ' . $runUuid . ' after its task was completed',
				['error' => $e->getMessage(), 'task' => ($task['id'] ?? null)]
			);
		}//end try
	}//end resume()

	/**
	 * The signal that answers the task's node as completed.
	 *
	 * @param array<string, mixed> $task The completed flow task.
	 * @param string|null          $uid  Who completed it.
	 *
	 * @return RunSignal The signal.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function completionSignal(array $task, ?string $uid): RunSignal {
		return new RunSignal(
			payload: [
				// A resume with no `decision` is a nudge, not an answer, and
				// the awaiting node suspends again. Saying `completed`
				// explicitly is what makes this an answer.
				'decision' => 'completed',
				'node' => (string)$task['flowNode'],
				'taskId' => (string)($task['id'] ?? ''),
				'completedBy' => (string)$uid,
			],
			actorUid: $uid,
			// Addressing the node the task names makes the guard check THAT
			// node's recorded assignee, so a run awaiting two steps never
			// refuses this one for the other's audience.
			nodeId: (string)$task['flowNode'],
		);
	}//end completionSignal()

	/**
	 * Record a refusal at the loudness its reason deserves.
	 *
	 * Only NOT_ASSIGNEE is an access refusal — the wrong person tried to
	 * advance somebody else's step, and the engine has already audited it; the
	 * warning here ties that audit to the task. The other reasons are ordinary
	 * life: a task naming a run that no longer exists is completable, it simply
	 * has nothing left to wake, and a run that is no longer suspended needed no
	 * waking. Neither is the completer's fault, so neither is raised.
	 *
	 * @param FlowSignalRefused    $refusal    The typed refusal.
	 * @param array<string, mixed> $completion The run the task named (`runUuid`), the completed task (`task`)
	 *                                         and who completed it (`uid`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function recordRefusal(FlowSignalRefused $refusal, array $completion): void {
		[$runUuid, $task, $uid] = [$completion['runUuid'], $completion['task'], $completion['uid']];
		if ($refusal->getReason() === FlowSignalRefused::NOT_ASSIGNEE) {
			$this->logger->warning(
				'Dossiq: the engine refused to resume flow run ' . $runUuid
					. ' — the user who completed the task is not the assignee of the awaiting step',
				['task' => ($task['id'] ?? null), 'user' => $uid, 'node' => $task['flowNode']]
			);
			return;
		}

		$this->logger->info(
			'Dossiq: a completed task named flow run ' . $runUuid . ', which could not be signalled: ' . $refusal->getMessage(),
			['task' => ($task['id'] ?? null), 'reason' => $refusal->getReason()]
		);
	}//end recordRefusal()

	/**
	 * The task this event just completed, when it is one a flow is waiting on.
	 *
	 * Returns null for everything else: a write whose transaction has not
	 * committed and may still roll back, a task belonging to no run, a task
	 * naming no node, and a terminal state that is not a completion. Each of
	 * those is an ordinary thing to happen and must resume nothing.
	 *
	 * @param TaskTerminalEvent $event The engine's terminal event.
	 *
	 * @return array|null The task, or null when nothing should be resumed.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function completedFlowTask(TaskTerminalEvent $event): ?array {
		// UNCOMMITTED means the transaction may still roll back. Signalling a
		// run on it would resume a flow over a completion that never happened.
		if ($event->isCommitted() === false) {
			return null;
		}

		try {
			$entity = $event->getTask();
			$task = [
				'flowRun'  => (string)($entity->getRunUuid() ?? ''),
				'flowNode' => (string)($entity->getNodeId() ?? ''),
				'status'   => (string)($entity->getState() ?? ''),
				'id'       => (string)($entity->getUuid() ?? ''),
			];
		} catch (Throwable $e) {
			return null;
		}

		// Both are required. A task naming a run but no node cannot say WHICH
		// of that run's awaiting nodes it answers, so it resumes nothing rather
		// than guessing.
		if ($task['flowRun'] === '' || $task['flowNode'] === '') {
			return null;
		}

		// Only a COMPLETION answers the question. `terminated` and `disabled`
		// are the question being withdrawn, and a run that carried on past a
		// cancelled ask would proceed as though somebody had answered it.
		// The engine fires this event for all three.
		if ($task['status'] !== self::STATUS_COMPLETED) {
			return null;
		}

		return $task;
	}//end completedFlowTask()

}//end class
