<?php

/**
 * The things this person put on their own day.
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

use OCA\Dossiq\Service\Queue\PersonalAgendaItemService;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\Queue\QueueSource;
use OCP\IL10N;
use Override;

/**
 * Planned agenda items with no case behind them.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class PlannedItemSource implements QueueSource {
	/**
	 * Constructor.
	 *
	 * @param PersonalAgendaItemService $agenda The person's own calendar.
	 * @param IL10N                     $l10n   Translations.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		private readonly PersonalAgendaItemService $agenda,
		private readonly IL10N $l10n,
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
		return 'planned-items';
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
		return $this->l10n->t('Planned by you');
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
		return $this->l10n->t('A planned item leaves when its moment has passed, or when you delete it.');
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
		return [];
	}//end mechanisms()

	/**
	 * The items this person planned for themselves.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, QueueItem> The items.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function itemsFor(string $userId): array {
		$items = [];
		foreach ($this->agenda->upcomingFor(userId: $userId) as $planned) {
			$items[] = $this->itemOf(planned: $planned);
		}

		return $items;
	}//end itemsFor()

	/**
	 * The queue item of one planned agenda entry, due on the day it starts.
	 *
	 * @param array<string, mixed> $planned The planned agenda entry.
	 *
	 * @return QueueItem The item.
	 */
	private function itemOf(array $planned): QueueItem {
		return new QueueItem(
			fields: [
				'source' => $this->name(),
				'subjectType' => 'plannedItem',
				'subjectId' => (string)$planned['uid'],
				'title' => (string)$planned['title'],
				'priority' => '',
				'dueAt' => $this->dayOf(startsAt: trim((string)$planned['startsAt'])),
				'coveredFor' => null,
				'route' => ['name' => 'PersonalQueue'],
			]
		);
	}//end itemOf()

	/**
	 * The day part of a start moment, null when it has none.
	 *
	 * @param string $startsAt The start moment.
	 *
	 * @return string|null The `YYYY-MM-DD` day.
	 */
	private function dayOf(string $startsAt): ?string {
		if ($startsAt === '') {
			return null;
		}

		return substr($startsAt, 0, 10);
	}//end dayOf()
}//end class
