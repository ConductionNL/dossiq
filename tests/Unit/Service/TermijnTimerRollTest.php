<?php

/**
 * Unit tests for the Algemene termijnenwet roll on TermTimerService.
 *
 * The roll is consumed from the engine, never recomputed here: the test
 * asserts that dossiq resolves the administered calendar and then asks the
 * engine's own `businessDays` walk for the day a term lands on. The fallback
 * path is asserted too, because an absent OpenRegister is the one case where
 * dossiq's own holiday list is allowed to answer.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermEndRoll;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\WorkingDayCalculator;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TermTimerService::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermEndRoll::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkingDayCalculator::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\ThresholdShares::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermEndAsk::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\CalendarDay::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\EngineTimerCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermTimerConfigs::class)]
class TermijnTimerRollTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The engine's calendar resolver.
	 *
	 * @var WorkingCalendarServiceFake
	 */
	private WorkingCalendarServiceFake $calendars;

	/**
	 * The engine's business-time calculator, whose walk is the roll.
	 *
	 * @var SlaCalculatorFake
	 */
	private SlaCalculatorFake $calculator;

	/**
	 * Seed the administered calendar these cases roll against.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		// The administered calendar closes on Tweede Paasdag 2027 and on
		// Koningsdag 2026. Nothing else: a term that rolls here rolled
		// because the ORGANISATION says the day is closed.
		$this->calendars = new WorkingCalendarServiceFake(
			new WorkingCalendarFake('gemeente-amsterdam', ['2027-03-29', '2026-04-27'])
		);
		$this->calculator = new SlaCalculatorFake();
	}

	/**
	 * A service wired to the engine calendar fake.
	 *
	 * @param bool $engine Whether OpenRegister answers at all.
	 *
	 * @return TermTimerService The service under test.
	 */
	private function service(bool $engine = true): TermTimerService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			function (string $class) use ($engine): ?object {
				if ($engine === false) {
					return null;
				}

				return match ($class) {
					TermTimerService::CALENDAR_SERVICE_CLASS => $this->calendars,
					TermTimerService::SLA_CALCULATOR_CLASS => $this->calculator,
					default => null,
				};
			}
		);

		return new TermTimerService(
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(),
			fallbackCalendar: new WorkingDayCalculator(),
		);
	}

	/**
	 * The roll on its own, for the two assertions about the declared flag.
	 *
	 * `rollEnabled()` reads the definition and nothing else, so it needs no
	 * engine and no settings: it is asked here of the class that now owns it.
	 *
	 * @return TermEndRoll The roll.
	 */
	private function ends(): TermEndRoll {
		return new TermEndRoll(
			settingsService: $this->createMock(SettingsService::class),
			logger: $this->createMock(LoggerInterface::class),
			fallbackCalendar: new WorkingDayCalculator(),
		);
	}//end ends()

	/**
	 * A term ending on a day the administered calendar closes runs to the
	 * next ordinary day, and the walk is the ENGINE's.
	 *
	 * @return void
	 */
	public function testAnEndOnAClosedDayRollsOnTheEngineCalendar(): void {
		$rolled = $this->service()->rollTermEnd(date: new DateTimeImmutable('2027-03-29'));

		self::assertSame('2027-03-30', $rolled->format('Y-m-d'));
		self::assertCount(1, $this->calculator->calls);
		self::assertSame('businessDays', $this->calculator->calls[0]['unit']);
		self::assertSame(0.0, $this->calculator->calls[0]['value']);
		self::assertSame('gemeente-amsterdam', $this->calculator->calls[0]['calendar']);
	}

	/**
	 * A term already ending on an ordinary day is returned unchanged, so the
	 * roll never lengthens a term that does not need it.
	 *
	 * @return void
	 */
	public function testAnEndOnAnOrdinaryDayIsUnchanged(): void {
		$rolled = $this->service()->rollTermEnd(date: new DateTimeImmutable('2027-03-30'));

		self::assertSame('2027-03-30', $rolled->format('Y-m-d'));
	}

	/**
	 * Dossiq holds no holiday list of its own on this path: a day the
	 * ORGANISATION closes rolls even though the Dutch national list does not
	 * name it, and a national holiday the organisation does not close on does
	 * not roll.
	 *
	 * @return void
	 */
	public function testTheOrganisationsCalendarDecidesAndNotDossiqs(): void {
		$calendars = new WorkingCalendarServiceFake(
			new WorkingCalendarFake('gemeente-eigen', ['2026-06-16'])
		);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			function (string $class) use ($calendars): ?object {
				return match ($class) {
					TermTimerService::CALENDAR_SERVICE_CLASS => $calendars,
					TermTimerService::SLA_CALCULATOR_CLASS => $this->calculator,
					default => null,
				};
			}
		);
		$service = new TermTimerService(
			settingsService: $settings,
			logger: $this->createMock(LoggerInterface::class),
			dates: $this->caseDates(),
			fallbackCalendar: new WorkingDayCalculator(),
		);

		// A local closure no national list carries.
		self::assertSame('2026-06-17', $service->rollTermEnd(date: new DateTimeImmutable('2026-06-16'))->format('Y-m-d'));

		// Bevrijdingsdag, which dossiq's own list calls a holiday and this
		// organisation works through.
		self::assertSame('2026-05-05', $service->rollTermEnd(date: new DateTimeImmutable('2026-05-05'))->format('Y-m-d'));
	}

	/**
	 * A Woo term of 28 calendar days from Friday 27 November 2026 ends on 25
	 * December, which the organisation closes, then a closed Saturday and a
	 * Sunday: the case deadline is Monday 28 December.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-case-type/spec.md
	 */
	public function testAWooTermEndingOnAHolidayRollsToTheMonday(): void {
		$calendars = new WorkingCalendarServiceFake(
			new WorkingCalendarFake('gemeente-amsterdam', ['2026-12-25', '2026-12-26'])
		);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturnCallback(
			function (string $class) use ($calendars): ?object {
				return match ($class) {
					TermTimerService::CALENDAR_SERVICE_CLASS => $calendars,
					TermTimerService::SLA_CALCULATOR_CLASS => $this->calculator,
					default => null,
				};
			}
		);
		$service = new TermTimerService(
			settingsService: $settings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			dates: $this->caseDates(),
			fallbackCalendar: new WorkingDayCalculator(),
		);

		$end = (new DateTimeImmutable('2026-11-27'))->modify('+28 days');

		self::assertSame(expected: '2026-12-25', actual: $end->format('Y-m-d'));
		self::assertSame(expected: '2026-12-28', actual: $service->rollTermEnd(date: $end)->format('Y-m-d'));
	}

	/**
	 * The calendar named on the term and the organisation reach the resolver,
	 * so a tenant with its own calendar is not silently given the national one.
	 *
	 * @return void
	 */
	public function testTheNamedCalendarAndOrganisationReachTheResolver(): void {
		$this->service()->rollTermEnd(
			date: new DateTimeImmutable('2027-03-29'),
			calendarSlug: 'gemeente-amsterdam',
			organisation: 'org-1'
		);

		self::assertSame(
			[['calendarSlug' => 'gemeente-amsterdam', 'organisation' => 'org-1']],
			$this->calendars->calls
		);
	}

	/**
	 * A term whose definition switches the roll off keeps the raw date, and
	 * the engine is never consulted.
	 *
	 * @return void
	 */
	public function testATermWithoutTheRollIsUnchanged(): void {
		$service = $this->service();
		$definitie = ['rollToWorkingDay' => false];

		self::assertFalse($this->ends()->rollEnabled(definitie: $definitie));
		self::assertSame(
			'2027-03-29',
			$service->rollTermEndFor(
				date: new DateTimeImmutable('2027-03-29'),
				definitie: $definitie
			)->format('Y-m-d')
		);
		self::assertSame([], $this->calculator->calls);
	}

	/**
	 * A definition that does not carry the flag still rolls: Awt art. 1
	 * applies by law, and the flag exists to switch it off.
	 *
	 * @return void
	 */
	public function testTheRollAppliesWhenTheDefinitionIsSilent(): void {
		$service = $this->service();

		self::assertTrue($this->ends()->rollEnabled(definitie: []));
		self::assertTrue($this->ends()->rollEnabled(definitie: ['rollToWorkingDay' => true]));
	}

	/**
	 * With OpenRegister absent the roll falls back to dossiq's own calendar
	 * and says so, rather than quietly leaving a statutory date on a Sunday.
	 *
	 * @return void
	 */
	public function testAnAbsentEngineFallsBackToTheLocalCalendarAndLogsIt(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('info')
			->with(
				self::stringContains('engine calendar unavailable'),
				self::callback(static fn (array $context): bool => $context['rolled'] === '2026-06-22')
			);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$service = new TermTimerService(
			settingsService: $settings,
			logger: $logger,
			dates: $this->caseDates(),
			fallbackCalendar: new WorkingDayCalculator(),
		);

		// 2026-06-21 is a Sunday; dossiq's own list moves it to the Monday.
		self::assertSame(
			'2026-06-22',
			$service->rollTermEnd(date: new DateTimeImmutable('2026-06-21'))->format('Y-m-d')
		);
	}

	/**
	 * A refusing calendar resolver is a degraded engine, not a crash: the
	 * fallback answers and the failure is logged.
	 *
	 * @return void
	 */
	public function testARefusingResolverDegradesToTheFallback(): void {
		$this->calendars->refuse = true;

		self::assertSame(
			'2026-12-28',
			$this->service()->rollTermEnd(date: new DateTimeImmutable('2026-12-26'))->format('Y-m-d')
		);
	}
}
