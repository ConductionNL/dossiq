<?php

/**
 * The engine task gateway's key and deadline verbs.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\Dossiq\Service\SettingsService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * {@see EngineTaskGateway} with two more verbs: find a task by its key, and close one on its deadline.
 *
 * 🔑 A SUBCLASS, NOT A SECOND SEAM. The invariant of EngineTaskGateway is that
 * nothing else in dossiq talks to the engine's task API; this class IS that
 * gateway (every verb of it, plus these two) and resolves the engine the same
 * way. It is a separate file because the gateway sits at PHPMD's class
 * complexity ceiling, and a caller that needs these verbs asks for this type.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class EngineTaskKeyedGateway extends EngineTaskGateway {

    /**
     * OpenRegister's published read of the tasks on an object.
     *
     * @var string
     */
    private const OBJECT_TASK_READER = 'OCA\OpenRegister\Contract\ObjectTaskReaderInterface';

    /**
     * Constructor.
     *
     * @param SettingsService    $settings  The dossiq settings seam.
     * @param ContainerInterface $container The DI container.
     * @param LoggerInterface    $logger    The logger.
     */
    public function __construct(
        SettingsService $settings,
        private readonly ContainerInterface $container,
        LoggerInterface $logger,
    ) {
        parent::__construct(settings: $settings, container: $container, logger: $logger);
    }//end __construct()

    /**
     * The tasks on an object, as plain rows, or null when OpenRegister cannot be asked.
     *
     * Each row: `uuid`, `title`, `kind`, `state`, `isTerminal`, `outcome` and
     * `dueAt` (`Y-m-d`, '' when none). An OpenRegister whose records carry no
     * `kind` cannot tell one kind of work from another, so it answers null.
     *
     * @param string $objectUuid The object.
     *
     * @return array<int, array<string, mixed>>|null The rows, or null when not asked.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function tasksOnObject(string $objectUuid): ?array {
        if (trim($objectUuid) === '' || interface_exists(self::OBJECT_TASK_READER) === false) {
            return null;
        }

        try {
            return $this->rowsOn(objectUuid: trim($objectUuid));
        } catch (Throwable $e) {
            $this->engineRefused(
                sentence: 'Dossiq: the engine could not list the tasks on an object',
                context: ['exception' => $e->getMessage(), 'task' => 'on object ' . $objectUuid]
            );
        }

        return null;
    }//end tasksOnObject()

    /**
     * The task rows OpenRegister's reader answers for the object, or null when its records carry no kind.
     *
     * @param string $objectUuid The object, trimmed.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function rowsOn(string $objectUuid): ?array {
        $rows = [];
        foreach ($this->container->get(self::OBJECT_TASK_READER)->tasksOnObject($objectUuid) as $record) {
            if (property_exists($record, 'kind') === false) {
                return null;
            }

            $rows[] = self::rowOf(record: $record);
        }

        return $rows;
    }//end rowsOn()

    /**
     * One task record as a plain row.
     *
     * @param object $record The record.
     *
     * @return array<string, mixed>
     */
    private static function rowOf(object $record): array {
        return [
            'uuid'       => (string)$record->uuid,
            'title'      => (string)$record->title,
            'kind'       => $record->kind,
            'state'      => (string)$record->state,
            'isTerminal' => ($record->isTerminal === true),
            'outcome'    => $record->outcome,
            'dueAt'      => (string)$record->dueAt?->format('Y-m-d'),
            'assignee'   => $record->assignee,
            'createdAt'  => (string)$record->createdAt?->format('c'),
            'decidedAt'  => (string)$record->decidedAt?->format('c'),
            'metadata'   => (array)($record->metadata ?? []),
        ];
    }//end rowOf()

    /**
     * The uuid of the task carrying this external key, or '' when there is none.
     *
     * The first one the engine answers: a key written once per thing (a
     * once-key, `dossiq:<slug>/<uuid>`) names one task.
     *
     * @param string $key The engine task key.
     *
     * @return string The task uuid, or ''.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function keyedTaskId(string $key): string {
        $service = $this->resolveService();
        if (trim($key) === '' || $service === null || method_exists($service, 'findByKey') === false) {
            return '';
        }

        try {
            foreach ($service->findByKey(trim($key)) as $task) {
                return (string)$task->getUuid();
            }
        } catch (Throwable $e) {
            $this->engineRefused(
                sentence: 'Dossiq: the engine could not look a task up by its key',
                context: ['exception' => $e->getMessage(), 'task' => $key]
            );
        }

        return '';
    }//end keyedTaskId()

    /**
     * The task carrying this external key, as a plain row, or null when there is none.
     *
     * The row has the fields `tasksOnObject` answers, plus `objectUuid` (the
     * case the task hangs off), so one consultation can be read without
     * knowing its case first.
     *
     * @param string $key The engine task key.
     *
     * @return array<string, mixed>|null The row, or null when no task carries the key or the engine cannot be asked.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function keyedTaskRow(string $key): ?array {
        foreach ($this->tasksWithKey(key: $key) as $task) {
            return $this->entityRow(task: $task);
        }

        return null;
    }//end keyedTaskRow()

    /**
     * The task entities carrying a key, or none when the key is blank or the engine cannot be asked.
     *
     * @param string $key The engine task key.
     *
     * @return array<int, object> The tasks.
     */
    private function tasksWithKey(string $key): array {
        $service = $this->resolveService();
        if (trim($key) === '' || $service === null || method_exists($service, 'findByKey') === false) {
            return [];
        }

        try {
            return $service->findByKey(trim($key));
        } catch (Throwable $e) {
            $this->engineRefused(
                sentence: 'Dossiq: the engine could not read a task by its key',
                context: ['exception' => $e->getMessage(), 'task' => $key]
            );
        }

        return [];
    }//end tasksWithKey()

    /**
     * A task entity as the plain row `tasksOnObject` answers, plus its case.
     *
     * @param object $task The engine's task entity.
     *
     * @return array<string, mixed> The row.
     */
    private function entityRow(object $task): array {
        return [
            'uuid'       => (string)$task->getUuid(),
            'title'      => (string)$task->getTitle(),
            'kind'       => $task->getKind(),
            'state'      => (string)$task->getState(),
            'isTerminal' => ($task->isInTerminalState() === true),
            'outcome'    => $task->getOutcome(),
            'dueAt'      => (string)$task->getDueAt()?->format('Y-m-d'),
            'assignee'   => $task->getAssignee(),
            'metadata'   => (array)($task->getMetadata() ?? []),
            'objectUuid' => (string)($task->getObjectUuid() ?? ''),
        ] + self::entityDates(task: $task);
    }//end entityRow()

    /**
     * When a task entity was created and when it was completed, as ISO 8601 or ''.
     *
     * @param object $task The engine's task entity.
     *
     * @return array{createdAt: string, decidedAt: string}
     */
    private static function entityDates(object $task): array {
        return [
            'createdAt' => (string)$task->getCreated()?->format('c'),
            'decidedAt' => (string)$task->getCompletedAt()?->format('c'),
        ];
    }//end entityDates()

    /**
     * Close an open task because its deadline passed, through the engine's timer path.
     *
     * 🔑 A TIMER OUTCOME, NOT A CANCEL. The deadline that closes the record
     * is a timer firing, and the engine has the verb for that: it records
     * the timer as actor and needs no assignee or requester, which a cancel
     * would. `transition:expired` completes the task with outcome `expired`;
     * an already-closed task is left as it ended.
     *
     * @param string $taskId The task to close.
     * @param string $reason Why, recorded on the task's audit.
     *
     * @return boolean Whether the engine accepted it.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function closeAsExpired(string $taskId, string $reason): bool {
        return $this->closeBySystem(taskId: $taskId, outcome: 'expired', reason: $reason);
    }//end closeAsExpired()

    /**
     * Complete an open task as dossiq, the system actor, with an outcome.
     *
     * For an answer that arrived where no engine party could give it: an
     * external advisor answers through the case link (or to the handler), and
     * the engine lets only the matched portal party complete an external
     * task (advice-onto-task 4.5, option B). The engine's trusted
     * `transition:<outcome>` path completes it with that outcome, records
     * `dossiq` as the one who completed it and the reason on the audit, and
     * leaves an already-closed task as it ended.
     *
     * @param string $taskId  The task to close.
     * @param string $outcome The outcome the engine records (`received`, `expired`).
     * @param string $reason  Why, recorded on the task's audit.
     *
     * @return boolean Whether the engine accepted it.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function closeBySystem(string $taskId, string $outcome, string $reason): bool {
        $id = trim($taskId);
        $service = null;
        if ($id !== '') {
            $service = $this->resolveService();
        }

        if ($service === null || method_exists($service, 'applyTimerOutcome') === false) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine cannot close a task as dossiq',
                context: ['exception' => 'The task engine cannot close a task as dossiq on this instance.', 'task' => $id]
            );
        }

        try {
            $service->applyTimerOutcome(uuid: $id, outcome: 'transition:' . $outcome, source: 'dossiq', reason: $reason);

            return true;
        } catch (Throwable $e) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine refused to close a task as dossiq',
                context: ['exception' => $e->getMessage(), 'task' => $id]
            );
        }
    }//end closeBySystem()

    /**
     * Complete a task without a form, with an outcome and a free-text result.
     *
     * The engine's own completion verb, ruled on by the engine: only the
     * assignee (or an administrator) completes, and an external task only
     * through its portal party.
     *
     * @param string      $taskId     The task to complete.
     * @param string      $outcome    The outcome the engine records.
     * @param string|null $resultText The free-text result, or null.
     * @param string|null $actor      The identity completing it.
     *
     * @return boolean Whether the engine accepted it.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function completeWithResult(string $taskId, string $outcome, ?string $resultText, ?string $actor): bool {
        $id = trim($taskId);
        try {
            $service = $this->engineFor(taskId: $id, missing: 'The task engine cannot complete a task on this instance.');
            $service->completeWithAnswer(uuid: $id, answer: new TaskAnswer(outcome: $outcome, resultText: $resultText), actor: $actor);

            return true;
        } catch (Throwable $e) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine refused a task completion',
                context: ['exception' => $e->getMessage(), 'task' => $id]
            );
        }
    }//end completeWithResult()

    /**
     * Move a task's due date through the engine's own edit verb.
     *
     * @param TaskActorRef $task    The task to edit, and the identity editing it.
     * @param string       $dueDate The new due date (Y-m-d).
     *
     * @return boolean Whether the engine accepted it.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function editDueDate(TaskActorRef $task, string $dueDate): bool {
        return $this->editTask(task: $task, changes: ['dueAt' => $dueDate]);
    }//end editDueDate()

    /**
     * Set or remove metadata keys on a task through the engine's own edit verb.
     *
     * The engine merges the keys into the task's metadata and removes a key
     * whose value is null; the keys not named stay as they are.
     *
     * @param TaskActorRef         $task     The task to edit, and the identity editing it.
     * @param array<string, mixed> $metadata The keys to set, null to remove one.
     *
     * @return boolean Whether the engine accepted it; an empty set edits nothing and is accepted.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function editMetadata(TaskActorRef $task, array $metadata): bool {
        return $metadata === [] || $this->editTask(task: $task, changes: ['metadata' => $metadata]);
    }//end editMetadata()

    /**
     * Apply changes to a task through the engine's edit verb.
     *
     * @param TaskActorRef         $task    The task to edit, and the identity editing it.
     * @param array<string, mixed> $changes The new values by engine field.
     *
     * @return boolean Whether the engine accepted it.
     */
    private function editTask(TaskActorRef $task, array $changes): bool {
        $id = trim($task->uuid);
        try {
            $service = $this->engineFor(taskId: $id, missing: 'The task engine cannot edit a task on this instance.');
            $service->edit(ref: new TaskActorRef(uuid: $id, actor: $task->actor), changes: $changes);

            return true;
        } catch (Throwable $e) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine refused a task edit',
                context: ['exception' => $e->getMessage(), 'task' => $id]
            );
        }
    }//end editTask()

    /**
     * Set metadata keys on a completed or cancelled task through the engine's annotate verb.
     *
     * The engine accepts only keys it does not own, from the task's requester or an
     * administrator, and writes the annotation to the audit trail.
     *
     * @param TaskActorRef         $task     The task to annotate, and the identity annotating it.
     * @param array<string, mixed> $metadata The keys to set.
     *
     * @return boolean Whether the engine accepted it; an empty set annotates nothing and is accepted.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function annotateMetadata(TaskActorRef $task, array $metadata): bool {
        return $metadata === [] || $this->annotateTask(task: $task, metadata: $metadata);
    }//end annotateMetadata()

    /**
     * Apply metadata keys to a task through the engine's annotate verb.
     *
     * @param TaskActorRef         $task     The task to annotate, and the identity annotating it.
     * @param array<string, mixed> $metadata The keys to set.
     *
     * @return boolean Whether the engine accepted it.
     */
    private function annotateTask(TaskActorRef $task, array $metadata): bool {
        $id = trim($task->uuid);
        try {
            $service = $this->engineFor(taskId: $id, missing: 'The task engine cannot annotate a task on this instance.');
            $service->annotate(ref: new TaskActorRef(uuid: $id, actor: $task->actor), metadata: $metadata);

            return true;
        } catch (Throwable $e) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine refused a task annotation',
                context: ['exception' => $e->getMessage(), 'task' => $id]
            );
        }
    }//end annotateTask()

    /**
     * The task engine for a task, refused when the task is blank or the engine cannot be asked.
     *
     * @param string $taskId  The trimmed task uuid.
     * @param string $missing The refusal when there is no task or no engine.
     *
     * @return object The task service.
     *
     * @throws RuntimeException When the task is blank or the engine cannot be asked.
     */
    private function engineFor(string $taskId, string $missing): object {
        $service = null;
        if ($taskId !== '') {
            $service = $this->resolveService();
        }

        if ($service === null) {
            throw new RuntimeException($missing);
        }

        return $service;
    }//end engineFor()
}//end class
