<?php

/**
 * Dossiq KPI Aggregation Service Test
 *
 * 🔴 THE TEST THIS REPLACED COULD NOT FAIL. It mocked the database, asserted
 * that the returned array HAD the expected keys and that they were integers, and
 * had a case named "returns zero defaults on db error" that pinned the
 * zero-on-exception behaviour as correct. So it stayed green for the entire life
 * of a service that answered 0 for every metric on every PostgreSQL instance:
 * the SQL used MySQL's JSON_EXTRACT, every query threw, every catch returned 0.
 * A shape assertion cannot tell a working aggregation from a broken one.
 *
 * These tests assert NUMBERS, computed from a fake that behaves the way
 * OpenRegister's ObjectService actually behaves, including the part that bit:
 * `count()` reads the register/schema CONTEXT rather than the ids in its own
 * filters, and `findAll()` overwrites that context. The fake reproduces that,
 * so a service that forgets to set the context before counting fails here
 * instead of shipping zeros.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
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
 * @spec openspec/specs/dashboard/spec.md#REQ-DASH-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\KpiSources;
use OCA\Dossiq\Service\KpiAggregationService;
use OCA\Dossiq\Service\KpiOpenRegisterServices;
use OCA\Dossiq\Service\Queue\QueueFigures;
use OCA\Dossiq\Service\Term\DayCount;
use OCA\Dossiq\Service\Task\EngineTaskInbox;
use OCA\Dossiq\Service\Team\PrimaryTeamService;
use OCA\Dossiq\Service\Team\ReaderTeamCases;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Dashboard KPI aggregation.
 */
final class KpiAggregationServiceTest extends TestCase {
	/**
	 * The register and schema ids the fake instance uses.
	 *
	 * @var array<string, string>
	 */
	private const IDS = ['register' => '23', 'case' => '172', 'caseTask' => '173'];

	/**
	 * Today, as the service formats it.
	 *
	 * @var string
	 */
	private string $today;

	/**
	 * Set the clock the fixtures are written against.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->today = date('Y-m-d');
	}

	/**
	 * Every headline number is the one the register actually holds.
	 *
	 * @return void
	 */
	public function testComputesTheRealCounts(): void {
		$kpis = $this->service()->computeKpis('admin');

		$this->assertSame(16, $kpis['openCount'], 'openCount must count the non-final cases.');
		$this->assertSame(6, $kpis['overdueCount'], 'overdueCount must count open cases past their deadline.');
		$this->assertSame(23, $kpis['taskCount'], "taskCount must count the user's own open tasks.");
		$this->assertSame(2, $kpis['tasksDueToday'], 'tasksDueToday must count those due today.');
		$this->assertSame(1, $kpis['newToday'], 'newToday must count open cases started today.');
	}

	/**
	 * The My work tile reads the reader's own closed cases, this month and the
	 * month before it, with both month names.
	 *
	 * @return void
	 */
	public function testReportsTheReadersOwnClosedCasesThisAndLastMonth(): void {
		$kpis = $this->service()->computeKpis('admin');

		$this->assertSame(7, $kpis['myCompletedCount'], 'myCompletedCount must count this month for the reader.');
		$this->assertSame(5, $kpis['myCompletedLastMonth'], 'myCompletedLastMonth must count the month before.');
		$this->assertSame(
			date('F'),
			$kpis['thisMonthName'],
			'thisMonthName must name the current month.'
		);
		$this->assertSame(
			(new \DateTimeImmutable('first day of last month'))->format('F'),
			$kpis['lastMonthName'],
			'lastMonthName must name the month before, also in January.'
		);
	}

	/**
	 * 🔴 THE REGRESSION. A count issued after a read of ANOTHER schema must still
	 * count in its own schema.
	 *
	 * The service reads the closed cases and the open cases before it counts
	 * anything. `findAll()` leaves its register/schema on the shared
	 * ObjectService, and `count()` honours that context rather than its own
	 * filters, so a service that does not reset the context counts in the
	 * wrong schema and answers 0. Measured on the dev instance: 23 on its
	 * own, 0 straight after a findAll over cases.
	 *
	 * ⚠️ THE REGRESSION MOVED, IT DID NOT GO AWAY. It used to be asserted on
	 * `taskCount`, which the engine now answers and which never touches the
	 * shared object service. Every remaining count in this payload is a CASE
	 * count issued after the same two findAll reads, so the assertion moves
	 * there rather than being deleted with the task tile.
	 *
	 * @return void
	 */
	public function testCountsAreNotPoisonedByAnEarlierReadOfAnotherSchema(): void {
		$objectService = $this->objectService();
		$kpis = $this->service(objectService: $objectService)->computeKpis('admin');

		$this->assertSame(
			6,
			$kpis['overdueCount'],
			'overdueCount is counted after the case reads; without resetting the schema context it reads 0.'
		);
		$this->assertGreaterThan(
			0,
			$objectService->findAllCalls,
			'the fixture only proves anything if a findAll really did run first',
		);
	}

	/**
	 * The month's closed cases produce a mean duration and an SLA percentage.
	 *
	 * @return void
	 */
	public function testFoldsTheClosedCasesIntoDurationAndSla(): void {
		$kpis = $this->service()->computeKpis('admin');

		$this->assertSame(3, $kpis['completedCount'], 'completedCount counts the cases closed this month.');
		// 10, 20 and 6 days -> 12.0
		$this->assertSame(12.0, $kpis['avgProcessingDays'], 'avgProcessingDays is the mean of the closed durations.');
		// two of three met their deadline -> 67%
		$this->assertSame(67.0, $kpis['slaCompliance'], 'slaCompliance is the share that met its deadline.');
	}

	/**
	 * A case with no deadline is left out of the SLA figure rather than counted
	 * as a pass or a breach.
	 *
	 * @return void
	 */
	public function testCasesWithoutADeadlineAreExcludedFromSla(): void {
		$closed = [
			['startDate' => '2026-09-01', 'endDate' => '2026-09-05', 'deadline' => '2026-09-10'],
			['startDate' => '2026-09-01', 'endDate' => '2026-09-05'],
		];

		$kpis = $this->service(closedCases: $closed)->computeKpis('admin');

		$this->assertSame(
			100.0,
			$kpis['slaCompliance'],
			'the one case with a deadline met it, so the figure is 100 and not 50.'
		);
	}

	/**
	 * Nothing closed means no average and no percentage, not zero.
	 *
	 * Zero would read as "every case took no time" and "nothing met its
	 * deadline", which are claims the data does not support.
	 *
	 * @return void
	 */
	public function testNoClosedCasesReportsNullRatherThanZero(): void {
		$kpis = $this->service(closedCases: [])->computeKpis('admin');

		$this->assertNull($kpis['avgProcessingDays']);
		$this->assertNull($kpis['slaCompliance']);
		$this->assertSame(0, $kpis['completedCount']);
	}

	/**
	 * An unconfigured register yields the empty shape without touching
	 * OpenRegister.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterReturnsTheEmptyShape(): void {
		$kpis = $this->service(configured: false)->computeKpis('admin');

		$this->assertSame(0, $kpis['openCount']);
		$this->assertNull($kpis['avgProcessingDays']);
		$this->assertSame([], $kpis['statusBreakdown']);
		$this->assertSame(expected: 'the oldest case in the queue', actual: $kpis['queueOldestNote']);
	}

	/**
	 * The breakdowns group the open cases and lead with the largest.
	 *
	 * @return void
	 */
	public function testBreakdownsGroupAndSortTheOpenCases(): void {
		$kpis = $this->service()->computeKpis('admin');

		$this->assertSame(
			[['status' => 'in-behandeling', 'count' => 2], ['status' => 'ontvangen', 'count' => 1]],
			$kpis['statusBreakdown'],
			'the breakdown groups by status, most frequent first.'
		);
	}

	/**
	 * The queue figures count the reader's teams only, as the team queue list
	 * and its menu badge do; a reader in no team counts every case, as the list
	 * drops its team filter then.
	 *
	 * @return void
	 */
	public function testQueueFiguresCountTheReadersTeamsOnly(): void {
		$rows = [
			['caseType' => 'woo', 'assignee' => '', 'assignedGroup' => 'woo', 'startDate' => $this->today],
			['caseType' => 'woo', 'assignee' => '', 'assignedGroup' => 'vergunningen', 'startDate' => $this->today],
			['caseType' => 'woo', 'assignee' => '', 'assignedGroup' => 'handhaving', 'startDate' => $this->today],
			['caseType' => 'woo', 'assignee' => 'pieter', 'assignedGroup' => 'woo', 'startDate' => $this->today],
		];
		$teams = [['groupId' => 'woo', 'name' => 'Woo'], ['groupId' => 'vergunningen', 'name' => 'Vergunningen']];

		$kpis = $this->service(objectService: $this->objectService(openRows: $rows), teams: $teams)->computeKpis('pieter');
		$this->assertSame(2, $kpis['queueCount'], 'only the unassigned cases of the reader\'s two teams.');

		$kpis = $this->service(objectService: $this->objectService(openRows: $rows), teams: [])->computeKpis('pieter');
		$this->assertSame(3, $kpis['queueCount'], 'a reader in no team counts every unassigned case, as the list.');
	}//end testQueueFiguresCountTheReadersTeamsOnly()

	/**
	 * The queue figures count the open cases without a handler, and group every open case by type.
	 *
	 * @return void
	 */
	public function testQueueFiguresFoldTheUnassignedCases(): void {
		$today = new \DateTimeImmutable($this->today);
		$rows = [
			['caseType' => 'woo', 'assignee' => '', 'startDate' => $today->modify('-6 days')->format('Y-m-d'), 'deadline' => $today->modify('+4 days')->format('Y-m-d')],
			['caseType' => 'woo', 'assignee' => '', 'startDate' => $this->today, 'deadline' => $today->modify('+20 days')->format('Y-m-d')],
			['caseType' => 'woo', 'assignee' => 'pieter', 'startDate' => $today->modify('-30 days')->format('Y-m-d')],
			['caseType' => 'bezwaar', 'startDate' => $today->modify('-2 days')->format('Y-m-d'), 'deadline' => $this->today],
		];

		$kpis = $this->service(objectService: $this->objectService(openRows: $rows))->computeKpis('admin');

		$this->assertSame(3, $kpis['queueCount'], 'a case without a handler is in the queue.');
		$this->assertSame(1, $kpis['queueNewToday']);
		$this->assertSame(2, $kpis['queueDueSoon'], 'due today and due in four days fall in the coming week.');
		$this->assertSame(6, $kpis['queueOldestDays'], 'the oldest case IN the queue, not the oldest open case.');
		$this->assertSame(
			expected: 'Woo-verzoek, deadline in 4 days',
			actual: $kpis['queueOldestNote'],
			message: 'DqTeamQueue: the oldest case\'s type and the days to its deadline.'
		);
		$this->assertSame(
			[
				['caseType' => 'woo', 'title' => 'Woo-verzoek', 'open' => 3, 'waiting' => 2],
				['caseType' => 'bezwaar', 'title' => 'Bezwaar', 'open' => 1, 'waiting' => 1],
			],
			$kpis['queueByType'],
			'every open case counts per type under its title, the unassigned ones also as waiting.'
		);
	}

	/**
	 * Without a configured case type schema the queue names each type by its
	 * id: no case type rows are read, and the oldest-case note reads the id.
	 *
	 * @return void
	 */
	public function testQueueFiguresFallBackToTheTypeIdWithoutACaseTypeSchema(): void {
		$today = new \DateTimeImmutable($this->today);
		$rows = [
			['caseType' => 'woo', 'assignee' => '', 'startDate' => $today->modify('-6 days')->format('Y-m-d'), 'deadline' => $today->modify('+4 days')->format('Y-m-d')],
			['caseType' => 'bezwaar', 'assignee' => '', 'startDate' => $today->modify('-2 days')->format('Y-m-d'), 'deadline' => $this->today],
		];

		$objects = $this->objectService(openRows: $rows);
		$kpis = $this->service(objectService: $objects, caseTypeSchema: '')->computeKpis('admin');

		$this->assertNotContains('', $objects->schemasRead, 'no case type rows are read without a case type schema.');
		$this->assertNotContains('174', $objects->schemasRead);

		$this->assertSame(
			[
				['caseType' => 'woo', 'title' => 'woo', 'open' => 1, 'waiting' => 1],
				['caseType' => 'bezwaar', 'title' => 'bezwaar', 'open' => 1, 'waiting' => 1],
			],
			$kpis['queueByType'],
			'without a case type schema no titles are read, so every type keeps its id.'
		);
		$this->assertSame('woo, deadline in 4 days', $kpis['queueOldestNote']);
	}

	/**
	 * A failing count reports 0 for that metric and lets the rest through.
	 *
	 * This is the path the old implementation lived on permanently: every query
	 * threw and every catch returned 0. Reporting 0 is still the only sane answer
	 * for a single metric, but it must not take the whole payload down with it,
	 * and it is logged at WARNING now rather than debug.
	 *
	 * @return void
	 */
	public function testAFailingCountReportsZeroWithoutLosingTheRest(): void {
		$kpis = $this->service(objectService: $this->objectService(countThrows: true))->computeKpis('admin');

		$this->assertSame(0, $kpis['openCount'], 'a count that throws reports 0 for its own metric.');
		$this->assertSame(
			3,
			$kpis['completedCount'],
			'the metrics that fold ROWS are unaffected by a failing count.'
		);
	}

	/**
	 * A failing read reports an empty set rather than a partial one.
	 *
	 * @return void
	 */
	public function testAFailingReadReportsAnEmptySet(): void {
		$kpis = $this->service(objectService: $this->objectService(findAllThrows: true))->computeKpis('admin');

		$this->assertSame([], $kpis['statusBreakdown']);
		$this->assertSame(0, $kpis['completedCount']);
		$this->assertNull($kpis['avgProcessingDays']);
		$this->assertSame(16, $kpis['openCount'], 'counts still answer when the reads fail.');
	}

	/**
	 * With OpenRegister absent nothing is attempted and the empty shape comes
	 * back, rather than an error about a class the operator never mentioned.
	 *
	 * @return void
	 */
	public function testOpenRegisterAbsentYieldsTheEmptyShape(): void {
		$kpis = $this->service(openRegisterInstalled: false, engineTaskCounts: [0, 0])->computeKpis('admin');

		$this->assertSame(0, $kpis['openCount']);
		$this->assertSame(0, $kpis['taskCount']);
		$this->assertSame([], $kpis['typeBreakdown']);
		$this->assertNull($kpis['slaCompliance']);
	}

	/**
	 * Rows arriving as entities rather than arrays are read through whichever
	 * accessor they expose.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadThroughTheirAccessors(): void {
		$kpis = $this->service(objectService: $this->objectService(asEntities: true))->computeKpis('admin');

		$this->assertSame(3, $kpis['completedCount'], 'entity rows fold the same as array rows.');
		$this->assertSame(12.0, $kpis['avgProcessingDays']);
	}

	/**
	 * A case whose dates cannot be read is left out of the average instead of
	 * counting as zero days.
	 *
	 * @return void
	 */
	public function testUnreadableDatesAreExcludedFromTheAverage(): void {
		$closed = [
			['startDate' => '2026-09-01', 'endDate' => '2026-09-11', 'deadline' => '2026-09-30'],
			['startDate' => 'not-a-date', 'endDate' => 'also-not-a-date'],
			['startDate' => 'not-a-date', 'endDate' => '2026-09-05'],
			['startDate' => '2026-09-01', 'endDate' => 'not-a-date'],
			['endDate' => '2026-09-05'],
		];

		$kpis = $this->service(closedCases: $closed)->computeKpis('admin');

		$this->assertSame(
			10.0,
			$kpis['avgProcessingDays'],
			'only the one readable pair counts, so the mean is its own duration.'
		);
	}

	/**
	 * A case that ended before it started pulls the mean down by its days.
	 *
	 * The duration carries its sign, so a typo in one date shows in the figure
	 * instead of reading as an ordinary lead time.
	 *
	 * @return void
	 */
	public function testAnEndBeforeTheStartCountsAsNegativeDays(): void {
		$closed = [
			['startDate' => '2026-09-01', 'endDate' => '2026-09-21'],
			['startDate' => '2026-09-11', 'endDate' => '2026-09-01'],
		];

		$kpis = $this->service(closedCases: $closed)->computeKpis('admin');

		$this->assertSame(5.0, $kpis['avgProcessingDays'], '20 and -10 days average 5.');
	}

	/**
	 * A row that is neither an array nor a readable entity folds to nothing
	 * rather than crashing the whole payload.
	 *
	 * OpenRegister has returned scalars and bare objects from findAll at
	 * different times; a KPI service is not the place to discover that.
	 *
	 * @return void
	 */
	public function testUnreadableRowsAreSkippedRatherThanFatal(): void {
		$kpis = $this->service(objectService: $this->objectService(unreadableRows: true))->computeKpis('admin');

		$this->assertSame([], $kpis['statusBreakdown'], 'nothing readable means nothing to group.');
		$this->assertNull($kpis['avgProcessingDays']);
		$this->assertSame(3, $kpis['completedCount'], 'the rows are still counted, they just carry no fields.');
	}

	/**
	 * A case with no status is left out of the breakdown rather than grouped
	 * under an empty label.
	 *
	 * @return void
	 */
	public function testRowsWithNoValueAreLeftOutOfTheBreakdown(): void {
		$kpis = $this->service(objectService: $this->objectService(openRows: [
			['status' => 'ontvangen', 'caseType' => 'omgevingsvergunning'],
			['status' => '', 'caseType' => ''],
			['caseType' => 'subsidieaanvraag'],
		]))->computeKpis('admin');

		$this->assertSame(
			[['status' => 'ontvangen', 'count' => 1]],
			$kpis['statusBreakdown'],
			'an empty or missing status is not a group.'
		);
	}

	/**
	 * OpenRegister installed but unresolvable is reported as no data, not as a
	 * container error the operator cannot act on.
	 *
	 * @return void
	 */
	public function testAnUnresolvableObjectServiceIsHandled(): void {
		$kpis = $this->service(containerThrows: true)->computeKpis('admin');

		$this->assertSame(0, $kpis['openCount']);
		$this->assertSame([], $kpis['statusBreakdown']);
		$this->assertNull($kpis['avgProcessingDays']);
	}

	/**
	 * A results envelope that is not a list folds to nothing.
	 *
	 * OpenRegister returns either a bare list or a `{results: [...]}` envelope,
	 * and this service accepts both. Anything else is unusable, and reporting an
	 * empty metric is better than iterating a scalar.
	 *
	 * @return void
	 */
	public function testAMalformedResultsEnvelopeFoldsToNothing(): void {
		$kpis = $this->service(objectService: $this->objectService(malformedEnvelope: true))->computeKpis('admin');

		$this->assertSame([], $kpis['statusBreakdown']);
		$this->assertSame(0, $kpis['completedCount']);
		$this->assertNull($kpis['avgProcessingDays']);
	}

	/**
	 * Build the service against a fake ObjectService.
	 *
	 * @param object|null $objectService A prepared fake, or null to build one.
	 * @param array|null $closedCases Override the cases closed this month.
	 * @param boolean $configured Whether the register ids are set.
	 * @param boolean $openRegisterInstalled Whether OpenRegister is present.
	 * @param boolean $containerThrows Whether the container fails to resolve it.
	 * @param array{0: int, 1: int} $engineTaskCounts What the engine answers:
	 *                              [open tasks, open tasks due inside the window].
	 *
	 * @return KpiAggregationService The service under test.
	 */
	private function service(
		?object $objectService = null,
		?array $closedCases = null,
		bool $configured = true,
		bool $openRegisterInstalled = true,
		bool $containerThrows = false,
		array $engineTaskCounts = [23, 2],
		?array $teams = null,
		string $caseTypeSchema = '174',
	): KpiAggregationService {
		$objectService = ($objectService ?? $this->objectService(closedCases: $closedCases));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '', bool $lazy = false) use ($configured, $caseTypeSchema): string {
				if ($configured === false) {
					return $default;
				}

				return match ($key) {
					'register' => self::IDS['register'],
					'case_schema' => self::IDS['case'],
					'task_schema' => self::IDS['caseTask'],
					'case_type_schema' => $caseTypeSchema,
					default => $default,
				};
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($openRegisterInstalled);

		$container = $this->createMock(ContainerInterface::class);
		if ($containerThrows === true) {
			$container->method('get')->willThrowException(new \RuntimeException('not resolvable'));
		} else {
			$container->method('get')->willReturn($objectService);
		}

		// The tasks come from the ENGINE, not the register, so they are not
		// on the object-service fake at all. The window is the discriminator:
		// only the "due today" tile passes one, and a service that passed it
		// to both, or to neither, would answer the same number twice.
		$engineTasks = $this->getMockBuilder(EngineTaskInbox::class)
			->disableOriginalConstructor()
			->getMock();
		$engineTasks->method('countOpenForAssignee')->willReturnCallback(
			static function (string $actor, ?string $dueAfter = null, ?string $dueBefore = null) use ($engineTaskCounts): int {
				if ($dueAfter === null && $dueBefore === null) {
					return $engineTaskCounts[0];
				}

				return $engineTaskCounts[1];
			}
		);

		// The app catalogue: the month names are keys, so an identity
		// translator is the English reader's view.
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count, array $parameters = []): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $parameters);
			}
		);

		$teamCases = null;
		if ($teams !== null) {
			$teamService = $this->createMock(PrimaryTeamService::class);
			$teamService->method('teamsOf')->willReturn($teams);
			$users = $this->createMock(IUserManager::class);
			$users->method('get')->willReturn($this->createMock(IUser::class));
			$teamCases = new ReaderTeamCases(teams: $teamService, users: $users);
		}

		return new KpiAggregationService(
			appConfig: $appConfig,
			openRegister: new KpiOpenRegisterServices(
				appManager: $appManager,
				container: $container,
				logger: new NullLogger()
			),
			sources: new KpiSources(engineTasks: $engineTasks, queueFigures: new QueueFigures(dayCount: new DayCount(), teamCases: $teamCases)),
			l10n: $l10n,
			logger: new NullLogger(),
		);
	}

	/**
	 * A fake ObjectService that behaves like the real one, including the context
	 * rule that `count()` honours setRegister()/setSchema() over its own filters
	 * and that `findAll()` overwrites that context.
	 *
	 * @param array|null $closedCases Override the cases closed this month.
	 * @param boolean $countThrows Make every count() raise, as the old SQL did.
	 * @param boolean $findAllThrows Make every findAll() raise.
	 * @param boolean $asEntities Return rows as entities rather than arrays.
	 * @param boolean $unreadableRows Return rows with no readable accessor.
	 * @param array|null $openRows Override the open cases.
	 * @param boolean $malformedEnvelope Return an envelope whose results is not a list.
	 *
	 * @return object The fake.
	 */
	private function objectService(
		?array $closedCases = null,
		bool $countThrows = false,
		bool $findAllThrows = false,
		bool $asEntities = false,
		bool $unreadableRows = false,
		?array $openRows = null,
		bool $malformedEnvelope = false,
	): object {
		$closed = ($closedCases ?? [
			['startDate' => '2026-09-01', 'endDate' => '2026-09-11', 'deadline' => '2026-09-12'],
			['startDate' => '2026-09-01', 'endDate' => '2026-09-21', 'deadline' => '2026-09-30'],
			['startDate' => '2026-09-01', 'endDate' => '2026-09-07', 'deadline' => '2026-09-05'],
		]);

		$open = ($openRows ?? [
			['status' => 'ontvangen', 'caseType' => 'omgevingsvergunning'],
			['status' => 'in-behandeling', 'caseType' => 'omgevingsvergunning'],
			['status' => 'in-behandeling', 'caseType' => 'subsidieaanvraag'],
		]);

		return new class($closed, $open, $this->today, $countThrows, $findAllThrows, $asEntities, $unreadableRows, $malformedEnvelope) {
			/**
			 * How many times findAll ran, so a test can prove the ordering it claims.
			 *
			 * @var int
			 */
			public int $findAllCalls = 0;

			/**
			 * Every schema findAll was asked for, in order.
			 *
			 * @var array<int, string>
			 */
			public array $schemasRead = [];

			/**
			 * The register the context currently points at.
			 *
			 * @var string
			 */
			private string $register = '';

			/**
			 * The schema the context currently points at.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array $closed The closed cases.
			 * @param array $open The open cases.
			 * @param string $today Today, as Y-m-d.
			 */
			public function __construct(
				private array $closed,
				private array $open,
				private string $today,
				private bool $countThrows = false,
				private bool $findAllThrows = false,
				private bool $asEntities = false,
				private bool $unreadableRows = false,
				private bool $malformedEnvelope = false,
			) {
			}

			/**
			 * @param string $register The register id.
			 *
			 * @return static This instance.
			 */
			public function setRegister(string $register): static {
				$this->register = $register;
				return $this;
			}

			/**
			 * @param string $schema The schema id.
			 *
			 * @return static This instance.
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * Count within the CONTEXT, exactly as OpenRegister does. The schema in
			 * the filters is deliberately ignored: that is the behaviour that made
			 * a real service answer 0.
			 *
			 * @param array $config The find configuration.
			 *
			 * @return int The count.
			 */
			public function count(array $config = []): int {
				if ($this->countThrows === true) {
					throw new \RuntimeException('SQLSTATE[42883]: undefined function');
				}

				$f = ($config['filters'] ?? []);

				if ($this->schema === '172') {
					if (isset($f['deadline']) === true) {
						return 6;
					}

					if (($f['startDate'] ?? null) === $this->today) {
						return 1;
					}

					// The reader's own closed cases: this month and last differ,
					// so a service that sent one range for both answers the same
					// number twice.
					if (isset($f['assignee'], $f['endDate']) === true) {
						return ((string)$f['endDate']['gte'] === date('Y-m-01')) ? 7 : 5;
					}

					return 16;
				}

				if ($this->schema === '173') {
					if (isset($f['dueDate']) === true) {
						return 2;
					}

					return 23;
				}

				return 0;
			}

			/**
			 * Read rows, and set the context as a side effect the way the real
			 * service does.
			 *
			 * @param array $config The find configuration.
			 *
			 * @return array The results envelope.
			 */
			public function findAll(array $config = []): array {
				if ($this->findAllThrows === true) {
					throw new \RuntimeException('SQLSTATE[42883]: undefined function');
				}

				$this->findAllCalls++;
				$f = ($config['filters'] ?? []);
				$this->register = (string)($f['register'] ?? '');
				$this->schema = (string)($f['schema'] ?? '');
				$this->schemasRead[] = $this->schema;

				$rows = $this->open;
				if (isset($f['endDate']) === true) {
					$rows = $this->closed;
				}

				if ($this->schema === '174') {
					$rows = [['id' => 'woo', 'title' => 'Woo-verzoek'], ['@self' => ['id' => 'bezwaar'], 'title' => 'Bezwaar'], ['title' => 'No id']];
				}

				if ($this->malformedEnvelope === true) {
					return ['results' => 'not-a-list'];
				}

				if ($this->unreadableRows === true) {
					// A scalar and an object exposing neither accessor: both must
					// fold to nothing rather than fatal.
					return ['results' => array_map(
						static fn (int $i): mixed => (($i % 2) === 0) ? 'not-a-row' : new \stdClass(),
						range(1, count($rows))
					)];
				}

				if ($this->asEntities === true) {
					$i = 0;
					$rows = array_map(
						static function (array $row) use (&$i): object {
							$i++;
							// Alternate the two accessors OpenRegister entities
							// expose, so both branches of toArray() are exercised.
							if (($i % 2) === 0) {
								return new class($row) {
									/**
									 * @param array $row The row data.
									 */
									public function __construct(private array $row) {
									}

									/**
									 * @return array The object data.
									 */
									public function getObject(): array {
										return $this->row;
									}
								};
							}

							return new class($row) {
								/**
								 * @param array $row The row data.
								 */
								public function __construct(private array $row) {
								}

								/**
								 * @return array The object data.
								 */
								public function jsonSerialize(): array {
									return $this->row;
								}
							};
						},
						$rows
					);
				}

				return ['results' => $rows];
			}
		};
	}
	/**
	 * The KPI contract answers every key in one order: the queue figures first.
	 *
	 * @return void
	 */
	public function testTheKpisAnswerEveryKeyInOrder(): void {
		$keys = array_keys($this->service()->computeKpis('admin'));
		$tail = [
			'queueOldestNote', 'openCount', 'newToday', 'overdueCount', 'completedCount',
			'myCompletedCount', 'myCompletedLastMonth', 'thisMonthName', 'lastMonthName',
			'taskCount', 'tasksDueToday', 'statusBreakdown', 'typeBreakdown', 'avgProcessingDays', 'slaCompliance',
		];
		$this->assertSame($tail, array_slice($keys, -count($tail)));
		$this->assertContains('queueOldestType', array_slice($keys, 0, -count($tail)));
	}
}
