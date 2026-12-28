<?php

/**
 * When the request arrived, and when its clock starts.
 *
 * The failure this watches for is the one the row was opened on: a citizen
 * counting eight weeks from the moment they pressed send while the
 * municipality counts eight weeks from Monday. So the assertions are about the
 * RELATION between the two moments, and about the flag that says whether they
 * differ, rather than about either moment on its own.
 *
 * The third assertion is the one that is easy to leave out. A working calendar
 * that cannot be reached does not know whether the week was open, so stamping
 * `receivedOutsideWorkingHours: false` there would put a claim on the record
 * that nobody computed, and the ontvangstbevestiging would then quote a start
 * date the term does not use. Nothing is stamped instead.
 *
 * MUTATION-CHECKED 2026-09-18: making `stampFor()` fall back to the received
 * moment when the calendar answers null reddens
 * testAnUnreachableCalendarStampsNothing and testACalendarAnsweringEarlierIsRefused
 * on their empty-array assertions, and changing the flag to compare DATES
 * instead of instants reddens testAnEarlyMorningFilingOnTheSameDayIsStillOutside.
 * Restored after. The second mutation is invisible to every OTHER test here,
 * and that is why the same-day case exists rather than being left to the day
 * an intra-day window makes it reachable in production.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\Intake\IntakeTermStart;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The stamp a case is given at intake.
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\IntakeTermStart::class)]
#[CoversMethod(\OCA\Dossiq\Service\Term\WorkingDayRoll::class, 'firstWorkingMomentAtOrAfter')]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\WorkingDayRoll::class)]
class IntakeTermStartTest extends TestCase {

	/**
	 * A Sunday filing starts on the Monday, and says so.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testASundayFilingStartsOnMonday(): void {
		$sunday = new DateTimeImmutable('2026-03-08T20:14:00+01:00');
		$monday = new DateTimeImmutable('2026-03-09T09:00:00+01:00');

		$stamp = $this->intake(answering: $monday)->stampFor(receivedAt: $sunday);

		self::assertSame($sunday->format('c'), $stamp['receivedAt'], 'What they did is recorded as when they did it.');
		self::assertSame($monday->format('c'), $stamp['termStartsAt']);
		self::assertTrue(
			$stamp['receivedOutsideWorkingHours'],
			'Without this flag nothing anywhere says the two moments are different.',
		);
	}//end testASundayFilingStartsOnMonday()

	/**
	 * A filing inside the working week starts at once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testAFilingInsideTheWorkingWeekStartsAtOnce(): void {
		$tuesday = new DateTimeImmutable('2026-03-10T10:00:00+01:00');

		$stamp = $this->intake(answering: $tuesday)->stampFor(receivedAt: $tuesday);

		self::assertSame($stamp['receivedAt'], $stamp['termStartsAt'], 'The clock started when they pressed send.');
		self::assertFalse(
			$stamp['receivedOutsideWorkingHours'],
			'An explanation on every confirmation teaches people to stop reading them.',
		);
	}//end testAFilingInsideTheWorkingWeekStartsAtOnce()

	/**
	 * Two moments on the same DAY still count as outside the working hours.
	 *
	 * Not reachable today and written anyway: the engine calendar holds
	 * working weekdays and non-working dates and no intra-day window, so its
	 * answer currently always lands on a different date when it moves at all.
	 * The window is openregister `working-calendar-admin`, and the day it
	 * ships a request filed at seven in the morning will be placed at nine on
	 * the SAME day. A flag comparing dates rather than instants answers false
	 * there, tells that applicant the clock started when they pressed send,
	 * and nothing anywhere reports it. This is the assertion that fails first
	 * when somebody simplifies the comparison.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testAnEarlyMorningFilingOnTheSameDayIsStillOutside(): void {
		$sevenAm = new DateTimeImmutable('2026-03-10T07:00:00+01:00');
		$nineAm = new DateTimeImmutable('2026-03-10T09:00:00+01:00');

		$stamp = $this->intake(answering: $nineAm)->stampFor(receivedAt: $sevenAm);

		self::assertSame($nineAm->format('c'), $stamp['termStartsAt']);
		self::assertTrue(
			$stamp['receivedOutsideWorkingHours'],
			'Same day, different moment: a flag comparing dates would say the clock started at seven.',
		);
	}//end testAnEarlyMorningFilingOnTheSameDayIsStillOutside()

	/**
	 * A calendar that does not answer stamps nothing at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testAnUnreachableCalendarStampsNothing(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);

		$intake = new IntakeTermStart(calendar: new WorkingDayRoll(settings: $settings));

		self::assertSame(
			[],
			$intake->stampFor(receivedAt: new DateTimeImmutable('2026-03-08T20:14:00+01:00')),
			'An absent stamp is visibly absent; a false flag is confidently wrong.',
		);
	}//end testAnUnreachableCalendarStampsNothing()

	/**
	 * A calendar answering before the moment asked about is refused.
	 *
	 * A start before the request arrived would count days against a citizen
	 * that they had not yet used.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testACalendarAnsweringEarlierIsRefused(): void {
		$sunday = new DateTimeImmutable('2026-03-08T20:14:00+01:00');
		$friday = new DateTimeImmutable('2026-03-06T09:00:00+01:00');

		self::assertSame([], $this->intake(answering: $friday)->stampFor(receivedAt: $sunday));
	}//end testACalendarAnsweringEarlierIsRefused()

	/**
	 * A case that already carries the stamp is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testAStampedCaseIsNotStampedAgain(): void {
		$intake = $this->intake(answering: new DateTimeImmutable('2026-03-09T09:00:00+01:00'));

		self::assertTrue($intake->isStamped(case: ['termStartsAt' => '2026-01-05T09:00:00+01:00']));
		self::assertFalse($intake->isStamped(case: ['receivedAt' => '2026-01-04T20:00:00+01:00']));
		self::assertFalse($intake->isStamped(case: ['termStartsAt' => '   ']));
	}//end testAStampedCaseIsNotStampedAgain()

	/**
	 * The arrival moment is read off the case before anything is invented.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function testTheArrivalMomentComesFromTheCase(): void {
		$intake = $this->intake(answering: new DateTimeImmutable('2026-03-09T09:00:00+01:00'));

		self::assertSame(
			'2026-03-08T20:14:00+01:00',
			$intake->arrivalOf(case: ['registrationDate' => '2026-03-08T20:14:00+01:00'])->format('c'),
		);
		self::assertSame(
			'2026-02-02T08:00:00+01:00',
			$intake->arrivalOf(case: ['@self' => ['created' => '2026-02-02T08:00:00+01:00']])->format('c'),
			'The platform\'s own creation moment is the fallback, not the moment this ran.',
		);
	}//end testTheArrivalMomentComesFromTheCase()

	/**
	 * The term starts at the stamp a case carries, and is derived when it carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testTheTermStartIsTheStampOrDerivedFromTheArrival(): void {
		$monday = new DateTimeImmutable('2026-03-09T09:00:00+01:00');
		$intake = $this->intake(answering: $monday);

		self::assertSame(
			'2026-01-05T09:00:00+01:00',
			$intake->termStartFor(case: ['termStartsAt' => '2026-01-05T09:00:00+01:00'])->format('c'),
			'A stamped case starts where it was stamped.',
		);
		self::assertSame(
			$monday->format('c'),
			$intake->termStartFor(case: ['receivedAt' => '2026-03-08T20:14:00+01:00'])->format('c'),
			'A Sunday arrival without a stamp starts on the Monday the calendar names.',
		);
	}//end testTheTermStartIsTheStampOrDerivedFromTheArrival()

	/**
	 * An unreadable stamp is said in the log and the start is derived instead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testAnUnreadableStampFallsBackToTheArrival(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with(self::stringContains('does not read as a date'));
		$intake = new IntakeTermStart(
			calendar: $this->roll(answering: new DateTimeImmutable('2026-03-09T09:00:00+01:00')),
			logger: $logger,
		);

		self::assertSame(
			'2026-03-09T09:00:00+01:00',
			$intake->termStartFor(case: ['termStartsAt' => 'not a date', 'receivedAt' => '2026-03-08T20:14:00+01:00'])->format('c'),
		);
	}//end testAnUnreadableStampFallsBackToTheArrival()

	/**
	 * Without a calendar the term starts at the arrival itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testWithoutACalendarTheTermStartsAtArrival(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$intake = new IntakeTermStart(calendar: new WorkingDayRoll(settings: $settings));

		self::assertSame(
			'2026-03-08T20:14:00+01:00',
			$intake->termStartFor(case: ['receivedAt' => 'garbage', 'registrationDate' => '2026-03-08T20:14:00+01:00'])->format('c'),
			'An unreadable candidate is skipped, not fatal.',
		);
	}//end testWithoutACalendarTheTermStartsAtArrival()

	/**
	 * A case registered today with a receipt ten days ago counts from the receipt,
	 * not from the moment its row was written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-statutory-term-counts-from-receipt-req-ote-02
	 */
	public function testABackDatedReceiptCountsFromTheReceipt(): void {
		$receivedAt = '2026-03-02T10:00:00+01:00';
		$today = '2026-03-12T14:00:00+01:00';
		$intake = $this->intake(answering: new DateTimeImmutable($receivedAt));

		self::assertSame(
			expected: $receivedAt,
			actual: $intake->termStartFor(
				case: ['receivedAt' => $receivedAt, 'registrationDate' => $today, '@self' => ['created' => $today]]
			)->format('c'),
			message: 'The term starts at the receipt ten days ago, not at today\'s registration.',
		);
	}//end testABackDatedReceiptCountsFromTheReceipt()

	/**
	 * A receipt known only to the day, on a working day, is not outside.
	 *
	 * An imported `receiptDate` of 2026-03-10 reads as midnight. Compared as
	 * instants, the clock starting at nine that Tuesday would call the request
	 * "received outside working hours", a claim nobody computed: the receipt
	 * says the day, not the hour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-dossiq-sets-the-receipt-and-start-dates-when-a-case-is-created-req-term-042
	 */
	public function testADayOnlyReceiptOnAWorkingDayIsInside(): void {
		$nineAm = new DateTimeImmutable('2026-03-10T09:00:00+01:00');
		$case = ['properties' => [['propertyDefinition' => 'def-1', 'name' => 'receiptDate', 'value' => '2026-03-10']]];

		$stamp = $this->intake(answering: $nineAm)->stampForCase(case: $case);

		self::assertSame($nineAm->format('c'), $stamp['termStartsAt']);
		self::assertFalse($stamp['receivedOutsideWorkingHours'], 'The receipt names the day only, and the term starts that day.');
	}//end testADayOnlyReceiptOnAWorkingDayIsInside()

	/**
	 * A receipt known only to the day, on a Sunday, is outside.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-dossiq-sets-the-receipt-and-start-dates-when-a-case-is-created-req-term-042
	 */
	public function testADayOnlyReceiptOnASundayIsOutside(): void {
		$monday = new DateTimeImmutable('2026-03-09T09:00:00+01:00');
		$case = ['properties' => [['name' => 'receiptDate', 'value' => '2026-03-08']]];

		$stamp = $this->intake(answering: $monday)->stampForCase(case: $case);

		self::assertTrue($stamp['receivedOutsideWorkingHours']);
	}//end testADayOnlyReceiptOnASundayIsOutside()

	/**
	 * An imported receipt answer is the arrival, after a supplied moment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-dossiq-sets-the-receipt-and-start-dates-when-a-case-is-created-req-term-042
	 */
	public function testAnImportedReceiptAnswerIsTheArrival(): void {
		$intake = $this->intake(answering: new DateTimeImmutable('2026-03-09T09:00:00+01:00'));
		$answered = ['properties' => [['name' => 'receiptDate', 'value' => '2026-09-01']], '@self' => ['created' => '2026-10-06T10:00:00+02:00']];

		self::assertSame('2026-09-01', $intake->arrivalOf(case: $answered)->format('Y-m-d'), 'The import\'s receipt wins over the creation moment.');
		self::assertSame(
			'2026-08-30T20:00:00+02:00',
			$intake->arrivalOf(case: (['receivedAt' => '2026-08-30T20:00:00+02:00'] + $answered))->format('c'),
			'A supplied moment is more precise than a day, and comes first.',
		);
		self::assertSame('2026-09-01', $intake->receiptAnswerOf(case: ['properties' => json_encode($answered['properties'])]), 'A JSON-encoded list reads the same.');
		self::assertSame('', $intake->receiptAnswerOf(case: ['properties' => [['name' => 'receiptDate', 'value' => '  ']]]), 'A blank answer is no answer.');
	}//end testAnImportedReceiptAnswerIsTheArrival()

	/**
	 * The subject, wired to a calendar that answers one instant.
	 *
	 * @param DateTimeImmutable $answering What the engine calendar answers.
	 *
	 * @return IntakeTermStart The subject.
	 */
	private function intake(DateTimeImmutable $answering): IntakeTermStart {
		return new IntakeTermStart(calendar: $this->roll(answering: $answering));
	}//end intake()

	/**
	 * A roll around a calculator that answers a fixed instant.
	 *
	 * Not a PHPUnit double: the engine class is not on this repository's
	 * classpath, so `createMock()` has nothing to mock. The seam resolves BY
	 * NAME, which is the production behaviour, so the classes are aliased into
	 * existence for this process, exactly as WorkingDayRollTest does it.
	 *
	 * @param DateTimeImmutable $answering What the calculator answers.
	 *
	 * @return WorkingDayRoll The roll.
	 */
	private function roll(DateTimeImmutable $answering): WorkingDayRoll {
		if (class_exists(WorkingDayRoll::ENGINE_CALCULATOR) === false) {
			class_alias(FakeIntakeCalculator::class, WorkingDayRoll::ENGINE_CALCULATOR);
		}

		if (class_exists(WorkingDayRoll::ENGINE_CALENDARS) === false) {
			class_alias(FakeIntakeCalendars::class, WorkingDayRoll::ENGINE_CALENDARS);
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			static function (string $class) use ($answering): object {
				if ($class === WorkingDayRoll::ENGINE_CALCULATOR) {
					return new FakeIntakeCalculator(answering: $answering);
				}

				return new FakeIntakeCalendars();
			}
		);

		return new WorkingDayRoll(settings: $settings);
	}//end roll()
}//end class

/**
 * Stands in for OpenRegister's SlaCalculator.
 */
class FakeIntakeCalculator {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $answering What to answer.
	 */
	public function __construct(private readonly DateTimeImmutable $answering) {
	}//end __construct()

	/**
	 * Answer the fixed instant.
	 *
	 * @param SlaAddition $addition The moment asked about, the amount (zero for the walk), the unit and the calendar.
	 *
	 * @return DateTimeImmutable The answer.
	 */
	public function add(SlaAddition $addition): DateTimeImmutable {
		return $this->answering;
	}//end add()
}//end class

/**
 * Stands in for OpenRegister's WorkingCalendarService.
 */
class FakeIntakeCalendars {

	/**
	 * Answer a calendar object.
	 *
	 * @param string|null $slug         The calendar slug.
	 * @param string|null $organisation The organisation.
	 *
	 * @return WorkingCalendar The calendar.
	 */
	public function resolve(?string $slug, ?string $organisation): WorkingCalendar {
		return WorkingCalendar::fromArray(
			['slug' => 'nl-national', 'workingWeekdays' => [1, 2, 3, 4, 5], 'hoursPerWorkingDay' => 8, 'timezone' => 'Europe/Amsterdam']
		);
	}//end resolve()
}//end class
