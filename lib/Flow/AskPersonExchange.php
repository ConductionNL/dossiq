<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Flow
 * @package   OCA\Dossiq\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use DateTime;
use OCA\Dossiq\Kernel\Contracts\AssigneeResolverInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * One ask of a person: create the task, wait, and read the answer off it.
 *
 * Moved out of `DossiqAskPersonNode` unchanged (method-decomposition 8gg).
 * The node keeps what the flow catalogue asks of it and its config check; this
 * class holds the cycle the node's docblock explains: the task is created on
 * the first pass only, every later pass (a signal or a heartbeat) re-reads the
 * task the resume slot names, and its terminal status, not the signal,
 * decides the answer.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */
final class AskPersonExchange {

    /**
     * Minutes between heartbeats when the config names none.
     *
     * @var integer
     */
    private const DEFAULT_HEARTBEAT_MINUTES = 30;

    /**
     * The shortest heartbeat this node will honour.
     *
     * A lower one is not faster: a completed task wakes the run immediately
     * through the signal, and the heartbeat is what delivers the answer in the
     * case where that signal was refused or lost. It bounds how late a
     * recovery can be, not how quick the normal path is.
     *
     * @var integer
     */
    private const MIN_HEARTBEAT_MINUTES = 5;

    /**
     * The status that means the person answered.
     *
     * @var string
     */
    private const STATUS_COMPLETED = 'completed';

    /**
     * The statuses a task never leaves, from the task schema's own CMMN
     * vocabulary — the same three its `isTerminalStatus` calculation names.
     *
     * Only `completed` is an ANSWER. The other two are the question being
     * withdrawn, which is why reaching them fails the step rather than
     * continuing: a case that carried on past a cancelled ask would proceed as
     * though somebody had answered it, and nobody did.
     *
     * @var string[]
     */
    private const TERMINAL_STATUSES = [
        self::STATUS_COMPLETED,
        'terminated',
        'disabled',
    ];



    /**
     * Constructor.
     *
     * @param AskPersonTaskStore        $tasks     The task rows this ask writes and reads back.
     * @param AssigneeResolverInterface $assignees The app's one answer to who work goes to.
     * @param LoggerInterface           $logger    The logger.
     *
     * @return void
     *
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function __construct(
        private readonly AskPersonTaskStore $tasks,
        private readonly AssigneeResolverInterface $assignees,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()


    /**
     * Create the task on the first pass; on every later pass, read it.
     *
     * The whole shape of this method is the recovery: a re-entry — a wake from
     * the completion signal, or a heartbeat with nothing in hand — asks the
     * TASK whether it is finished. That makes the heartbeat able to deliver an
     * answer whose signal never arrived, which is the difference between a
     * safety net and a timer that only ever re-suspends.
     *
     * @param FlowNodeCall $call The items, the step config and the run context.
     *
     * @return array The items, each carrying the answer.
     *
     * @throws FlowSuspension While the task is outstanding, or unreadable.
     * @throws RuntimeException When the node has no resume slot, its task is
     *                          gone, or the ask was withdrawn.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    public function run(FlowNodeCall $call): array {
        $run    = $this->startRun(call: $call);
        $taskId = trim((string) $run->resume->get(key: 'taskId', default: ''));
        if ($taskId === '') {
            $this->createTask(run: $run);

            throw $this->suspension(config: $run->config);
        }

        return $this->answerCompleted(run: $run, taskId: $taskId);

    }//end run()

    /**
     * The run's items, configuration, context and this node's resume slot.
     *
     * @param FlowNodeCall $call The call this node was given.
     *
     * @return AskPersonRun The run.
     *
     * @throws RuntimeException When the node has no resume slot.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function startRun(FlowNodeCall $call): AskPersonRun {
        $resume = $this->resumeSlot(context: $call->context);

        return new AskPersonRun(
            items: $call->items,
            config: $call->config,
            context: $call->context,
            resume: $resume
        );

    }//end startRun()

    /**
     * Read the awaited task and, once completed, route its answer onto the items.
     *
     * @param AskPersonRun $run    The run.
     * @param string       $taskId The task id held in the slot.
     *
     * @return array The items, each carrying the answer.
     *
     * @throws FlowSuspension While the task is outstanding.
     * @throws RuntimeException When the task is gone or ended without an answer.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function answerCompleted(AskPersonRun $run, string $taskId): array {
        $task = $this->readTask(taskId: $taskId, run: $run);
        $this->assertCompleted(task: $task, taskId: $taskId, config: $run->config);

        return $this->placeAnswer(
            run: $run,
            answer: $this->answerFor(task: $task, taskId: $taskId, run: $run)
        );

    }//end answerCompleted()

    /**
     * This node's resume slot from the run context.
     *
     * @param array $context Run-level metadata.
     *
     * @return FlowNodeResumeState The slot.
     *
     * @throws RuntimeException When the node has no resume slot.
     */
    private function resumeSlot(array $context): FlowNodeResumeState {
        $resume = ($context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
        if (($resume instanceof FlowNodeResumeState) === false) {
            // Without a slot there is nowhere to record that the task exists,
            // so a heartbeat would create another one every time it woke, and
            // nothing would name the task to re-read. Refusing is the safe
            // direction: a step that cannot be made idempotent must not run.
            throw new RuntimeException('dossiq.askPerson requires a node resume slot');
        }

        return $resume;
    }//end resumeSlot()

    /**
     * Read the task this run is waiting on.
     *
     * @param string       $taskId The task id.
     * @param AskPersonRun $run    The step configuration and this node's resume slot.
     *
     * @return array The task.
     *
     * @throws FlowSuspension When the task store is unreachable.
     * @throws RuntimeException When the task is gone.
     */
    private function readTask(string $taskId, AskPersonRun $run): array {
        try {
            $task = $this->tasks->find(taskId: $taskId);
        } catch (Throwable $failure) {
            // Storage was unreachable, not the task absent. Parking again
            // costs one heartbeat; concluding "gone" from a hiccup would fail
            // a case whose task is sitting there answered.
            $this->logger->warning(
                'Dossiq askPerson: could not read task ' . $taskId . '; waiting another heartbeat',
                ['error' => $failure->getMessage(), 'node' => $run->resume->nodeId()]
            );

            throw $this->suspension(config: $run->config);
        }//end try

        if ($task === null) {
            // The row this run was waiting on is gone. Waiting further would
            // wait forever; carrying on would invent an answer.
            throw $this->taskGone(taskId: $taskId);
        }

        return $task;
    }//end readTask()

    /**
     * The refusal for a task the run was waiting on that no longer exists.
     *
     * @param string $taskId The task id.
     *
     * @return RuntimeException The refusal.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function taskGone(string $taskId): RuntimeException {
        return new RuntimeException(
            sprintf('Task %s, which dossiq.askPerson was waiting on, no longer exists.', $taskId)
        );

    }//end taskGone()

    /**
     * Suspend while the task is open, refuse when it ended without an answer.
     *
     * @param array  $task   The task.
     * @param string $taskId The task id.
     * @param array  $config The step configuration.
     *
     * @return void
     *
     * @throws FlowSuspension While the task is outstanding.
     * @throws RuntimeException When the task ended other than completed.
     */
    private function assertCompleted(array $task, string $taskId, array $config): void {
        $status = strtolower(trim((string) ($task['status'] ?? '')));
        if (in_array($status, self::TERMINAL_STATUSES, true) === false) {
            // Reassigned, re-dated, a checklist item ticked: none of those is
            // an answer. Suspend again, and do NOT touch the slot.
            throw $this->suspension(config: $config);
        }

        if ($status !== self::STATUS_COMPLETED) {
            throw new RuntimeException(
                sprintf(
                    'Task %s was %s, so the question dossiq.askPerson asked will never be answered.',
                    $taskId,
                    $status
                )
            );
        }
    }//end assertCompleted()


    /**
     * Create the task, once, and remember which one it is.
     *
     * @param AskPersonRun $run The items, step configuration, run context and resume slot.
     *
     * @return void
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function createTask(AskPersonRun $run): void {
        $caseId   = $this->caseIdFrom(items: $run->items);
        $assignee = $this->renderedAssignee(config: $run->config, items: $run->items);
        $taskId   = $this->tasks->create(
            task: $this->buildTask(caseId: $caseId, assignee: $assignee, run: $run)
        );

        $this->rememberTask(run: $run, created: ['taskId' => $taskId, 'assignee' => $assignee]);

        $this->logger->info(
            'Dossiq askPerson: created task ' . $taskId . ' and suspended the run',
            ['case' => $caseId, 'node' => $run->resume->nodeId()]
        );

    }//end createTask()

    /**
     * Record in the node's resume slot which task this run waits on.
     *
     * @param AskPersonRun                             $run     The step configuration and this node's resume slot.
     * @param array{taskId: string, assignee: string} $created The created task's id, and the RENDERED assignee.
     *
     * @return void
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function rememberTask(AskPersonRun $run, array $created): void {
        $run->resume->merge(
            values: [
                'taskId'   => $created['taskId'],
                'askedAt'  => (new DateTime())->format('c'),
                'question' => trim((string) ($run->config['question'] ?? '')),
                // Read back by OpenRegister's resume guard, which refuses a
                // signal from anyone but this person or their group. The
                // RENDERED name, never the raw template: the guard compares
                // this against real uids and group ids, so a stored literal
                // "{{ case.assignee }}" would refuse every real user.
                'assignee' => $created['assignee'],
            ]
        );

    }//end rememberTask()


    /**
     * The suspension this node parks on, with a reason that names what is
     * being waited for so a paused case explains itself.
     *
     * @param array $config The step configuration.
     *
     * @return FlowSuspension The suspension to throw.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function suspension(array $config): FlowSuspension {
        $question = trim((string) ($config['question'] ?? ''));
        if ($question === '') {
            $question = 'a task';
        }

        return new FlowSuspension(
            resumeAt: $this->heartbeatAt(config: $config),
            reason: sprintf('waiting for a person: %s', $question)
        );

    }//end suspension()


    /**
     * The answer the flow routes on, taken from the task.
     *
     * THE TASK DECIDES, THE SIGNAL DECORATES. The row's status is what makes
     * this an answer, so it is written last and cannot be overridden; the
     * wake's payload contributes only what the row does not carry — who
     * completed it, which the schema does not record. On the heartbeat path
     * there is no payload at all, and `recovered` says so, because a run that
     * advanced without its wake is worth being able to find afterwards.
     *
     * @param array        $task   The terminal task.
     * @param string       $taskId The task id held in the slot.
     * @param AskPersonRun $run    The run context and this node's resume slot.
     *
     * @return array The answer bag.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function answerFor(array $task, string $taskId, AskPersonRun $run): array {
        $signal    = $this->signalOf(run: $run);
        $recovered = ($signal === []);
        if ($recovered === true) {
            $this->logRecovered(answered: ['task' => $task, 'taskId' => $taskId], run: $run);
        }

        return array_merge(
            $signal,
            $this->completionFields(answered: ['task' => $task, 'taskId' => $taskId], run: $run),
            ['recovered' => $recovered]
        );

    }//end answerFor()

    /**
     * The fields the row decides: status, task, node and completion date.
     *
     * @param array{task: array, taskId: string} $answered The terminal task, and the task id held in the slot.
     * @param AskPersonRun                       $run      The resume slot.
     *
     * @return array The fields.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function completionFields(array $answered, AskPersonRun $run): array {
        return [
            'decision'      => self::STATUS_COMPLETED,
            'status'        => self::STATUS_COMPLETED,
            'taskId'        => $answered['taskId'],
            'node'          => $run->resume->nodeId(),
            'completedDate' => (string) ($answered['task']['completedDate'] ?? ''),
        ];

    }//end completionFields()

    /**
     * The completion signal the wake carried, empty on the heartbeat path.
     *
     * @param AskPersonRun $run The run context.
     *
     * @return array The signal payload.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function signalOf(AskPersonRun $run): array {
        $signal = ($run->context[FlowRunService::SIGNAL_CONTEXT_KEY] ?? null);
        if (is_array($signal) === false) {
            return [];
        }

        return $signal;

    }//end signalOf()

    /**
     * Log that a heartbeat, not the completion signal, delivered the answer.
     *
     * @param array{task: array, taskId: string} $answered The terminal task, and the task id held in the slot.
     * @param AskPersonRun                       $run      The resume slot.
     *
     * @return void
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function logRecovered(array $answered, AskPersonRun $run): void {
        $this->logger->info(
            'Dossiq askPerson: a heartbeat delivered the answer to task ' . $answered['taskId']
                . '; its completion signal never reached the run',
            ['node' => $run->resume->nodeId(), 'case' => (string) ($answered['task']['case'] ?? '')]
        );

    }//end logRecovered()


    /**
     * Write the answer onto every item, under the configured key.
     *
     * Onto every item, not into the run: the steps after this route per item,
     * and a switch cannot branch on something only the run holds.
     *
     * @param AskPersonRun $run    The items to pass on and the step configuration.
     * @param array        $answer The answer bag.
     *
     * @return array The items, each carrying the answer.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function placeAnswer(AskPersonRun $run, array $answer): array {
        $key = trim((string) ($run->config['signalKey'] ?? ''));
        if ($key === '') {
            $key = 'answer';
        }

        $out = [];
        foreach ($run->items as $item) {
            if (is_array($item) === true) {
                $json         = (array) ($item['json'] ?? []);
                $json[$key]   = $answer;
                $item['json'] = $json;
            }

            $out[] = $item;
        }

        return $out;

    }//end placeAnswer()


    /**
     * The case the items carry.
     *
     * @param array $items The input items; the first carries the case.
     *
     * @return string The case id.
     *
     * @throws RuntimeException When there is no case to attach a task to.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function caseIdFrom(array $items): string {
        $case  = [];
        $first = ($items[0] ?? null);
        if (is_array($first) === true) {
            $case = (array) ($first['json'] ?? []);
        }

        $caseId = (string) ($case['id'] ?? ($case['uuid'] ?? ''));
        if ($caseId === '') {
            throw new RuntimeException('dossiq.askPerson had no case to attach a task to');
        }

        return $caseId;

    }//end caseIdFrom()


    /**
     * The assignee this ask resolves to, rendered against the case.
     *
     * A declared flow cannot name a real person: the uid differs per case, so
     * the shipped declaration says `{{ case.assignee }}` and somebody must
     * render it. The engine does not — it templates only inside its own
     * set-fields and object-read nodes — so a node that stamps authored values
     * onto storage renders them itself, exactly as OpenRegister's own
     * value-bearing nodes do through FlowValueTemplate. Storing the literal is
     * what orphaned every applicant task live: FlowRunAssignee compared real
     * uids against the un-rendered placeholder and refused all of them.
     *
     * 🔴 AN EMPTY RENDERING NEVER FALLS BACK TO NOBODY. A template that
     * resolves to nothing would create an UNASSIGNED task, and OpenRegister's
     * resume guard deliberately lets anyone answer a step that names no
     * assignee — so a quiet empty here would open the case's progress to any
     * authenticated user.
     *
     * 🔴 BUT REFUSING WAS NOT A DEFINED BEHAVIOUR EITHER, AND IT KILLED RUNS.
     * `{{ case.assignee }}` is the shipped spelling, and `assignee` is NOT in
     * the case schema's `required`: a case filed from the New case dialog with
     * only a title and a case type has none. The step then threw, the run
     * failed, and the case sat in `Wacht op aanvulling` with nothing waiting
     * on it and no task for anybody. Reproduced twice on clean installs.
     *
     * So a declaration may name an `assigneeFallback`: the principal the ask
     * goes to when the primary resolves to nobody. That is a DECLARED second
     * choice, not a silent one. It is written in the flow, CaseFlowDeclaration
     * Test requires it of every templated assignee, and ProvisionAssignedGroups
     * Test requires the group it names to be provisioned. A declaration with no
     * fallback still refuses, and a fallback that itself resolves to nothing
     * refuses too: failing closed stays the last word.
     *
     * The rule itself now lives in `AssigneeResolver`, because two non-flow
     * paths needed the same one: `CreateTaskHandler` wrote
     * `$config['assignee'] ?? ''` straight onto a task, and the status
     * checklist named nobody at all. This node keeps the REFUSAL, which is
     * genuinely its own: an unassigned flow task can be resumed by anybody,
     * which is not true of a task a transition creates.
     *
     * And the resolver's third step reaches here for free: an ask on a case
     * that HAS a handler no longer refuses when the declaration named nobody,
     * because the case handler is who the ask belongs to. What is left to
     * refuse is the case that names no handler at all, which is the run that
     * genuinely has nobody to ask.
     *
     * @param array $config The step configuration.
     * @param array $items  The input items; the first carries the case.
     *
     * @return string The rendered assignee.
     *
     * @throws RuntimeException When neither the assignee nor its declared
     *                          fallback resolves to a principal.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function renderedAssignee(array $config, array $items): string {
        $primary  = trim((string) ($config['assignee'] ?? ''));
        $fallback = trim((string) ($config['assigneeFallback'] ?? ''));

        $resolved = $this->assignees->resolve(
            primary: $primary,
            fallback: $fallback,
            case: $this->firstCase(items: $items)
        );
        if ($resolved !== '') {
            return $resolved;
        }

        throw $this->unresolvedAssignee(primary: $primary, fallback: $fallback);

    }//end renderedAssignee()

    /**
     * The refusal for an assignee that resolves to no principal.
     *
     * @param string $primary  The configured assignee.
     * @param string $fallback The configured fallback.
     *
     * @return RuntimeException The refusal.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function unresolvedAssignee(string $primary, string $fallback): RuntimeException {
        return new RuntimeException(
            sprintf(
                'dossiq.askPerson could not resolve the assignee "%s" against the case, and %s',
                $primary,
                $this->assignees->refusalReason(fallback: $fallback)
            )
        );

    }//end unresolvedAssignee()

    /**
     * The case object the first item carries, empty when it carries none.
     *
     * @param array $items The flow items.
     *
     * @return array The case.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function firstCase(array $items): array {
        $first = ($items[0] ?? null);
        if (is_array($first) === true) {
            return (array) ($first['json'] ?? []);
        }

        return [];

    }//end firstCase()




    /**
     * The task record this step asks somebody to complete.
     *
     * @param string       $caseId   The case the task belongs to.
     * @param string       $assignee The RENDERED assignee, never the raw template.
     * @param AskPersonRun $run      The step configuration, run context and resume slot.
     *
     * @return array The task to persist.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
     */
    private function buildTask(string $caseId, string $assignee, AskPersonRun $run): array {
        $config  = $run->config;
        $context = $run->context;
        $resume  = $run->resume;
        $task    = [
            'title'       => trim((string) ($config['question'] ?? '')),
            'description' => trim((string) ($config['details'] ?? '')),
            'case'        => $caseId,
            'status'      => 'available',
            'assignee'    => $assignee,
            // The two fields that make this task an answer to a specific
            // question rather than a loose to-do. Both are required to resume:
            // the run alone cannot say which of its awaiting nodes this is for.
            'flowRun'     => (string) ($context[FlowRunContext::CONTEXT_RUN] ?? ''),
            'flowNode'    => $resume->nodeId(),
        ];

        return array_merge($task, $this->dueDateOf(config: $config));

    }//end buildTask()

    /**
     * The due date the step configures, as a task field; empty when none.
     *
     * @param array $config The step configuration.
     *
     * @return array The `dueDate` field, or nothing.
     *
     * @spec openspec/specs/case-flow-human-steps/spec.md
     */
    private function dueDateOf(array $config): array {
        $due = trim((string) ($config['dueInDays'] ?? ''));
        if ($due === '' || ctype_digit($due) === false) {
            return [];
        }

        return ['dueDate' => (new DateTime())->modify('+' . $due . ' days')->format('c')];

    }//end dueDateOf()


    /**
     * When to wake and re-check, absent an answer.
     *
     * @param array $config The step configuration.
     *
     * @return DateTime The next heartbeat.
     */
    private function heartbeatAt(array $config): DateTime {
        $minutes = (int) ($config['heartbeatMinutes'] ?? self::DEFAULT_HEARTBEAT_MINUTES);
        if ($minutes < self::MIN_HEARTBEAT_MINUTES) {
            $minutes = self::MIN_HEARTBEAT_MINUTES;
        }

        return (new DateTime())->modify('+' . $minutes . ' minutes');

    }//end heartbeatAt()

}//end class
