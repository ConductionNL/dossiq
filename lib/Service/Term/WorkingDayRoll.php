<?php

/**
 * Dossiq WorkingDayRoll.
 *
 * Moves a term's end date off a day the organisation does not work, when the
 * definition says to.
 *
 * WHY THIS IS STATUTORY AND NOT COSMETIC. The Algemene termijnenwet, art. 1,
 * says a term ending on a Saturday, Sunday or recognised holiday ends on the
 * next ordinary day instead. `TermService` computed `+N days` and stopped,
 * so roughly a third of the terms dossiq stores landed on a day the law says
 * must move. Nobody sees that on screen: the date is a plausible date, the
 * badge counts down to it, and the applicant is told a deadline that is not
 * the one they have.
 *
 * 🔴 THE DAYS IT MOVES OVER ARE THE ENGINE'S, NOT A LIST HERE. Which days are
 * not worked is the working calendar's answer, per ADR-022, and this class
 * asks `SlaCalculator::add(0 business days)`: on a working day that returns
 * the same instant, and on a closed day it walks to the start of the next
 * working one, which is exactly the roll. A holiday list in dossiq would be a
 * second calendar to keep in step with the first, which is what
 * `NoLocalCalendarTest` now refuses.
 *
 * 🔴 IT ROLLS FORWARD ONLY, AND NEVER SHORTENS A TERM. The Awt moves a
 * deadline later, never earlier: a term that already ends on an ordinary day
 * is returned untouched, and a rolled one is always at or after the date it
 * came from. A roll that could move a date backwards would take days off a
 * citizen's right of reply.
 *
 * WHAT IT DOES NOT DO. It does not decide WHETHER to roll. That is
 * `deadlineDefinition.rollToWorkingDay`, read in one place,
 * {@see \OCA\Dossiq\Service\Term\TermEndRoll::rollEnabled()}. A definition
 * that does not carry the flag gets the roll, because Awt art. 1 applies by
 * law and not by configuration; the flag switches it OFF for a term the Awt
 * does not govern.
 *
 * The list the roll moves over is no longer a question waiting on somebody
 * qualified. Awt art. 3 names the recognised holidays, and WHICH of them this
 * organisation keeps is administered in OpenRegister, beside the working
 * weekdays and the opening hours, on a screen an administrator can read. That
 * is why the roll is on: a default that nobody could change was a legal risk,
 * and a default somebody administers is a decision.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\DayCount;
use OCA\OpenRegister\Service\Flow\Timer\CalendarSpan;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Rolls a date to the next ordinary day, on the engine's calendar.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class WorkingDayRoll {
	/*
	 * 🔴 THIS CLASS DOES NOT READ `rollToWorkingDay`, AND THAT IS THE FIX.
	 *
	 * It briefly did, alongside `TermEndRoll::rollEnabled()`, and the
	 * two disagreed: an absent flag read here as OFF and there as ON, because
	 * Awt art. 1 applies by law and not by configuration. One case could then
	 * get two different end dates depending on which path reached it, and
	 * both dates looked perfectly ordinary on the page.
	 *
	 * So the decision lives in ONE place, `rollEnabled()`, and the end-date
	 * roll in one call, `rollTermEndFor()`. What is left here is the calendar
	 * accessor the intake start uses: it answers whether a calendar is
	 * answering at all, and what the first working moment at or after an
	 * instant is. Neither of those is a policy.
	 */

	/**
	 * The engine's calculator, resolved by name.
	 *
	 * @var string
	 */
	public const ENGINE_CALCULATOR = 'OCA\\OpenRegister\\Service\\Flow\\Timer\\SlaCalculator';

	/**
	 * The engine's calendar resolver, resolved by name.
	 *
	 * @var string
	 */
	public const ENGINE_CALENDARS = 'OCA\\OpenRegister\\Service\\Flow\\Timer\\WorkingCalendarService';

	/**
	 * The unit whose zero-length walk IS the roll.
	 *
	 * Adding nothing in business days returns the same instant on a working
	 * day and the start of the next working day otherwise. Naming the trick
	 * here rather than inlining the string is the difference between a reader
	 * seeing a rule and a reader seeing a magic zero.
	 *
	 * @var string
	 */
	public const UNIT_BUSINESS_DAYS = 'businessDays';

	/**
	 * The engine's word for an ordinary day count.
	 */
	public const UNIT_CALENDAR_DAYS = 'calendarDays';

	/**
	 * The two modes a term can count in. The default is calendar days because
	 * an Awb beslistermijn counts them, and shipping the property must move no
	 * date anybody is already counting on.
	 */
	public const MODE_CALENDAR_DAYS = CountingMode::CALENDAR_DAYS;

	/**
	 * A service norm, an internal handling term or a KCC callback counts the
	 * days the organisation actually works.
	 */
	public const MODE_WORKING_DAYS = CountingMode::WORKING_DAYS;

	/**
	 * Whether the engine has been looked for yet.
	 *
	 * @var boolean
	 */
	private bool $resolved = false;

	/**
	 * The engine's calculator, or null when absent.
	 *
	 * @var object|null
	 */
	private ?object $calculator = null;

	/**
	 * The organisation's calendar, or null when absent.
	 *
	 * @var object|null
	 */
	private ?object $calendar = null;

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settings The by-name lookup into OpenRegister.
	 * @param LoggerInterface|null $logger   Where an unavailable calendar is noted.
	 * @param DayCount $days Counts the days between two moments.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ?LoggerInterface $logger = null,
		private readonly DayCount $days = new DayCount(),
	) {

	}//end __construct()

	/**
	 * Whether the organisation calendar is answering.
	 *
	 * Asked before the roll rather than inferred from its result, because a
	 * date that did not move and a date that could not be checked look
	 * identical.
	 *
	 * @return boolean True when the engine calendar resolved.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function isAvailable(): bool {
		$this->resolve();

		return ($this->calculator !== null && $this->calendar !== null);
	}//end isAvailable()

	/**
	 * Whether the administered calendar works this day.
	 *
	 * THE READER THE REST OF THE APP WAS MISSING. `WorkingDayRoll` already
	 * resolved the organisation's calendar for the statutory roll, and every
	 * other caller in the app went on asking `WorkingDayCalculator`'s built-in
	 * Dutch list instead: a complaint deadline, a KCC callback and a chase
	 * schedule all counted an administered closure day as a working day, and
	 * every one of them produced a plausible date. The calendar is one fact,
	 * so there is one way to ask it.
	 *
	 * @param DateTimeInterface $moment Any instant on the day.
	 *
	 * @return boolean|null True or false from the calendar, or null when no
	 *                      calendar is answering and the caller must degrade.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function worksOn(DateTimeInterface $moment): ?bool {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			return (bool)$this->calendar->isWorkingDay($moment);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar refused a working-day question',
				['error' => $e->getMessage()],
			);

			return null;
		}
	}//end worksOn()

	/**
	 * The ISO weekdays the administered calendar works.
	 *
	 * Asked apart from {@see worksOn()} because the two answer different
	 * questions: a Saturday and a closure day are both non-working, and a
	 * surface that says "this fell in the weekend" about Koningsdag is wrong
	 * in a way the date alone cannot show.
	 *
	 * @return array<int, int>|null The ISO weekdays, or null when no calendar
	 *                              is answering.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function workingWeekdays(): ?array {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			return $this->isoWeekdays();
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar refused its working weekdays',
				['error' => $e->getMessage()],
			);

			return null;
		}
	}//end workingWeekdays()

	/**
	 * The calendar's working weekdays as ISO integers, or null when it names none.
	 *
	 * @return array<int, int>|null The ISO weekdays.
	 */
	private function isoWeekdays(): ?array {
		// Duck-typed, like every other call into the engine: an older
		// OpenRegister resolves the calendar without exposing its weekdays,
		// and answering null there is degrading rather than fatal.
		if (method_exists($this->calendar, 'getWorkingWeekdays') === false) {
			return null;
		}

		$weekdays = $this->calendar->getWorkingWeekdays();
		if (is_array($weekdays) === false || $weekdays === []) {
			return null;
		}

		return array_map(static fn ($iso): int => (int)$iso, array_values($weekdays));
	}//end isoWeekdays()

	/**
	 * A date this many days after the one given, counted in one mode.
	 *
	 * The counting mode is the term's own (`counting-mode-per-term`, row
	 * Q8.16): an Awb beslistermijn counts calendar days, and a service norm or
	 * a KCC callback counts working days. Both answers come from here rather
	 * than from two places, because the SLA the engine arms and the
	 * `endDateCalculated` the case stores have to agree at day granularity or
	 * the badge and the timer count down to different dates.
	 *
	 * Working days are the ENGINE'S, per ADR-022 and for the same reason the
	 * roll below is. When the calendar does not answer, the caller is told so
	 * rather than handed a calendar-day date that looks like a working-day
	 * one: null is the answer, and `TermService` degrades and logs.
	 *
	 * @param DateTimeImmutable $start The day the term starts.
	 * @param int               $days  How many days it runs.
	 * @param string            $mode  `calendarDays` or `workingDays`.
	 *
	 * @return DateTimeImmutable|null The end date, or null when working days
	 *                                were asked for and the calendar is absent.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 *
	 * @psalm-suppress FalsableReturnStatement `modify()` is falsable in the
	 * stub because its argument is an arbitrary string. Here the string is
	 * built from an int, so the only value that could make it unparseable does
	 * not exist; PHP 8.3 throws rather than returning false in any case.
	 */
	public function endAfter(DateTimeImmutable $start, int $days, string $mode): ?DateTimeImmutable {
		if ($mode !== self::MODE_WORKING_DAYS) {
			return $start->modify('+' . $days . ' days');
		}

		return $this->workingDayEnd(start: $start, days: $days);
	}//end endAfter()

	/**
	 * The end of a term of working days on the organisation's calendar.
	 *
	 * @param DateTimeImmutable $start When the term starts.
	 * @param int               $days  How many working days it runs.
	 *
	 * @return DateTimeImmutable|null The end, or null when the calendar is unavailable or refuses.
	 */
	private function workingDayEnd(DateTimeImmutable $start, int $days): ?DateTimeImmutable {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			return $this->dayNamedAfter(start: $start, days: $days);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar refused a working-day end date',
				['error' => $e->getMessage()],
			);

			return null;
		}
	}//end workingDayEnd()

	/**
	 * The day the engine names for a start plus working days.
	 *
	 * @param DateTimeImmutable $start When the term starts.
	 * @param int               $days  How many working days it runs.
	 *
	 * @return DateTimeImmutable The day the calendar answers.
	 */
	private function dayNamedAfter(DateTimeImmutable $start, int $days): DateTimeImmutable {
		// The engine answers an instant on the calendar's clock; the end is the DAY it names.
		return (new CalendarDay())->dayNamed(
			answered: $this->calculator->add(
				new SlaAddition(start: $start, value: (float)$days, unit: self::UNIT_BUSINESS_DAYS, calendar: $this->calendar)
			),
			calendar: $this->calendar,
			asked: $start->getTimezone()
		);
	}//end dayNamedAfter()

	/**
	 * The end date N days after a start, falling back to calendar days.
	 *
	 * For a lead time that is not statutory (the planned end, the internal
	 * target): a date is better than none, so when the calendar does not
	 * answer the days are counted as calendar days and the shortfall is said
	 * in the log. A statutory term never uses this; it asks {@see endAfter()}.
	 *
	 * @param DateTimeImmutable $start The day the term starts.
	 * @param int               $days  How many days it runs.
	 * @param string            $mode  `calendarDays` or `workingDays`.
	 *
	 * @return DateTimeImmutable The end date.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-lead-times-and-the-work-queue-count-working-days-on-the-administered-calendar-req-ote-04
	 */
	public function endAfterOrCalendarDays(DateTimeImmutable $start, int $days, string $mode): DateTimeImmutable {
		$computed = $this->endAfter(start: $start, days: $days, mode: $mode);
		if ($computed !== null) {
			return $computed;
		}

		$this->logger?->warning(
			'Dossiq termijn: a lead time declares working days and the organisation calendar did not answer, '
			. 'so it was counted in calendar days and ends earlier than declared',
			['days' => $days]
		);

		return $start->add(new DateInterval('P' . max(0, $days) . 'D'));
	}//end endAfterOrCalendarDays()

	/**
	 * How many days lie between two dates, counted in one mode.
	 *
	 * The counterpart of {@see endAfter()}, and the reason the timer's SLA
	 * VALUE moves with its unit: a ten working day term spans fourteen
	 * calendar days, so arming `value: 14, unit: businessDays` would give the
	 * case two weeks it is not entitled to.
	 *
	 * @param DateTimeImmutable $from The start.
	 * @param DateTimeImmutable $to   The end.
	 * @param string            $mode `calendarDays` or `workingDays`.
	 *
	 * @return int|null The span, or null when working days were asked for and
	 *                  the calendar is absent.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to, string $mode): ?int {
		if ($mode !== self::MODE_WORKING_DAYS) {
			return $this->days->between(from: $from, to: $to);
		}

		return $this->workingDaysBetween(from: $from, to: $to);
	}//end daysBetween()

	/**
	 * The working days between two moments on the organisation's calendar.
	 *
	 * @param DateTimeImmutable $from The first moment.
	 * @param DateTimeImmutable $to   The second moment.
	 *
	 * @return int|null The working days, or null when the calendar is unavailable or refuses.
	 */
	private function workingDaysBetween(DateTimeImmutable $from, DateTimeImmutable $to): ?int {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			return $this->measuredDays(from: $from, to: $to);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar refused a working-day span',
				['error' => $e->getMessage()],
			);

			return null;
		}
	}//end workingDaysBetween()

	/**
	 * The engine's measure of a span, in whole working days.
	 *
	 * @param DateTimeImmutable $from The first moment.
	 * @param DateTimeImmutable $to   The second moment.
	 *
	 * @return int The working days.
	 */
	private function measuredDays(DateTimeImmutable $from, DateTimeImmutable $to): int {
		return (int)round(
			$this->calculator->measure(
				span: new CalendarSpan(from: $from, to: $to, calendar: $this->calendar),
				unit: self::UNIT_BUSINESS_DAYS
			)
		);
	}//end measuredDays()

	/**
	 * The first working moment at or after this one, or null.
	 *
	 * The same `add(0 business days)` trick roll() uses, and deliberately NOT
	 * a second implementation of it: on a working day the engine answers the
	 * instant given, and on a closed day it walks to the start of the next
	 * working one. That is exactly "when does the clock start" for a request
	 * that arrived on a Sunday evening.
	 *
	 * 🔴 NULL IS AN ANSWER AND IT IS NOT "AT ONCE". A calendar that cannot be
	 * reached does not know whether the moment was inside the working week, so
	 * returning the moment unchanged would stamp `receivedOutsideWorkingHours:
	 * false` on a Sunday filing and tell the applicant a start date nobody
	 * computed. The caller leaves the stamp OFF instead, which is visibly
	 * absent rather than confidently wrong.
	 *
	 * ⚠️ IT ANSWERS AT DAY GRANULARITY, because that is all the engine
	 * calendar holds today: `WorkingCalendar` carries working weekdays,
	 * non-working dates and hours per day, and no intra-day window. So a
	 * request filed at 23:00 on a Tuesday reads as inside the working week.
	 * The window is openregister `working-calendar-admin`, still to be
	 * specified; naming it here is cheaper than a reader re-deriving the gap
	 * from a surprising test.
	 *
	 * @param DateTimeImmutable $moment The moment the request arrived.
	 *
	 * @return DateTimeImmutable|null The first working moment, or null when the calendar did not answer.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-case-records-when-it-arrived-and-when-its-clock-starts-req-term-040
	 */
	public function firstWorkingMomentAtOrAfter(DateTimeImmutable $moment): ?DateTimeImmutable {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			$answered = $this->zeroDayAddition(moment: $moment);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar refused to name the first working moment',
				['moment' => $moment->format('c'), 'error' => $e->getMessage()],
			);

			return null;
		}

		return $this->forwardOnly(answered: $answered, moment: $moment);
	}//end firstWorkingMomentAtOrAfter()

	/**
	 * The engine's answer, unless it names a moment before the one asked about.
	 *
	 * @param DateTimeImmutable $answered The moment the engine named.
	 * @param DateTimeImmutable $moment   The moment the request arrived.
	 *
	 * @return DateTimeImmutable|null The answer, or null when it points backwards.
	 */
	private function forwardOnly(DateTimeImmutable $answered, DateTimeImmutable $moment): ?DateTimeImmutable {
		// FORWARD ONLY. A calendar answering earlier than the moment asked
		// about would start a citizen's term before their request arrived.
		if ($answered < $moment) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar named a working moment before the one asked about',
				['moment' => $moment->format('c'), 'answered' => $answered->format('c')],
			);

			return null;
		}

		return $answered;
	}//end forwardOnly()

	/**
	 * What the engine answers for adding no business days to a moment.
	 *
	 * @param DateTimeImmutable $moment The moment the request arrived.
	 *
	 * @return DateTimeImmutable The engine's first working moment.
	 */
	private function zeroDayAddition(DateTimeImmutable $moment): DateTimeImmutable {
		return $this->calculator->add(
			new SlaAddition(start: $moment, value: 0.0, unit: self::UNIT_BUSINESS_DAYS, calendar: $this->calendar)
		);
	}//end zeroDayAddition()

	/**
	 * Look for the engine, once.
	 *
	 * @return void
	 */
	private function resolve(): void {
		if ($this->resolved === true) {
			return;
		}

		$this->resolved = true;

		if (class_exists(self::ENGINE_CALCULATOR) === false || class_exists(self::ENGINE_CALENDARS) === false) {
			return;
		}

		$this->resolveEngine();
	}//end resolve()

	/**
	 * Read the engine's calculator and calendar, or neither when the calendar is unavailable.
	 *
	 * @return void
	 */
	private function resolveEngine(): void {
		try {
			$this->readEngine();
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Dossiq termijn: the organisation calendar is unavailable',
				['error' => $e->getMessage()],
			);
			$this->calculator = null;
			$this->calendar = null;
		}
	}//end resolveEngine()

	/**
	 * Read the engine's calculator and the organisation calendar.
	 *
	 * @return void
	 */
	private function readEngine(): void {
		$this->calculator = $this->settings->getOpenRegisterClass(self::ENGINE_CALCULATOR);
		$calendars = $this->settings->getOpenRegisterClass(self::ENGINE_CALENDARS);
		if ($this->calculator === null || $calendars === null) {
			$this->calculator = null;
			return;
		}

		$this->calendar = $calendars->resolve(null, null);
	}//end readEngine()
}//end class
