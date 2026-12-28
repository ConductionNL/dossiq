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
            $rows = [];
            foreach ($this->container->get(self::OBJECT_TASK_READER)->tasksOnObject(trim($objectUuid)) as $record) {
                if (property_exists($record, 'kind') === false) {
                    return null;
                }

                $rows[] = [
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
            }

            return $rows;
        } catch (Throwable $e) {
            $this->engineRefused(
                sentence: 'Dossiq: the engine could not list the tasks on an object',
                context: ['exception' => $e->getMessage(), 'task' => 'on object ' . $objectUuid]
            );
        }

        return null;
    }//end tasksOnObject()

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
     * The task carrying this external key as a row, or null when there is none.
     *
     * The same row shape `tasksOnObject()` answers, so a reader of one reads
     * the other. Null when no task has the key or the engine cannot be asked.
     *
     * @param string $key The engine task key.
     *
     * @return array<string, mixed>|null The task row, or null.
     *
     * @spec openspec/changes/advice-onto-task/tasks.md
     */
    public function taskByKey(string $key): ?array {
        $service = $this->resolveService();
        if (trim($key) === '' || $service === null || method_exists($service, 'findByKey') === false) {
            return null;
        }

        try {
            foreach ($service->findByKey(trim($key)) as $task) {
                return [
                    'uuid'       => (string)$task->getUuid(),
                    'title'      => (string)$task->getTitle(),
                    'kind'       => $task->getKind(),
                    'state'      => (string)$task->getState(),
                    'isTerminal' => ($task->getIsTerminal() === true),
                    'outcome'    => $task->getOutcome(),
                    'dueAt'      => (string)$task->getDueAt()?->format('Y-m-d'),
                    'assignee'   => $task->getAssignee(),
                    'createdAt'  => $this->momentOf(task: $task, getter: 'getCreatedAt'),
                    'decidedAt'  => $this->momentOf(task: $task, getter: 'getDecidedAt'),
                    'metadata'   => (array)($task->getMetadata() ?? []),
                ];
            }
        } catch (Throwable $e) {
            $this->engineRefused(
                sentence: 'Dossiq: the engine could not look a task up by its key',
                context: ['exception' => $e->getMessage(), 'task' => $key]
            );
        }

        return null;
    }//end taskByKey()

    /**
     * A moment a task entity carries, as an ISO string, or '' when it has none.
     *
     * @param object $task   The engine task.
     * @param string $getter The entity's getter for the moment.
     *
     * @return string The moment, or ''.
     */
    private function momentOf(object $task, string $getter): string {
        if (method_exists($task, $getter) === false) {
            return '';
        }

        $moment = $task->$getter();
        if ($moment instanceof \DateTimeInterface) {
            return $moment->format('c');
        }

        return (string)$moment;
    }//end momentOf()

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
        $id      = trim($taskId);
        $service = null;
        if ($id !== '') {
            $service = $this->resolveService();
        }

        try {
            if ($service === null) {
                throw new RuntimeException('The task engine cannot complete a task on this instance.');
            }

            $service->completeWithAnswer(uuid: $id, answer: new TaskAnswer(outcome: $outcome, resultText: $resultText), actor: $actor);

            return true;
        } catch (Throwable $e) {
            return $this->engineRefused(
                sentence: 'Dossiq: the engine refused a task completion',
                context: ['exception' => $e->getMessage(), 'task' => $id]
            );
        }
    }//end completeWithResult()
}//end class
