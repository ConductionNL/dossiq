<?php

/**
 * Unit tests for ReportGroupFold.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/ai-features-on-the-case/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeImmutable;
use OCA\Dossiq\Service\Queue\PersonalQueueService;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\Queue\QueueItemLifecycle;
use OCA\Dossiq\Service\Queue\QueueOrdering;
use OCA\Dossiq\Service\Queue\QueueSource;
use OCA\Dossiq\Service\Queue\QueueSourceCatalogue;
use OCA\Dossiq\Service\Queue\QueueViewPreferences;
use OCA\Dossiq\Service\Queue\ReportGroupFold;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Two hundred reports read as one item with a count.
 *
 * @spec openspec/specs/ai-features-on-the-case/spec.md
 */
class ReportGroupFoldTest extends TestCase {

	/**
	 * The fold under test, with a plural that names the count.
	 *
	 * @return ReportGroupFold
	 */
	private function fold(): ReportGroupFold {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return str_replace(search: '%n', replace: (string)$count, subject: $text);
			}
		);

		return new ReportGroupFold(l10n: $l10n);
	}//end fold()

	/**
	 * A case item, in a report group or not.
	 *
	 * @param string $id    The case id.
	 * @param string $group The report group, or ''.
	 *
	 * @return QueueItem
	 */
	private static function report(string $id, string $group): QueueItem {
		$subject = ['id' => $id];
		if ($group !== '') {
			$subject['reportGroupId'] = $group;
		}

		return new QueueItem(fields: ['source' => 'assignedCases', 'subjectType' => 'case', 'subjectId' => $id, 'title' => 'Melding '.$id, 'subject' => $subject]);
	}//end report()

	/**
	 * Two hundred reports of one group, around two other items, read as one item with the count.
	 *
	 * @return void
	 */
	public function testTwoHundredReportsReadAsOneItemWithACount(): void {
		$items = [self::report(id: 'other-1', group: '')];
		for ($i = 1; $i <= 200; $i++) {
			$items[] = self::report(id: 'lamp-'.$i, group: 'group-lamp');
		}

		$items[] = self::report(id: 'other-2', group: 'group-alone');
		$ordered = array_map(static fn (QueueItem $item): array => $item->jsonSerialize(), $items);
		$fold = $this->fold();

		$kept = $fold->fold(ordered: $ordered, groups: $fold->groupsOf(items: $items));

		$this->assertSame(
			expected: ['assignedCases:case:other-1', 'assignedCases:case:lamp-1', 'assignedCases:case:other-2'],
			actual: array_column($kept, 'id'),
			message: 'the group keeps its first (most pressing) report, in its place; a group of one is a plain item'
		);
		$this->assertSame(expected: 200, actual: $kept[1]['groupCount']);
		$this->assertSame(expected: '200 reports in this group', actual: $kept[1]['groupNote']);
		$this->assertArrayNotHasKey(key: 'groupCount', array: $kept[0]);
		$this->assertArrayNotHasKey(key: 'groupCount', array: $kept[2]);
	}//end testTwoHundredReportsReadAsOneItemWithACount()

	/**
	 * Only a case is grouped: another item naming a group field passes unchanged.
	 *
	 * @return void
	 */
	public function testOnlyACaseIsGrouped(): void {
		$mention = new QueueItem(fields: ['source' => 'mentions', 'subjectType' => 'note', 'subjectId' => 'n-1', 'title' => 'Mention', 'subject' => ['reportGroupId' => 'g']]);

		$this->assertSame(expected: [], actual: $this->fold()->groupsOf(items: [$mention, self::report(id: 'c-1', group: '')]));
	}//end testOnlyACaseIsGrouped()

	/**
	 * The personal queue folds after ordering and counts what it shows.
	 *
	 * @return void
	 */
	public function testThePersonalQueueShowsTheGroupOnce(): void {
		$items = [self::report(id: 'a', group: 'g'), self::report(id: 'b', group: 'g'), self::report(id: 'c', group: '')];
		$source = $this->createMock(originalClassName: QueueSource::class);
		$source->method('name')->willReturn('assignedCases');
		$source->method('label')->willReturn('Assigned to me');
		$source->method('closesWhen')->willReturn('');
		$source->method('itemsFor')->willReturn($items);
		$catalogue = $this->createMock(originalClassName: QueueSourceCatalogue::class);
		$catalogue->method('resolve')->willReturn(['sources' => [$source], 'unavailable' => []]);
		$ordering = $this->createMock(originalClassName: QueueOrdering::class);
		$ordering->method('order')->willReturn(array_map(static fn (QueueItem $item): array => $item->jsonSerialize(), array_reverse($items)));
		$preferences = $this->createMock(originalClassName: QueueViewPreferences::class);
		$preferences->method('groupBy')->willReturn('source');
		$preferences->method('hiddenGroups')->willReturn([]);
		$lifecycle = $this->createMock(originalClassName: QueueItemLifecycle::class);
		$lifecycle->method('stillStands')->willReturn(true);

		$view = (new PersonalQueueService(
			catalogue: $catalogue,
			ordering: $ordering,
			preferences: $preferences,
			logger: new NullLogger(),
			lifecycle: $lifecycle,
			reportGroups: $this->fold()
		))->forPerson(userId: 'pieter', now: new DateTimeImmutable('2026-12-04 09:00:00'));

		$this->assertSame(expected: ['assignedCases:case:c', 'assignedCases:case:b'], actual: array_column($view['items'], 'id'));
		$this->assertSame(expected: 2, actual: $view['items'][1]['groupCount']);
		$this->assertSame(expected: 2, actual: $view['total']);
	}//end testThePersonalQueueShowsTheGroupOnce()

	/**
	 * A report group stored as anything but text puts the case in no group.
	 *
	 * @return void
	 */
	public function testAGroupThatIsNoTextIsNoGroup(): void {
		$items = [
			new QueueItem(fields: ['source' => 'assignedCases', 'subjectType' => 'case', 'subjectId' => 'c1', 'title' => 'Melding c1', 'subject' => ['id' => 'c1', 'reportGroupId' => ['group-lamp']]]),
			new QueueItem(fields: ['source' => 'assignedCases', 'subjectType' => 'case', 'subjectId' => 'c2', 'title' => 'Melding c2', 'subject' => ['id' => 'c2', 'reportGroupId' => ' group-lamp ']]),
		];

		$this->assertSame(expected: ['assignedCases:case:c2' => 'group-lamp'], actual: $this->fold()->groupsOf(items: $items));
	}//end testAGroupThatIsNoTextIsNoGroup()
}//end class
