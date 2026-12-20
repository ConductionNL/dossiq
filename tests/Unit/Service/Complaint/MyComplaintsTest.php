<?php

/**
 * Tests for the "My complaints" dashboard tile's data.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use DateTimeImmutable;
use OCA\Dossiq\Service\Complaint\MyComplaintRows;
use OCA\Dossiq\Service\Complaint\MyComplaints;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The reader's open complaints: counts, rows, working days and availability.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */
class MyComplaintsTest extends TestCase {

	/**
	 * Counts open, late and due within five working days, late first.
	 *
	 * @return void
	 */
	public function testRowsCountLateAndDueSoonInWorkingDays(): void {
		$today = new DateTimeImmutable('2026-12-08');
		$built = (new MyComplaintRows())->build(
			cases: [
				$this->complaint(id: 'c-on-time', deadline: '2026-12-31'),
				$this->complaint(id: 'c-due-soon', deadline: '2026-12-14'),
				$this->complaint(id: 'c-late', deadline: '2026-12-03'),
				$this->complaint(id: 'c-none', deadline: ''),
				$this->complaint(id: 'c-today', deadline: '2026-12-08'),
			],
			today: $today,
			workingDays: $this->mondayToFriday()
		);

		$this->assertSame(expected: 5, actual: $built['open']);
		$this->assertSame(expected: 1, actual: $built['late']);
		$this->assertSame(expected: 2, actual: $built['dueSoon']);
		$this->assertSame(
			expected: ['c-late', 'c-today', 'c-due-soon', 'c-on-time', 'c-none'],
			actual: array_column($built['items'], 'id')
		);

		$byId = array_column($built['items'], null, 'id');
		$this->assertSame(expected: -3, actual: $byId['c-late']['workingDaysLeft']);
		$this->assertSame(expected: 'late', actual: $byId['c-late']['state']);
		$this->assertSame(expected: 0, actual: $byId['c-today']['workingDaysLeft']);
		// Tuesday 8 to Monday 14 December is four working days: a calendar count would say six.
		$this->assertSame(expected: 4, actual: $byId['c-due-soon']['workingDaysLeft']);
		$this->assertSame(expected: 'dueSoon', actual: $byId['c-due-soon']['state']);
		$this->assertSame(expected: 'onTime', actual: $byId['c-on-time']['state']);
		$this->assertSame(expected: 'noDeadline', actual: $byId['c-none']['state']);
		$this->assertNull(actual: $byId['c-none']['workingDaysLeft']);
		$this->assertSame(expected: 'Wachttijd balie', actual: $byId['c-late']['category']);
		$this->assertSame(expected: ['CaseDetail', 'c-late'], actual: [$byId['c-late']['routeName'], $byId['c-late']['routeId']]);
	}//end testRowsCountLateAndDueSoonInWorkingDays()

	/**
	 * Six working days left is not due soon; a calendar that does not answer claims no urgency.
	 *
	 * @return void
	 */
	public function testDueSoonEndsAtFiveWorkingDaysAndAnUnansweredCalendarStaysOnTime(): void {
		$today = new DateTimeImmutable('2026-12-08');
		$six = (new MyComplaintRows())->build(
			cases: [$this->complaint(id: 'c', deadline: '2026-12-16')],
			today: $today,
			workingDays: $this->mondayToFriday()
		);
		$this->assertSame(expected: [6, 'onTime'], actual: [$six['items'][0]['workingDaysLeft'], $six['items'][0]['state']]);

		$silent = (new MyComplaintRows())->build(
			cases: [$this->complaint(id: 'a', deadline: '2026-12-09'), $this->complaint(id: 'b', deadline: '2026-12-01')],
			today: $today,
			workingDays: static fn (DateTimeImmutable $from, DateTimeImmutable $to): ?int => null
		);
		$this->assertSame(expected: ['late', 'onTime'], actual: array_column($silent['items'], 'state'));
		$this->assertSame(expected: [1, 0], actual: [$silent['late'], $silent['dueSoon']]);
	}//end testDueSoonEndsAtFiveWorkingDaysAndAnUnansweredCalendarStaysOnTime()

	/**
	 * The service reads the reader's open complaint cases and words the deadline.
	 *
	 * @return void
	 */
	public function testTheServiceReadsTheReadersOpenComplaints(): void {
		$store = new class([$this->complaint(id: 'c-late', deadline: '2026-12-07'), $this->complaint(id: 'c-soon', deadline: '2026-12-09')]) {
			/**
			 * The queries asked.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param list<array<string, mixed>> $cases The complaint cases.
			 */
			public function __construct(private array $cases) {
			}

			/**
			 * Answers the case type search with one case type and the case search with the cases.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				if ($query['@self']['schema'] === 3) {
					return [['id' => 'ct-1', 'identifier' => 'klacht-behandeling']];
				}

				return $this->cases;
			}
		};

		$answer = $this->service(store: $store, calendar: $this->calendar())->forReader(userId: 'j.jansen', today: new DateTimeImmutable('2026-12-08'));

		$this->assertTrue(condition: $answer['available']);
		$this->assertSame(expected: [2, 1, 1], actual: [$answer['open'], $answer['late'], $answer['dueSoon']]);
		$this->assertSame(expected: '1 working day late', actual: $answer['items'][0]['deadlineNote']);
		$this->assertSame(expected: '1 working day left', actual: $answer['items'][1]['deadlineNote']);

		$caseQuery = $store->queries[1];
		$this->assertSame(expected: 'klacht-behandeling', actual: $caseQuery['caseTypeIdentifier']);
		$this->assertSame(expected: 'j.jansen', actual: $caseQuery['assignee']);
		$this->assertFalse(condition: $caseQuery['isFinalStatus']);
		$this->assertFalse(condition: $caseQuery['isDraft']);
		$this->assertSame(expected: 2, actual: $caseQuery['@self']['schema']);
	}//end testTheServiceReadsTheReadersOpenComplaints()

	/**
	 * Without the complaint case type the tile is not available; without complaints it is, and empty.
	 *
	 * @return void
	 */
	public function testAvailabilityFollowsTheComplaintCaseType(): void {
		$none = new class() {
			/**
			 * Answers nothing.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> No rows.
			 */
			public function searchObjects(array $query): array {
				return [];
			}
		};
		$this->assertSame(
			expected: ['available' => false],
			actual: $this->service(store: $none, calendar: $this->calendar())->forReader(userId: 'u', today: new DateTimeImmutable('2026-12-08'))
		);

		$typeOnly = new class() {
			/**
			 * Answers the case type, and no cases.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				if ($query['@self']['schema'] === 3) {
					return [['id' => 'ct-1']];
				}

				return [];
			}
		};
		$answer = $this->service(store: $typeOnly, calendar: $this->calendar())->forReader(userId: 'u', today: new DateTimeImmutable('2026-12-08'));
		$this->assertSame(expected: ['available' => true, 'open' => 0, 'late' => 0, 'dueSoon' => 0, 'items' => []], actual: $answer);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$unset = new MyComplaints(settingsService: $settings, l10n: $this->l10n(), calendar: $this->calendar());
		$this->assertSame(expected: ['available' => false], actual: $unset->forReader(userId: 'u', today: new DateTimeImmutable('2026-12-08')));
	}//end testAvailabilityFollowsTheComplaintCaseType()

	/**
	 * Without the object service, or with any of the three settings empty, the tile is not available.
	 *
	 * @return void
	 */
	public function testEachMissingSettingMakesTheTileUnavailable(): void {
		$configured = ['register' => '1', 'case_schema' => '2', 'case_type_schema' => '3'];
		$store = new class() {
			/**
			 * Answers one case type for every query.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				return [['id' => 'ct-1', 'identifier' => 'klacht-behandeling']];
			}
		};
		$variants = [[null, $configured]];
		foreach (array_keys($configured) as $key) {
			$variants[] = [$store, array_merge($configured, [$key => ''])];
		}

		foreach ($variants as [$objectService, $config]) {
			$settings = $this->createMock(originalClassName: SettingsService::class);
			$settings->method('getObjectService')->willReturn($objectService);
			$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => $config[$key]);
			$service = new MyComplaints(settingsService: $settings, l10n: $this->l10n(), calendar: $this->calendar());

			$this->assertSame(expected: ['available' => false], actual: $service->forReader(userId: 'u', today: new DateTimeImmutable('2026-12-08')));
		}
	}//end testEachMissingSettingMakesTheTileUnavailable()

	/**
	 * A complaint case.
	 *
	 * @param string $id       The id.
	 * @param string $deadline The deadline, Y-m-d or ''.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function complaint(string $id, string $deadline): array {
		return [
			'id' => $id,
			'identifier' => 'KL-'.$id,
			'title' => 'Klacht '.$id,
			'deadline' => $deadline,
			'properties' => [['name' => 'klachtCategorie', 'value' => 'Wachttijd balie']],
		];
	}//end complaint()

	/**
	 * Counts working days Monday to Friday, the first day not counted.
	 *
	 * @return \Closure The counter.
	 */
	private function mondayToFriday(): \Closure {
		return static function (DateTimeImmutable $from, DateTimeImmutable $to): int {
			$count = 0;
			for ($day = $from->modify('+1 day'); $day <= $to; $day = $day->modify('+1 day')) {
				if ((int)$day->format('N') <= 5) {
					$count++;
				}
			}

			return $count;
		};
	}//end mondayToFriday()

	/**
	 * A calendar that counts Monday to Friday.
	 *
	 * @return WorkingDayRoll The calendar.
	 */
	private function calendar(): WorkingDayRoll {
		$counter = $this->mondayToFriday();
		$calendar = $this->createMock(originalClassName: WorkingDayRoll::class);
		$calendar->method('daysBetween')->willReturnCallback(
			static fn (DateTimeImmutable $from, DateTimeImmutable $to, string $mode): ?int => [null, $counter($from, $to)][(int)($mode === WorkingDayRoll::MODE_WORKING_DAYS)]
		);

		return $calendar;
	}//end calendar()

	/**
	 * The service over a store.
	 *
	 * @param object         $store    The object service.
	 * @param WorkingDayRoll $calendar The calendar.
	 *
	 * @return MyComplaints The service.
	 */
	private function service(object $store, WorkingDayRoll $calendar): MyComplaints {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => [
			'register' => '1',
			'case_schema' => '2',
			'case_type_schema' => '3',
		][$key] ?? $default);

		return new MyComplaints(settingsService: $settings, l10n: $this->l10n(), calendar: $calendar);
	}//end service()

	/**
	 * An IL10N that fills %n and %s.
	 *
	 * @return IL10N The translator.
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return str_replace('%n', (string)$count, $text);
			}
		);

		return $l10n;
	}//end l10n()
	/**
	 * The deadline note without a working-day count says "Late" for a late row
	 * and nothing for one on time; a row due today says it ends today.
	 *
	 * @return void
	 */
	public function testTheDeadlineNoteWithoutACountAndOnTheDay(): void {
		$cases = [
			$this->complaint(id: 'c-past', deadline: '2026-12-01'),
			$this->complaint(id: 'c-future', deadline: '2026-12-20'),
			$this->complaint(id: 'c-today', deadline: '2026-12-08'),
		];
		$store = new class($cases) {
			/**
			 * Constructor.
			 *
			 * @param list<array<string, mixed>> $cases The complaint cases.
			 */
			public function __construct(private array $cases) {
			}

			/**
			 * Answers the case type search with one case type and the case search with the cases.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				if ($query['@self']['schema'] === 3) {
					return [['id' => 'ct-1']];
				}

				return $this->cases;
			}
		};
		$today = new DateTimeImmutable('2026-12-08');

		$silentCalendar = $this->createMock(originalClassName: WorkingDayRoll::class);
		$silentCalendar->method('daysBetween')->willReturn(null);
		$silent = array_column(
			$this->service(store: $store, calendar: $silentCalendar)->forReader(userId: 'u', today: $today)['items'],
			null,
			'id'
		);
		$this->assertSame(expected: 'Late', actual: $silent['c-past']['deadlineNote']);
		$this->assertSame(expected: '', actual: $silent['c-future']['deadlineNote']);

		$counted = array_column(
			$this->service(store: $store, calendar: $this->calendar())->forReader(userId: 'u', today: $today)['items'],
			null,
			'id'
		);
		$this->assertSame(expected: 'Ends today', actual: $counted['c-today']['deadlineNote']);
	}//end testTheDeadlineNoteWithoutACountAndOnTheDay()
}//end class
