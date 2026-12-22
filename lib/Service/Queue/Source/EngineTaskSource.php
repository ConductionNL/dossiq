<?php

/**
 * The tasks the engine is holding for the reader.
 *
 * This is the one mechanism dossiq's My Work tile already showed, and it stays
 * exactly where it was: OpenRegister owns the task engine and dossiq reads its
 * inbox. What changes is that it is now one source among eight rather than the
 * whole page.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue\Source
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
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue\Source;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\Queue\QueueSource;
use OCA\Dossiq\Service\Task\EngineTaskInbox;
use OCP\IL10N;
use RuntimeException;
use Override;

/**
 * Open engine tasks assigned to the reader.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class EngineTaskSource implements QueueSource {
	/**
	 * Constructor.
	 *
	 * @param EngineTaskInbox      $inbox       The engine's inbox reader.
	 * @param IL10N                $l10n        Translations.
	 * @param AdviceTaskStore|null $adviceTasks Says whether advice is read from tasks; null reads it from the schemas.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function __construct(
		private readonly EngineTaskInbox $inbox,
		private readonly IL10N $l10n,
		private readonly ?AdviceTaskStore $adviceTasks = null,
	) {
	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function name(): string {
		return 'tasks';
	}//end name()

	/**
	 * What the reader sees above this group.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function label(): string {
		return $this->l10n->t('Your open tasks');
	}//end label()

	/**
	 * What takes one of these off the queue.
	 *
	 * @return string The closing condition.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function closesWhen(): string {
		return $this->l10n->t('A task leaves when it is completed or cancelled.');
	}//end closesWhen()

	/**
	 * The mechanisms this source covers.
	 *
	 * @return array<int, string> The mechanism ids.
	 *
	 * @spec openspec/specs/add-work-queue/spec.md
	 */
	#[Override]
	public function mechanisms(): array {
		return [
			'flow:DossiqAskPersonNode',
			'flow:DossiqTxCreateTaskNode',
		];
	}//end mechanisms()

	/**
	 * The open tasks waiting on this person.
	 *
	 * The inbox answers an empty list and records `lastError()` rather than
	 * throwing, which is right for a tile and wrong for a queue: a tile that
	 * shows nothing is one tile, and a queue that shows nothing is a claim
	 * about the reader's whole day. So the error is read back and raised.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * While `advice_store` is `task`, an advice task is left to the
	 * "Advice asked of you" group (`ConsultationSource`), so it is not listed
	 * twice.
	 *
	 * @throws RuntimeException When the engine could not be read.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		$rows = $this->inbox->openForAssignee(actor: $userId);

		$failure = trim($this->inbox->lastError());
		if ($failure !== '') {
			throw new RuntimeException($failure);
		}

		return $this->itemsOf(rows: $rows, adviceElsewhere: ($this->adviceTasks?->writesTasks() === true));
	}//end itemsFor()

	/**
	 * The items of the open task rows, leaving out advice tasks another group lists.
	 *
	 * @param array<int, array<string, mixed>> $rows            The open task rows.
	 * @param bool                           $adviceElsewhere Whether advice tasks are listed by another group.
	 *
	 * @return array<int, QueueItem> The items.
	 */
	private function itemsOf(array $rows, bool $adviceElsewhere): array {
		$items = [];
		foreach ($rows as $row) {
			$id = trim((string)($row['uuid'] ?? ($row['id'] ?? '')));
			if ($id === '' || ($adviceElsewhere === true && ($row['kind'] ?? '') === AdviceTaskStore::KIND)) {
				continue;
			}

			$items[] = $this->taskItem(row: $row, id: $id);
		}

		return $items;
	}//end itemsOf()

	/**
	 * The queue item for one open task.
	 *
	 * @param array<string, mixed> $row The task row.
	 * @param string               $id  The task id.
	 *
	 * @return QueueItem The item.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function taskItem(array $row, string $id): QueueItem {
		$due = $this->dueOf(row: $row);

		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'task',
				'subjectId' => $id,
				'title' => (string)($row['title'] ?? ($row['name'] ?? $id)),
				'priority' => (string)($row['priority'] ?? ''),
				'dueAt' => $due,
				'coveredFor' => null,
				'route' => ['name' => 'TaskDetail', 'params' => ['id' => $id]],
			]
		);
	}//end taskItem()

	/**
	 * The task's due moment, or null when it has none.
	 *
	 * @param array<string, mixed> $row The task row.
	 *
	 * @return string|null The due moment.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function dueOf(array $row): ?string {
		$raw = ($row['dueAt'] ?? ($row['dueDate'] ?? null));
		$due = null;
		if (is_string($raw) === true && trim($raw) !== '') {
			$due = trim($raw);
		}

		return $due;
	}//end dueOf()
}//end class
