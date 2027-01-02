<?php

/**
 * The consultations somebody asked this person for.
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
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Kernel\Contracts\EngineTaskInboxInterface;
use OCP\IL10N;
use RuntimeException;
use Override;

/**
 * Open consultations assigned to the reader.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class ConsultationSource extends RegisterBackedSource {

	use WaitingRequestItems;

	/**
	 * The statuses a consultation is still waiting in.
	 *
	 * Written as the set that is OPEN rather than the set that is closed: a
	 * status somebody adds later is then waiting work by default, which is the
	 * safe direction for a queue to be wrong in.
	 *
	 * @var array<int, string>
	 */
	private const CLOSED_STATUSES = ['beantwoord', 'ingetrokken', 'vervallen', 'afgerond'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settings    The register configuration.
	 * @param IL10N                $l10n        Translations.
	 * @param AdviceTaskStore|null $adviceTasks Says whether advice is read from tasks; null reads the rows.
	 * @param EngineTaskInboxInterface|null $inbox       The engine's inbox, read while advice is read from tasks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function __construct(
		SettingsService $settings,
		private readonly IL10N $l10n,
		private readonly ?AdviceTaskStore $adviceTasks = null,
		private readonly ?EngineTaskInboxInterface $inbox = null,
	) {
		parent::__construct(settings: $settings);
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
		return 'consultations';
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
		return $this->l10n->t('Advice asked of you');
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
		return $this->l10n->t('A consultation leaves when you answer it, or when it is withdrawn.');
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
		return ['notification:onCreate', 'flow:DossiqEnsureCommitteeNode'];
	}//end mechanisms()

	/**
	 * The consultations still waiting on this person.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * While `advice_store` is `task` the reader's open advice tasks are the
	 * answer (advice-onto-task 4.3), not the consultation rows written beside
	 * them: the rows would list each request a second time next to its task.
	 *
	 * @throws RuntimeException When the engine could not be read.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 * @spec openspec/changes/archive/2026-11-25-advice-and-consultation-on-the-case/specs/advice-management/spec.md#requirement-a-handler-asks-for-advice-from-the-case-req-adv-case-01
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		if ($this->inbox !== null && $this->adviceTasks?->writesTasks() === true) {
			return $this->adviceTaskItems(userId: $userId, inbox: $this->inbox);
		}

		return $this->waitingItems(
			schema: 'consultation',
			filters: ['assignee' => $userId],
			itemOf: fn (array $row, string $id): QueueItem => $this->itemOf(row: $row, id: $id)
		);
	}//end itemsFor()

	/**
	 * The reader's open advice tasks, each opening the task.
	 *
	 * An inbox that could not be read fails the source, as the tasks group
	 * does: an empty group would claim nobody asked this person for advice.
	 *
	 * @param string          $userId The person.
	 * @param EngineTaskInboxInterface $inbox  The engine's inbox.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @throws RuntimeException When the engine could not be read.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function adviceTaskItems(string $userId, EngineTaskInboxInterface $inbox): array {
		$rows = $inbox->openForAssignee(actor: $userId);

		$failure = trim($inbox->lastError());
		if ($failure !== '') {
			throw new RuntimeException($failure);
		}

		$items = [];
		foreach ($rows as $row) {
			if ($this->isAdviceTask(row: $row) === true) {
				$items[] = $this->adviceItemOf(row: $row, id: trim((string)($row['id'] ?? '')));
			}
		}

		return $items;
	}//end adviceTaskItems()

	/**
	 * Whether an inbox row is an advice task with an id.
	 *
	 * @param array<string, mixed> $row The engine's task row.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function isAdviceTask(array $row): bool {
		return trim((string)($row['id'] ?? '')) !== '' && ($row['kind'] ?? '') === AdviceTaskStore::KIND;
	}//end isAdviceTask()

	/**
	 * The queue item of an advice task: its title (else its id), priority and due date.
	 *
	 * @param array<string, mixed> $row The engine's task row.
	 * @param string               $id  The task's id.
	 *
	 * @return QueueItem The item.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function adviceItemOf(array $row, string $id): QueueItem {
		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'task',
				'subjectId' => $id,
				'title' => (string)$this->textOr(value: (string)($row['title'] ?? ''), fallback: $id),
				'priority' => (string)($row['priority'] ?? ''),
				'dueAt' => $this->textOr(value: (string)($row['dueDate'] ?? ''), fallback: null),
				'route' => ['name' => 'TaskDetail', 'params' => ['id' => $id]],
			]
		);
	}//end adviceItemOf()

	/**
	 * The trimmed text, or the fallback when it is empty.
	 *
	 * @param string      $value    The text.
	 * @param string|null $fallback What an empty text becomes.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	private function textOr(string $value, ?string $fallback): ?string {
		$text = trim($value);
		if ($text === '') {
			return $fallback;
		}

		return $text;
	}//end textOr()

	/**
	 * The queue item for one waiting consultation.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $id  The row's id.
	 *
	 * @return QueueItem
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function itemOf(array $row, string $id): QueueItem {
		$case = trim((string)($row['parentCase'] ?? ''));
		// The case has no consultations tab, so the row opens the case itself.
		$route = $this->waitingRows()->routeOf(case: $case, caseRoute: ['name' => 'CaseDetail', 'params' => ['id' => $case]]);

		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'consultation',
				'subjectId' => $id,
				'title' => (string)($row['subject'] ?? $id),
				'priority' => (string)($row['priority'] ?? ''),
				'dueAt' => $this->dateOf(row: $row, key: 'latestResponseDate'),
				'coveredFor' => null,
				'route' => $route,
			]
		);
	}//end itemOf()
}//end class
