<?php

/**
 * Unit tests for UrgencyScorer.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeImmutable;
use OCA\Dossiq\Service\Queue\ScorableItem;
use OCA\Dossiq\Service\Queue\UrgencyProfile;
use OCA\Dossiq\Service\Queue\UrgencyScorer;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The urgency score of one item, asked of the scorer itself.
 *
 * @covers \OCA\Dossiq\Service\Queue\UrgencyScorer
 * @uses \OCA\Dossiq\Service\Queue\UrgencyProfile
 * @uses \OCA\Dossiq\Service\CaseDateNormaliser
 * @uses \OCA\Dossiq\Service\Term\DayCount
 * @uses \OCA\Dossiq\Service\Queue\UrgencyScoreRun
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class UrgencyScorerTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The warnings the scorer logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * A scorer, with or without an administered calendar.
	 *
	 * @param WorkingDayRoll|null $calendar The calendar, or null for none.
	 *
	 * @return UrgencyScorer
	 */
	private function scorer(?WorkingDayRoll $calendar = null): UrgencyScorer {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new UrgencyScorer(dates: $this->caseDates(), logger: $logger, calendar: $calendar);
	}//end scorer()

	/**
	 * Monday 13 July 2026.
	 *
	 * @return DateTimeImmutable
	 */
	private function monday(): DateTimeImmutable {
		return new DateTimeImmutable('2026-07-13 10:00');
	}//end monday()

	/**
	 * Each tier starts where the default thresholds put it: overdue, three days, seven days, ten days.
	 *
	 * @return void
	 */
	public function testTheTierFollowsTheWorkingDaysLeft(): void {
		$scorer = $this->scorer();
		$tier   = fn (string $deadline): array => array_slice(
			array: $scorer->scoreItem(item: $this->item(deadline: $deadline, priority: 'low'), now: $this->monday()),
			offset: 0,
			length: 2
		);

		$this->assertSame(expected: ['deadlineTier' => 'overdue', 'daysUntilDeadline' => -1], actual: $tier('2026-07-10'));
		$this->assertSame(expected: ['deadlineTier' => 'critical', 'daysUntilDeadline' => 0], actual: $tier('2026-07-13'));
		$this->assertSame(expected: ['deadlineTier' => 'critical', 'daysUntilDeadline' => 3], actual: $tier('2026-07-16'));
		$this->assertSame(expected: ['deadlineTier' => 'warning', 'daysUntilDeadline' => 4], actual: $tier('2026-07-17'));
		$this->assertSame(expected: ['deadlineTier' => 'warning', 'daysUntilDeadline' => 7], actual: $tier('2026-07-22'));
		$this->assertSame(expected: ['deadlineTier' => 'inSight', 'daysUntilDeadline' => 8], actual: $tier('2026-07-23'));
		$this->assertSame(expected: ['deadlineTier' => 'inSight', 'daysUntilDeadline' => 10], actual: $tier('2026-07-27'));
		$this->assertSame(expected: ['deadlineTier' => 'normal', 'daysUntilDeadline' => 11], actual: $tier('2026-07-28'));
		$this->assertSame(
			expected: ['deadlineTier' => 'normal', 'daysUntilDeadline' => null],
			actual: array_slice($scorer->scoreItem(item: $this->item(deadline: null, priority: 'low'), now: $this->monday()), 0, 2)
		);
	}//end testTheTierFollowsTheWorkingDaysLeft()

	/**
	 * The score is the tier base less the days left, plus priority steps and capped idle days,
	 * each weighed by the profile.
	 *
	 * @return void
	 */
	public function testTheScoreAddsItsThreeParts(): void {
		$scorer  = $this->scorer();
		$profile = new UrgencyProfile(criticalDays: 1, warningDays: 5, priorityWeight: 4, idleWeight: 0.25);

		$this->assertSame(
			expected: [
				'deadlineTier' => 'warning',
				'daysUntilDeadline' => 4,
				'idleDays' => 12,
				'score' => 511.0,
				'scoreBreakdown' => ['deadline' => 496.0, 'priority' => 12.0, 'idle' => 3.0],
			],
			actual: $scorer->scoreItem(
				item: $this->item(deadline: '2026-07-17', priority: 'Urgent', referenceDate: '2026-07-01', profile: $profile),
				now: $this->monday()
			)
		);
		$this->assertSame(
			expected: ['deadline' => 0.0, 'priority' => 10.0, 'idle' => 30.0],
			actual: $scorer->scoreItem(
				item: $this->item(deadline: null, priority: 'onbekend', referenceDate: '2020-01-01'),
				now: $this->monday()
			)['scoreBreakdown']
		);
		$this->assertSame(
			expected: 0,
			actual: $scorer->scoreItem(item: $this->item(deadline: null, priority: 'low', referenceDate: '2026-08-01'), now: $this->monday())['idleDays']
		);
		$this->assertSame(
			expected: 0.0,
			actual: $scorer->scoreItem(item: $this->item(deadline: null, priority: 'low', referenceDate: '2026-08-01'), now: $this->monday())['score']
		);
	}//end testTheScoreAddsItsThreeParts()

	/**
	 * Within one tier, an urgent case due a day later still outranks a low one.
	 *
	 * The work queue is ordered by score (QueueOrdering::order), so the larger
	 * score is the case listed first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md#urgency-does-not-follow-the-deadline-alone
	 */
	public function testUrgencyDoesNotFollowTheDeadlineAlone(): void {
		$scorer = $this->scorer();
		// Monday 13 July: five working days is Monday 20 July, six is Tuesday 21 July.
		$urgent = $scorer->scoreItem(item: $this->item(deadline: '2026-07-21', priority: 'urgent'), now: $this->monday());
		$low    = $scorer->scoreItem(item: $this->item(deadline: '2026-07-20', priority: 'low'), now: $this->monday());

		$this->assertSame(expected: ['warning', 6], actual: [$urgent['deadlineTier'], $urgent['daysUntilDeadline']]);
		$this->assertSame(expected: ['warning', 5], actual: [$low['deadlineTier'], $low['daysUntilDeadline']]);
		$this->assertGreaterThan($low['score'], actual: $urgent['score']);
	}//end testUrgencyDoesNotFollowTheDeadlineAlone()

	/**
	 * The administered calendar is asked for the days after today up to the target, and for the
	 * target up to today when the deadline has passed; its count is signed by the direction.
	 *
	 * @return void
	 */
	public function testTheCalendarCountsWhenItAnswers(): void {
		$asked    = [];
		$calendar = $this->createMock(WorkingDayRoll::class);
		$calendar->method('daysBetween')->willReturnCallback(
			static function (DateTimeImmutable $from, DateTimeImmutable $to, string $mode) use (&$asked): int {
				$asked[] = [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i'), $mode];
				return 2;
			}
		);
		$scorer = $this->scorer(calendar: $calendar);

		$this->assertSame(
			expected: 2,
			actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-17', priority: 'low'), now: $this->monday())['daysUntilDeadline']
		);
		$this->assertSame(
			expected: -2,
			actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-08', priority: 'low'), now: $this->monday())['daysUntilDeadline']
		);
		$this->assertSame(
			expected: 0,
			actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-13', priority: 'low'), now: $this->monday())['daysUntilDeadline']
		);
		$this->assertSame(
			expected: [
				['2026-07-14 00:00', '2026-07-18 00:00', WorkingDayRoll::MODE_WORKING_DAYS],
				['2026-07-08 00:00', '2026-07-13 00:00', WorkingDayRoll::MODE_WORKING_DAYS],
			],
			actual: $asked
		);
		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testTheCalendarCountsWhenItAnswers()

	/**
	 * No calendar, or one that does not answer: Monday to Friday, said once per scorer.
	 *
	 * @return void
	 */
	public function testTheWalkIsTheFallbackAndIsSaidOnce(): void {
		$silent = $this->createMock(WorkingDayRoll::class);
		$silent->method('daysBetween')->willReturn(null);

		foreach ([$this->scorer(), $this->scorer(calendar: $silent)] as $scorer) {
			$this->warnings = [];

			$this->assertSame(
				expected: 10,
				actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-27', priority: 'low'), now: $this->monday())['daysUntilDeadline']
			);
			$this->assertSame(
				expected: -6,
				actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-03', priority: 'low'), now: $this->monday())['daysUntilDeadline']
			);
			$this->assertSame(
				expected: 0,
				actual: $scorer->scoreItem(item: $this->item(deadline: '2026-07-12', priority: 'low'), now: $this->monday())['daysUntilDeadline']
			);
			$this->assertCount(1, $this->warnings);
			$this->assertStringContainsString(needle: 'counted Monday to Friday', haystack: $this->warnings[0]);
		}
	}//end testTheWalkIsTheFallbackAndIsSaidOnce()

	/**
	 * A deadline far beyond the walk's cap stops counting instead of looping.
	 *
	 * @return void
	 */
	public function testTheWalkIsBounded(): void {
		$days = $this->scorer()->scoreItem(item: $this->item(deadline: '2099-01-01', priority: 'low'), now: $this->monday())['daysUntilDeadline'];

		$this->assertGreaterThan(2600, $days);
		$this->assertLessThan(2620, $days);
	}//end testTheWalkIsBounded()
	/**
	 * Waiting on the resident adds its weight, and never so much that the tier stops deciding first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 */
	public function testWaitingOnTheResidentAddsItsWeightWithinTheTierBand(): void {
		$scorer = $this->scorer();
		$profile = (new UrgencyProfile(priorityWeight: 50, idleWeight: 1.5))->withQueueExtras(inSightDays: 10, residentWaitWeight: 50);
		$scored = $scorer->scoreItem(
			item: $this->item(deadline: '2026-07-28', priority: 'urgent', referenceDate: '2026-01-01', profile: $profile),
			now: $this->monday()
		);

		$waiting = $scorer->withResidentWait(scoring: $scored, waiting: true, profile: $profile);
		$this->assertSame(expected: 9.0, actual: $waiting['scoreBreakdown']['residentWait']);
		$this->assertSame(expected: round($scored['score'] + 9.0, 2), actual: $waiting['score']);

		$still = $scorer->withResidentWait(scoring: $scored, waiting: false, profile: $profile);
		$this->assertSame(expected: 0.0, actual: $still['scoreBreakdown']['residentWait']);
		$this->assertSame(expected: $scored['score'], actual: $still['score']);
	}//end testWaitingOnTheResidentAddsItsWeightWithinTheTierBand()
	/**
	 * One item to score.
	 *
	 * @param string|null         $deadline      The deadline, or null.
	 * @param string              $priority      The priority.
	 * @param string|null         $referenceDate The last activity, or null.
	 * @param UrgencyProfile|null $profile       The thresholds and weights, or null for the defaults.
	 *
	 * @return ScorableItem
	 */
	private function item(
		?string $deadline,
		string $priority,
		?string $referenceDate=null,
		?UrgencyProfile $profile=null
	): ScorableItem {
		return new ScorableItem(
			deadline: $deadline,
			priority: $priority,
			referenceDate: $referenceDate,
			profile: $profile
		);
	}//end item()
}//end class
