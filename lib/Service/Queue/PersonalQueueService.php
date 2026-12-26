<?php

/**
 * One queue, built from the declared sources.
 *
 * The page asks this class one question and renders the answer. It holds no
 * queries of its own, and that is the property worth protecting: the day
 * somebody adds an eighth mechanism, this file does not change.
 *
 * A source that throws is named on the queue as unavailable. It is not caught
 * and turned into an empty list, because an empty list is a claim: it says
 * nothing is waiting on you. ADR-102.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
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

namespace OCA\Dossiq\Service\Queue;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\PersonalQueueServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Assembles a person's queue out of the declared sources.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class PersonalQueueService implements PersonalQueueServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param QueueSourceCatalogue $catalogue   The declared sources.
	 * @param QueueOrdering        $ordering    The one urgency rule.
	 * @param QueueViewPreferences $preferences What the reader changed about their own view.
	 * @param LoggerInterface      $logger      Logger.
	 * @param QueueItemLifecycle   $lifecycle   Whether an item still stands for this
	 *                                          person. Defaulted, like
	 *                                          `QueueItem::$waiting` and for the same
	 *                                          reason: every existing construction of
	 *                                          this service keeps working unchanged.
	 * @param ReportGroupFold|null $reportGroups Folds a group of reports into one item; null folds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		private readonly QueueSourceCatalogue $catalogue,
		private readonly QueueOrdering $ordering,
		private readonly QueueViewPreferences $preferences,
		private readonly LoggerInterface $logger,
		private readonly QueueItemLifecycle $lifecycle = new QueueItemLifecycle(),
		private readonly ?ReportGroupFold $reportGroups = null,
	) {
	}//end __construct()

	/**
	 * Everything waiting on one person, most pressing first.
	 *
	 * @param string                 $userId The person.
	 * @param DateTimeImmutable|null $now    The moment to score against; the current one when null.
	 *
	 * @return array<string, mixed> The queue: items, groups, unavailable sources and the reader's view settings.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function forPerson(string $userId, ?DateTimeImmutable $now = null): array {
		$now = ($now ?? new DateTimeImmutable());
		$run = new PersonalQueueRun(userId: $userId, today: $now->format('Y-m-d'));

		$resolved = $this->catalogue->resolve();
		$run->unavailable = $resolved['unavailable'];
		foreach ($resolved['sources'] as $source) {
			$this->readSource(run: $run, source: $source);
		}

		$ordered = $this->ordering->order(items: $run->items, now: $now);
		// A group of reports reads as one item with its count (after ordering,
		// so the item kept is the group's most pressing report).
		if ($this->reportGroups !== null) {
			$ordered = $this->reportGroups->fold(ordered: $ordered, groups: $this->reportGroups->groupsOf(items: $run->items));
		}

		return $this->viewOf(run: $run, ordered: $ordered);
	}//end forPerson()

	/**
	 * Read one source: its closing sentence, then its open items, or note it as unavailable.
	 *
	 * @param PersonalQueueRun $run    The queue being read.
	 * @param QueueSource      $source The source.
	 *
	 * @return void
	 */
	private function readSource(PersonalQueueRun $run, QueueSource $source): void {
		$run->closings[$source->name()] = [
			'label' => $source->label(),
			'closesWhen' => $source->closesWhen(),
		];

		try {
			$this->collectOpenItems(run: $run, source: $source);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the queue source ' . $source->name() . ' could not be read: ' . $e->getMessage()
			);
			$run->unavailable[] = self::unavailableEntry(source: $source, reason: $e->getMessage());
		}
	}//end readSource()

	/**
	 * How a source that could not be read is listed.
	 *
	 * @param QueueSource $source The source.
	 * @param string      $reason Why it could not be read.
	 *
	 * @return array{source: string, label: string, reason: string} The entry.
	 */
	private static function unavailableEntry(QueueSource $source, string $reason): array {
		return ['source' => $source->name(), 'label' => $source->label(), 'reason' => $reason];
	}//end unavailableEntry()

	/**
	 * Add the source's items that still stand for this person.
	 *
	 * @param PersonalQueueRun $run    The queue being read.
	 * @param QueueSource      $source The source.
	 *
	 * @return void
	 */
	private function collectOpenItems(PersonalQueueRun $run, QueueSource $source): void {
		foreach ($source->itemsFor(userId: $run->userId) as $item) {
			if ($this->hasClosed(item: $item, userId: $run->userId) === true) {
				continue;
			}

			$run->items[] = $item;
		}
	}//end collectOpenItems()

	/**
	 * The queue as the reader sees it: the ordered items, their groups and the reader's view settings.
	 *
	 * @param PersonalQueueRun                 $run     The read queue.
	 * @param array<int, array<string, mixed>> $ordered The ordered items.
	 *
	 * @return array<string, mixed> The queue.
	 */
	private function viewOf(PersonalQueueRun $run, array $ordered): array {
		$groupBy = $this->preferences->groupBy(userId: $run->userId);
		$hidden = $this->preferences->hiddenGroups(userId: $run->userId, today: $run->today);

		return [
			'items' => $ordered,
			'groups' => $this->group(items: $ordered, grouping: ['by' => $groupBy, 'closings' => $run->closings]),
			'groupBy' => $groupBy,
			'hiddenGroups' => $hidden,
			'unavailable' => $run->unavailable,
			'total' => count($ordered),
		];
	}//end viewOf()

	/**
	 * Whether an item has stopped standing for this person.
	 *
	 * `QueueItemLifecycle` has answered this since the queue shipped and
	 * nothing asked it, so a case somebody finished, or handed on, stayed on
	 * their queue until they pressed something. A work list that shows work
	 * already done is one people stop trusting, and then stop reading.
	 *
	 * 🔴 AN ITEM WITH NO SUBJECT IS LEFT ALONE, AND THE EARLY RETURN SAYS SO IN
	 * ONE PLACE. A source that passed nothing is saying it did not read one,
	 * which is a different statement from "the subject is gone". Eight of the
	 * ten declared sources pass nothing today, so the day anybody reads an
	 * absent subject as a closed one, every one of their items disappears and
	 * every source still reports itself available.
	 *
	 * Measured rather than assumed: today `stillStands()` happens to answer TRUE
	 * for an empty array anyway, because it only treats a NULL subject as
	 * withdrawn, so deleting this branch reddens nothing. It stays because that
	 * agreement is incidental, and `testASourceThatPassesNoSubjectKeepsItsItems`
	 * pins the behaviour either way: it reddens when this branch is inverted.
	 *
	 * @param QueueItem $item   The item.
	 * @param string    $userId The person whose queue this is.
	 *
	 * @return bool TRUE when the item should not be shown.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function hasClosed(QueueItem $item, string $userId): bool {
		if ($item->subject === []) {
			return false;
		}

		return ($this->lifecycle->stillStands(item: $item, subject: $item->subject, userId: $userId) === false);
	}//end hasClosed()

	/**
	 * Group the ordered items.
	 *
	 * The groups keep the queue's order: a group is named by the first item
	 * that lands in it, so the most pressing work is in the first group and
	 * the reader does not have to scan four headings to find it.
	 *
	 * @param array<int, array<string, mixed>>                                    $items    The ordered items.
	 * @param array{by: string, closings: array<string, array<string, string>>} $grouping One of QueueViewPreferences::GROUPINGS,
	 *                                                                                    and source name to its label and closing sentence.
	 *
	 * @return array<int, array<string, mixed>> The groups, in queue order.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function group(array $items, array $grouping): array {
		['by' => $groupBy, 'closings' => $closings] = $grouping;
		$groups = [];

		foreach ($items as $item) {
			$key = $this->groupKeyOf(item: $item, groupBy: $groupBy);
			$groups[$key] = ($groups[$key] ?? self::emptyGroup(key: $key, closings: $closings));
			$groups[$key]['items'][] = $item;
		}

		return array_values($groups);
	}//end group()

	/**
	 * A group with no items yet, labelled by its source's closing condition when known.
	 *
	 * @param string                               $key      The group key.
	 * @param array<string, array<string, string>> $closings Source name to its label and closing sentence.
	 *
	 * @return array<string, mixed> The group.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private static function emptyGroup(string $key, array $closings): array {
		return [
			'key' => $key,
			'label' => ($closings[$key]['label'] ?? $key),
			'closesWhen' => ($closings[$key]['closesWhen'] ?? ''),
			'items' => [],
		];
	}//end emptyGroup()

	/**
	 * Which group one item lands in.
	 *
	 * @param array<string, mixed> $item    The item.
	 * @param string               $groupBy One of QueueViewPreferences::GROUPINGS.
	 *
	 * @return string The group key.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	private function groupKeyOf(array $item, string $groupBy): string {
		if ($groupBy === 'priority') {
			$priority = trim((string)($item['priority'] ?? ''));
			if ($priority === '') {
				return 'normal';
			}

			return $priority;
		}

		if ($groupBy === 'due') {
			return (string)($item['deadlineTier'] ?? 'normal');
		}

		return (string)($item['source'] ?? '');
	}//end groupKeyOf()
}//end class
