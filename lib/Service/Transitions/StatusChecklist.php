<?php

/**
 * What a status asks for, as actions the dispatcher already knows how to run.
 *
 * A case type says which statuses a case walks through; `statusType.checklist`
 * says what has to be done in each of them. This class is the one reader of
 * that list: it turns the items into `createTask` actions, so the work arrives
 * with the phase instead of living in a handler's memory.
 *
 * WHY THE LIST IS ON THE STATUS AND NOT ON THE TRANSITION. A status can be
 * reached over more than one transition, and by an admin's free-form move that
 * has no transition at all. Hanging the work off the road into the phase means
 * the same phase brings different work depending on how you got there.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Service\Support\StoredArray;
use OCA\Dossiq\Kernel\Contracts\EngineTaskInboxInterface;
use OCA\Dossiq\Service\Task\TaskDeclaration;
use OCA\Dossiq\Service\Task\TaskDeclarationReader;
use Psr\Log\LoggerInterface;

/**
 * Reads a status's checklist and expands it into createTask actions.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class StatusChecklist {

	/**
	 * Who a checklist task goes to.
	 *
	 * The status checklist has no per-item assignee to author, and a checklist
	 * task belongs to the case, so it goes to the case's handler. Written as
	 * the same template the shipped flow declarations use, so one resolver
	 * answers for both and there is one spelling to learn.
	 */
	private const CHECKLIST_ASSIGNEE = '{{ case.assignee }}';

	/**
	 * How many of a case's engine tasks one checklist read pulls back.
	 *
	 * The engine has no `workflowStepId` filter, so the narrowing to one
	 * status happens HERE and the read has to be wide enough that the
	 * narrowing sees everything. 500 is the engine's own page ceiling
	 * (`TaskInboxService::inbox` clamps to it), and it is asked for rather
	 * than left at the 200 default because a truncated page reads as
	 * "no task for this item", which duplicates the work and holds the case.
	 */
	private const CASE_TASK_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param StatusTypeLookup          $statusTypeLookup Resolves the status row.
	 * @param EngineTaskInboxInterface           $engineTasks      Reads the case's tasks off the engine.
	 * @param LoggerInterface           $logger           Logger.
	 * @param TaskDeclarationReader|null $declarations    The case type's per-task
	 *                                                    declaration, when one is wired.
	 */
	public function __construct(
		private readonly StatusTypeLookup $statusTypeLookup,
		private readonly EngineTaskInboxInterface $engineTasks,
		private readonly LoggerInterface $logger,
		private readonly ?TaskDeclarationReader $declarations = null,
	) {
	}//end __construct()

	/**
	 * The checklist items a status declares.
	 *
	 * Items are normalised to `{title, required}` and an item without a title
	 * is dropped: it names no task, so it can neither be created nor completed,
	 * and a required one would hold the case forever on nothing.
	 *
	 * @param string $statusTypeId The statusType UUID.
	 *
	 * @return array<int, array{title: string, required: bool}> The items.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function itemsFor(string $statusTypeId): array {
		// The property is declared as an array, but a store that round-trips it
		// through a text column hands back the JSON. Reading only the array
		// shape is how a checklist silently becomes an empty list.
		$raw = (new StoredArray())->from(value: ($this->statusTypeLookup->rowFor(statusTypeId: $statusTypeId)['checklist'] ?? []));

		$items = [];
		foreach ($raw as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$title = trim((string)($item['title'] ?? ''));
			if ($title === '') {
				continue;
			}

			$items[] = ['title' => $title, 'required' => (bool)($item['required'] ?? false)];
		}

		return $items;
	}//end itemsFor()

	/**
	 * The createTask actions a case entering this status has yet to receive.
	 *
	 * Every action carries `workflowStepId`, so a task says which status made
	 * it — which is both what the Tasks pane groups on and what the second
	 * entry into the same status reads to know it has been here before.
	 *
	 * @param string               $statusTypeId The statusType UUID being entered.
	 * @param array<string, mixed> $case         The case entering it.
	 * @param string               $actor        The acting identity the engine read is made as.
	 *
	 * Every action also names its assignee, in the same spelling the shipped
	 * flow declarations use. It is written out rather than left implicit
	 * because a checklist action that named nobody produced a task with an
	 * empty `assignee`, and the task schema addresses its `taskAssigned`
	 * notification to that field: the work appeared and nobody was told. What
	 * the spelling resolves to is `AssigneeResolver`'s answer, not this
	 * class's, so the checklist and the flow ask one question.
	 *
	 * @return array<int, array{type: string, title: string, workflowStepId: string, assignee: string, declaration: array<string, mixed>}> The actions.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function actionsFor(string $statusTypeId, array $case, string $actor): array {
		$items = $this->itemsFor(statusTypeId: $statusTypeId);
		if ($items === []) {
			return [];
		}

		$existing = $this->existingTitles(statusTypeId: $statusTypeId, case: $case, actor: $actor);
		$caseId = (string)($case['id'] ?? ($case['uuid'] ?? ''));

		return $this->newActions(items: $items, entering: ['caseId' => $caseId, 'statusTypeId' => $statusTypeId, 'existing' => $existing]);
	}//end actionsFor()

	/**
	 * One action per checklist item that has no task standing for it on this status yet.
	 *
	 * @param array<int, array<string, mixed>> $items    The status's checklist items.
	 * @param array<string, mixed>             $entering The case, the status being entered and the titles of the
	 *                                                   tasks already standing for it (`existing`).
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 */
	private function newActions(array $items, array $entering): array {
		['caseId' => $caseId, 'statusTypeId' => $statusTypeId, 'existing' => $existing] = $entering;
		$actions = [];
		foreach ($items as $item) {
			// D3: open or completed, a task already standing for this item on
			// this status means the case has been here before. Sending a case
			// back to intake and forward again must not double its work.
			if (in_array($item['title'], $existing, true) === true) {
				continue;
			}

			$action = $this->actionFor(task: ['caseId' => $caseId, 'statusTypeId' => $statusTypeId, 'title' => $item['title']]);
			if ($action !== null) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end newActions()

	/**
	 * The createTask action for one checklist item, or null when this case type switched the task off.
	 *
	 * @param array{caseId: string, statusTypeId: string, title: string} $task The case entering the status, the
	 *                                                                        statusType UUID being entered and the
	 *                                                                        checklist item's title.
	 *
	 * @return array{type: string, title: string, workflowStepId: string, assignee: string, declaration: array<string, mixed>}|null The action.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function actionFor(array $task): ?array {
		$declaration = $this->declarationFor(task: $task);

		// A task this case type switched off is not created at all. Two
		// case types can share a process and differ on one step, which is
		// exactly what the per-task block exists for.
		if ($declaration['enabled'] === false) {
			return null;
		}

		return [
			'type' => 'createTask',
			'title' => $task['title'],
			'workflowStepId' => $task['statusTypeId'],
			'assignee' => self::CHECKLIST_ASSIGNEE,
			// The declaration travels WITH the action rather than being
			// read again by the handler. The handler would have to know
			// the case type, the status and the title to find it, which is
			// three lookups to answer a question this method has already
			// answered.
			'declaration' => $declaration,
		];
	}//end actionFor()

	/**
	 * The per-task declaration this case type holds for one checklist item.
	 *
	 * Answers the unconfigured default when no reader is wired, which is what
	 * every caller written before this block existed gets: the task runs, with
	 * no form, no candidates, no lead time of its own and no effects.
	 *
	 * @param array{caseId: string, statusTypeId: string, title: string} $task The case uuid, the statusType being
	 *                                                                        entered and the checklist item's title.
	 *
	 * @return array<string, mixed> The declaration.
	 *
	 * @spec openspec/specs/process-step-configuration/spec.md
	 */
	private function declarationFor(array $task): array {
		if ($this->declarations === null || $task['caseId'] === '') {
			return TaskDeclaration::NONE;
		}

		return $this->declarations->forTask(
			caseId: $task['caseId'],
			statusTypeId: $task['statusTypeId'],
			title: $task['title']
		);
	}//end declarationFor()

	/**
	 * The titles of the tasks this status already put on this case.
	 *
	 * @param string               $statusTypeId The statusType UUID.
	 * @param array<string, mixed> $case         The case.
	 * @param string               $actor        The acting identity the engine read is made as.
	 *
	 * @return array<int, string> The titles, whatever status the tasks are at.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function existingTitles(string $statusTypeId, array $case, string $actor): array {
		return array_values(
			array_map(
				static fn (array $task): string => trim((string)($task['title'] ?? '')),
				$this->tasksFor(statusTypeId: $statusTypeId, case: $case, actor: $actor)
			)
		);
	}//end existingTitles()

	/**
	 * The tasks this status put on this case.
	 *
	 * 🔴 THIS READS THE ENGINE, NOT THE REGISTER, AND THAT IS THE WHOLE POINT
	 * OF THIS METHOD'S HISTORY. `CreateTaskHandler` stopped writing the
	 * `caseTask` register object when the engine became the record (#2363).
	 * This reader was not moved with it, so it went on searching a register
	 * schema nothing writes any more, and answered an empty list for every
	 * case. Two things broke, and both looked like the app misbehaving rather
	 * than like a missing read:
	 *
	 *   - `StatusChecklistGuard` reads its completed titles through here, so a
	 *     REQUIRED checklist item could never be satisfied. A handler ticked
	 *     the task off, the button stayed refused, and the case was stuck in
	 *     its phase with no way out but an admin.
	 *   - `existingTitles()` de-duplicates through here, so re-entering a
	 *     status created the whole checklist a second time. A case sent back
	 *     to intake and forward again came out with every item twice.
	 *
	 * THE FILTER ON `workflowStepId` HAPPENS HERE, NOT IN THE ENGINE.
	 * `TaskInboxCriteria` has no `workflowStepId` argument, so the read asks
	 * for the case's tasks and this method narrows them. That is why
	 * {@see CASE_TASK_LIMIT} is asked for explicitly: filtering a page the
	 * engine already truncated is how a task that exists reads as absent.
	 *
	 * @param string               $statusTypeId The statusType UUID.
	 * @param array<string, mixed> $case         The case.
	 * @param string               $actor        The acting identity the engine read is made as.
	 *
	 * @return array<int, array<string, mixed>> The tasks, whatever state they are at.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function tasksFor(string $statusTypeId, array $case, string $actor): array {
		$read = self::readOf(statusTypeId: $statusTypeId, case: $case);
		if ($read === null) {
			return [];
		}

		return $this->tasksAs(read: $read, asked: ['statusTypeId' => $statusTypeId, 'actor' => $actor]);
	}//end tasksFor()

	/**
	 * The case's tasks on the status, read as the acting identity; a read that cannot be made reads as none.
	 *
	 * @param array<string, mixed>                   $read  The case to read, and what the log names.
	 * @param array{statusTypeId: string, actor: string} $asked The statusType UUID and the acting identity.
	 *
	 * @return array<int, array<string, mixed>> The tasks.
	 */
	private function tasksAs(array $read, array $asked): array {
		['statusTypeId' => $statusTypeId, 'actor' => $actor] = $asked;

		// 🔑 AN EMPTY IDENTITY IS NOT A WIDE READ, IT IS AN EMPTY ONE.
		// `TaskInboxService::inbox()` answers an empty page for a blank uid and
		// reports no failure doing it, so a path with no identity behind it
		// (occ, a background job) would get the same silent nothing this method
		// was fixed for. It is logged rather than passed on, because the caller
		// cannot tell the two apart and the consequence is a duplicated
		// checklist or a case that will not move.
		if (trim($actor) === '') {
			return $this->unread(message: 'StatusChecklist: no acting identity, so the status tasks cannot be read', context: $read);
		}

		$tasks = $this->engineTasks->forCase(caseId: $read['case'], actor: $actor, limit: self::CASE_TASK_LIMIT);
		// A read that cannot answer reads as "no tasks yet", which on a
		// re-entry means a second copy of the list and, for the guard, an
		// item that counts as not done. Both are the safe direction of the
		// design's own trade-off: a duplicate task is cheaper than a missed
		// one, and a guard that fails closed cannot open a hole. The failure
		// is asked for BY NAME rather than inferred from an empty list,
		// because a case with no tasks answers the same empty list and the
		// duplicate is otherwise unattributable.
		$failure = $this->engineTasks->lastError();
		if ($failure !== '') {
			return $this->unread(message: 'StatusChecklist: reading the status tasks failed', context: ['exception' => $failure] + $read);
		}

		return self::onStatus(tasks: $tasks, statusTypeId: $statusTypeId);
	}//end tasksAs()

	/**
	 * The case and status a task read is about, null when either is missing.
	 *
	 * @param string               $statusTypeId The statusType UUID.
	 * @param array<string, mixed> $case         The case.
	 *
	 * @return array{case: string, statusType: string}|null The read, as it is logged.
	 */
	private static function readOf(string $statusTypeId, array $case): ?array {
		$caseId = (string)($case['id'] ?? ($case['uuid'] ?? ''));
		if ($caseId === '' || $statusTypeId === '') {
			return null;
		}

		return ['case' => $caseId, 'statusType' => $statusTypeId];
	}//end readOf()

	/**
	 * Log why the status tasks were not read, and answer none.
	 *
	 * @param string               $message The log line.
	 * @param array<string, mixed> $context The read and, when there is one, the failure.
	 *
	 * @return array<int, array<string, mixed>> No tasks.
	 */
	private function unread(string $message, array $context): array {
		$this->logger->error($message, $context);
		return [];
	}//end unread()

	/**
	 * The tasks the given status asked for.
	 *
	 * @param array<int, array<string, mixed>> $tasks        The case's tasks.
	 * @param string                           $statusTypeId The statusType UUID.
	 *
	 * @return array<int, array<string, mixed>> The tasks whose step is that status.
	 */
	private static function onStatus(array $tasks, string $statusTypeId): array {
		return array_values(
			array_filter(
				$tasks,
				static fn (array $task): bool => trim((string)($task['workflowStepId'] ?? '')) === $statusTypeId
			)
		);
	}//end onStatus()
}//end class
