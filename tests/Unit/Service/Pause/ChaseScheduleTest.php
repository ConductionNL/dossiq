<?php

/**
 * The reminder schedule is arithmetic, and the count is what guards it.
 *
 * The fixture pair the change design names: a 14-day pause, a 5-day interval
 * and a budget of 2 puts reminders on day 5 and day 10, which are 9 and 4 days
 * before the hersteltermijn ends. Both the engine rungs and the daily sweep
 * read that same schedule, so it is checked once here rather than twice there.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Pause
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Pause;

use DateTimeImmutable;
use OCA\Dossiq\Service\Pause\ChaseSchedule;
use OCA\Dossiq\Service\Pause\PauseReason;
use OCA\Dossiq\Service\WorkingDayCalculator;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * REQ-TERM-011: a pause reason carries its own reminder schedule.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Pause\ChaseSchedule::class)]
#[CoversClass(\OCA\Dossiq\Service\Pause\PauseReason::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkingDayCalculator::class)]
class ChaseScheduleTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The schedule under test.
	 *
	 * @var ChaseSchedule
	 */
	private ChaseSchedule $schedule;

	/**
	 * Build the schedule on the app's own working calendar.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schedule = new ChaseSchedule(
			calendar: new WorkingDayCalculator(),
			dates: $this->caseDates(),
		);
	}//end setUp()

	/**
	 * One reason, declared the way a case type declares it.
	 *
	 * @param array<string, mixed> $overrides What this case needs different.
	 *
	 * @return array<string, mixed> The normalised reason.
	 */
	private function reason(array $overrides = []): array {
		return (new PauseReason())->normalise(
			row: array_merge(
				[
					'key' => 'aanvulling-aanvrager',
					'name' => 'Aanvulling gevraagd',
					'category' => 'applicant',
					'legalBasis' => 'Awb 4:5',
					'chaseIntervalDays' => 5,
					'chaseBudget' => 2,
					'countsWorkingDays' => false,
					'chaseText' => 'Wij hebben uw aanvulling nog niet ontvangen.',
					'escalateTo' => 'handler',
				],
				$overrides
			)
		);
	}//end reason()

	/**
	 * The fixture pair: 14 days, interval 5, budget 2 puts the rungs at 9 and 4
	 * days before the pause ends.
	 *
	 * @return void
	 */
	public function testTheRungOffsetsForAFourteenDayPause(): void {
		$this->assertSame([9, 4], $this->schedule->rungOffsets(reason: $this->reason(), durationDays: 14));
	}//end testTheRungOffsetsForAFourteenDayPause()

	/**
	 * A reminder that would land on or after the day the pause ends is not a
	 * reminder: it is the expiry the helper already fires.
	 *
	 * @return void
	 */
	public function testARungThatWouldLandOnTheExpiryIsDropped(): void {
		$this->assertSame([5], $this->schedule->rungOffsets(reason: $this->reason(), durationDays: 10));
		$this->assertSame([], $this->schedule->rungOffsets(reason: $this->reason(), durationDays: 5));
	}//end testARungThatWouldLandOnTheExpiryIsDropped()

	/**
	 * A reason that declares no text, no interval or no budget chases nobody,
	 * and arms nothing.
	 *
	 * @return void
	 */
	public function testAReasonWithoutAScheduleChasesNobody(): void {
		$this->assertFalse(condition: (new PauseReason())->chases(reason: $this->reason(overrides: ['chaseText' => ''])));
		$this->assertFalse(condition: (new PauseReason())->chases(reason: $this->reason(overrides: ['chaseIntervalDays' => 0])));
		$this->assertFalse(condition: (new PauseReason())->chases(reason: $this->reason(overrides: ['chaseBudget' => 0])));
		$this->assertSame(
			[],
			$this->schedule->rungOffsets(reason: $this->reason(['chaseText' => '']), durationDays: 14)
		);
	}//end testAReasonWithoutAScheduleChasesNobody()

	/**
	 * The first reminder is counted from the pause start.
	 *
	 * @return void
	 */
	public function testTheFirstReminderIsCountedFromThePauseStart(): void {
		$instance = ['pauzeStartDatum' => '2026-09-01', 'chasesSent' => 0];

		$this->assertSame(
			'2026-09-06',
			$this->schedule->nextChaseOn(instance: $instance, reason: $this->reason())?->format('Y-m-d')
		);
		$this->assertFalse(
			$this->schedule->chaseDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-09-05')
			)
		);
		$this->assertTrue(
			$this->schedule->chaseDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-09-06')
			)
		);
	}//end testTheFirstReminderIsCountedFromThePauseStart()

	/**
	 * A later reminder is counted from the last one, not from the start, so a
	 * reminder that went out late does not drag the next one forward.
	 *
	 * @return void
	 */
	public function testALaterReminderIsCountedFromTheLastOne(): void {
		$instance = [
			'pauzeStartDatum' => '2026-09-01',
			'chasesSent' => 1,
			'lastChasedAt' => '2026-09-09T09:00:00+02:00',
		];

		$this->assertSame(
			'2026-09-14',
			$this->schedule->nextChaseOn(instance: $instance, reason: $this->reason())?->format('Y-m-d')
		);
	}//end testALaterReminderIsCountedFromTheLastOne()

	/**
	 * A working-day interval skips the weekend: five working days from Tuesday
	 * 1 September 2026 is Tuesday the 8th, not Sunday the 6th.
	 *
	 * @return void
	 */
	public function testAWorkingDayIntervalSkipsTheWeekend(): void {
		$instance = ['pauzeStartDatum' => '2026-09-01', 'chasesSent' => 0];

		$this->assertSame(
			'2026-09-08',
			$this->schedule->nextChaseOn(
				instance: $instance,
				reason: $this->reason(['countsWorkingDays' => true])
			)?->format('Y-m-d')
		);
	}//end testAWorkingDayIntervalSkipsTheWeekend()

	/**
	 * The budget is a ceiling: once it is spent, no further reminder is due
	 * however long the pause runs on.
	 *
	 * @return void
	 */
	public function testNoReminderIsDueOnceTheBudgetIsSpent(): void {
		$instance = [
			'pauzeStartDatum' => '2026-09-01',
			'chasesSent' => 2,
			'lastChasedAt' => '2026-09-11T09:00:00+02:00',
		];

		$this->assertNull($this->schedule->nextChaseOn(instance: $instance, reason: $this->reason()));
		$this->assertFalse(
			$this->schedule->chaseDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-10-01')
			)
		);
	}//end testNoReminderIsDueOnceTheBudgetIsSpent()

	/**
	 * The escalation waits one more interval after the last reminder, and
	 * happens once.
	 *
	 * @return void
	 */
	public function testTheEscalationWaitsOneIntervalAndHappensOnce(): void {
		$instance = [
			'pauzeStartDatum' => '2026-09-01',
			'chasesSent' => 2,
			'lastChasedAt' => '2026-09-11T09:00:00+02:00',
		];

		$this->assertFalse(
			$this->schedule->escalationDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-09-15')
			)
		);
		$this->assertTrue(
			$this->schedule->escalationDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-09-16')
			)
		);

		$instance['chaseEscalatedAt'] = '2026-09-16T09:00:00+02:00';
		$this->assertFalse(
			$this->schedule->escalationDue(
				instance: $instance,
				reason: $this->reason(),
				now: new DateTimeImmutable('2026-09-30')
			)
		);
	}//end testTheEscalationWaitsOneIntervalAndHappensOnce()

	/**
	 * A reason that only categorises itself still lands in the right queue
	 * bucket, and a budget typed as a wild number is capped.
	 *
	 * @return void
	 */
	public function testAReasonInfersItsPartyAndCapsItsBudget(): void {
		$third = (new PauseReason())->normalise(row: ['key' => 'advies', 'category' => 'thirdParty']);
		$internal = (new PauseReason())->normalise(row: ['key' => 'intern', 'category' => 'internal']);
		$wild = (new PauseReason())->normalise(row: ['key' => 'x', 'chaseBudget' => 500]);

		$this->assertSame('thirdParty', $third['waitingOn']);
		$this->assertSame('us', $internal['waitingOn']);
		$this->assertSame(PauseReason::MAX_BUDGET, $wild['chaseBudget']);
	}//end testAReasonInfersItsPartyAndCapsItsBudget()
	/**
	 * No next reminder exists for a reason without a schedule, nor for a
	 * pause with no date to count from.
	 *
	 * @return void
	 */
	public function testNoNextReminderWithoutAScheduleOrAStartDate(): void {
		$instance = ['status' => 'paused', 'pauzeStartDatum' => '2026-09-01', 'chasesSent' => 0];

		$this->assertNull($this->schedule->nextChaseOn(instance: $instance, reason: $this->reason(['chaseText' => ''])));
		$this->assertNull(
			$this->schedule->nextChaseOn(instance: ['pauzeStartDatum' => '', 'chasesSent' => 0], reason: $this->reason())
		);
		$this->assertSame(
			'2026-09-06',
			$this->schedule->nextChaseOn(instance: $instance, reason: $this->reason())?->format('Y-m-d')
		);
	}//end testNoNextReminderWithoutAScheduleOrAStartDate()

	/**
	 * Nobody is escalated to while reminders remain, without a schedule, or
	 * without a record of when the last reminder went.
	 *
	 * @return void
	 */
	public function testNoEscalationBeforeTheBudgetIsSpentOrWithoutALastReminder(): void {
		$now = new DateTimeImmutable('2026-10-30');
		$spent = ['chasesSent' => 2, 'lastChasedAt' => '2026-09-11T09:00:00+02:00'];

		$this->assertFalse(
			$this->schedule->escalationDue(instance: $spent, reason: $this->reason(['chaseBudget' => 0]), now: $now)
		);
		$this->assertFalse(
			$this->schedule->escalationDue(instance: ['chasesSent' => 1] + $spent, reason: $this->reason(), now: $now)
		);
		$this->assertFalse(
			$this->schedule->escalationDue(instance: ['chasesSent' => 2], reason: $this->reason(), now: $now)
		);
		$this->assertTrue($this->schedule->escalationDue(instance: $spent, reason: $this->reason(), now: $now));
	}//end testNoEscalationBeforeTheBudgetIsSpentOrWithoutALastReminder()

	/**
	 * A working-day reason waits working days before escalating: five working
	 * days after a Friday is the next Friday, not Wednesday.
	 *
	 * @return void
	 */
	public function testAWorkingDayEscalationSkipsTheWeekend(): void {
		$instance = ['chasesSent' => 2, 'lastChasedAt' => '2026-09-11T09:00:00+02:00'];
		$reason = $this->reason(['countsWorkingDays' => true]);

		$this->assertFalse(
			$this->schedule->escalationDue(instance: $instance, reason: $reason, now: new DateTimeImmutable('2026-09-17T12:00:00+02:00'))
		);
		$this->assertTrue(
			$this->schedule->escalationDue(instance: $instance, reason: $reason, now: new DateTimeImmutable('2026-09-18T12:00:00+02:00'))
		);
	}//end testAWorkingDayEscalationSkipsTheWeekend()

	/**
	 * The pause start is handed to the case as the start of that day in the
	 * administered zone, and an unreadable one as nothing.
	 *
	 * @return void
	 */
	public function testThePauseStartBecomesTheStartOfThatDay(): void {
		$this->assertSame('2026-09-01T00:00:00+02:00', $this->schedule->pauseStartMoment(date: '2026-09-01'));
		$this->assertSame('2026-12-01T00:00:00+01:00', $this->schedule->pauseStartMoment(date: '2026-12-01'));
		$this->assertNull($this->schedule->pauseStartMoment(date: ''));
	}//end testThePauseStartBecomesTheStartOfThatDay()

	/**
	 * An unknown category is read as the applicant, and a declared waiting
	 * party wins over the one the category implies.
	 *
	 * @return void
	 */
	public function testAnUnknownCategoryIsTheApplicantAndADeclaredPartyWins(): void {
		$unknown = (new PauseReason())->normalise(row: ['key' => 'x', 'category' => 'nonsense']);
		$declared = (new PauseReason())->normalise(row: ['key' => 'y', 'category' => 'applicant', 'waitingOn' => 'us']);

		$this->assertSame(PauseReason::APPLICANT, $unknown['category']);
		$this->assertSame('applicant', $unknown['waitingOn']);
		$this->assertSame('us', $declared['waitingOn']);
	}//end testAnUnknownCategoryIsTheApplicantAndADeclaredPartyWins()
}//end class
