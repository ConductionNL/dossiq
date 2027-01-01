<?php

/**
 * The silence sweep reads no case when nothing opted in, and stays inside its budget when something did.
 *
 * On an instance with about twenty thousand cases and no opted-in case type,
 * the sweep held cron for hours. These tests pin the shape of the reads: one
 * case type read and nothing else when none opted in, only the opted-in types'
 * cases otherwise, in batches, and a stop with a resume point when the case or
 * time budget runs out.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-status-machinery/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\AutoCloseOnSilenceJob;
use OCA\Dossiq\BackgroundJob\SilenceSweepCursor;
use OCA\Dossiq\Service\Lifecycle\SilenceCloseService;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Reads, batches and budget of the silence sweep.
 *
 * @spec openspec/specs/case-status-machinery/spec.md
 */
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\BackgroundJob\AutoCloseOnSilenceJob::class)]
#[CoversClass(\OCA\Dossiq\BackgroundJob\SilenceSweepCursor::class)]
#[CoversClass(\OCA\Dossiq\BackgroundJob\OpenCaseSweep::class)]
class AutoCloseOnSilenceBudgetTest extends TestCase {

	/**
	 * App config as the job wrote it.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The ids the silence service was asked to decide.
	 *
	 * @var list<string>
	 */
	private array $decided = [];

	/**
	 * What decide() answers per case id, `none` when not listed.
	 *
	 * @var array<string, string>
	 */
	private array $actions = [];

	/**
	 * Reset the world.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = ['register' => 'dossiq', 'case_schema' => 'case', 'case_type_schema' => 'casetype'];
		$this->decided = [];
		$this->actions = [];
	}//end setUp()

	/**
	 * Settings over $this->config.
	 *
	 * @param object $store The object service.
	 *
	 * @return SettingsService
	 */
	private function settings(object $store): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => ($this->config[$key] ?? ''));
		$settings->method('setConfigValue')->willReturnCallback(
			function (string $key, string $value): void {
				$this->config[$key] = $value;
			}
		);

		return $settings;
	}//end settings()

	/**
	 * Run one sweep.
	 *
	 * @param SweepCaseStore $store The store.
	 * @param list<int>      $times What the clock answers, one value per call, the last repeated.
	 *
	 * @return void
	 */
	private function runSweep(SweepCaseStore $store, array $times = [1000000]): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(
			static function () use (&$times): int {
				return (count($times) > 1) ? (int)array_shift($times) : (int)$times[0];
			}
		);

		$silence = $this->createMock(SilenceCloseService::class);
		$silence->method('decide')->willReturnCallback(
			function (array $case): array {
				$id = (string)($case['id'] ?? '');
				$this->decided[] = $id;
				return ['action' => ($this->actions[$id] ?? 'none'), 'closesOn' => '2026-12-31'];
			}
		);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		$job = new AutoCloseOnSilenceJob(
			$time,
			$silence,
			$this->settings(store: $store),
			$apps,
			$this->createMock(LoggerInterface::class),
			$this->createMock(BackgroundServiceAccount::class)
		);
		(new ReflectionMethod($job, 'sweep'))->invoke($job);
	}//end runSweep()

	/**
	 * No case type opted in: one case type read, no case read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testNoOptedInTypeReadsNoCase(): void {
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => false], ['id' => 'ct-b']], cases: ['ct-a' => 5000]);

		$this->runSweep(store: $store);

		$this->assertSame(expected: ['casetype'], actual: array_column($store->calls, 'schema'));
		$this->assertSame(expected: [], actual: $this->decided);
		$this->assertArrayNotHasKey(key: SilenceSweepCursor::KEY_DONE_AT, array: $this->config);
	}//end testNoOptedInTypeReadsNoCase()

	/**
	 * Without a case type schema nothing can opt in, so nothing is read at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testNoCaseTypeSchemaReadsNothing(): void {
		unset($this->config['case_type_schema']);
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => true]], cases: ['ct-a' => 10]);

		$this->runSweep(store: $store);

		$this->assertSame(expected: [], actual: $store->calls);
	}//end testNoCaseTypeSchemaReadsNothing()

	/**
	 * Only the opted-in type's open cases are read, in batches, and a full pass is recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testOnlyTheOptedInTypeIsReadInBatches(): void {
		$store = new SweepCaseStore(
			types: [['id' => 'ct-a', 'autoCloseOnSilence' => true], ['id' => 'ct-b', 'autoCloseOnSilence' => false]],
			cases: ['ct-a' => 250, 'ct-b' => 900]
		);

		$this->runSweep(store: $store);

		$caseReads = array_values(array_filter($store->calls, static fn (array $c): bool => $c['schema'] === 'case'));
		$this->assertCount(expectedCount: 3, haystack: $caseReads);
		foreach ($caseReads as $read) {
			$this->assertSame(expected: 'ct-a', actual: $read['filters']['caseType']);
			$this->assertSame(expected: 0, actual: $read['filters']['isFinalStatus']);
			$this->assertSame(expected: 0, actual: $read['filters']['isDraft']);
			$this->assertSame(expected: 100, actual: $read['filters']['_limit'], message: 'every read is one bounded batch');
		}

		$this->assertSame(expected: [0, 100, 200], actual: array_map(static fn (array $c): int => (int)($c['filters']['_offset'] ?? 0), $caseReads));
		$this->assertCount(expectedCount: 250, haystack: $this->decided);
		$this->assertSame(expected: '1000000', actual: $this->config[SilenceSweepCursor::KEY_DONE_AT]);
		$this->assertSame(expected: '', actual: $this->config[SilenceSweepCursor::KEY_CURSOR]);
	}//end testOnlyTheOptedInTypeIsReadInBatches()

	/**
	 * A closed case leaves the open set, so the next batch's offset does not count it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testClosedCasesDoNotMoveTheOffset(): void {
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => true]], cases: ['ct-a' => 150]);
		$this->actions = ['ct-a-0' => 'close', 'ct-a-1' => 'close'];

		$this->runSweep(store: $store);

		$offsets = array_map(static fn (array $c): int => (int)($c['filters']['_offset'] ?? 0), array_slice($store->calls, 1));
		$this->assertSame(expected: [0, 98], actual: $offsets);
	}//end testClosedCasesDoNotMoveTheOffset()

	/**
	 * A large set stops at the case budget, leaves a resume point, and the next run continues there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testTheCaseBudgetStopsAndTheNextRunContinues(): void {
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => true]], cases: ['ct-a' => 20000]);

		$this->runSweep(store: $store);

		$this->assertCount(expectedCount: 1000, haystack: $this->decided, message: 'one run evaluates at most its budget');
		$this->assertLessThanOrEqual(100, actual: max(array_map(static fn (array $c): int => (int)($c['filters']['_limit'] ?? 0), array_slice($store->calls, 1))));
		$this->assertSame(expected: ['type' => 'ct-a', 'offset' => 1000], actual: json_decode($this->config[SilenceSweepCursor::KEY_CURSOR], true));
		$this->assertArrayNotHasKey(key: SilenceSweepCursor::KEY_DONE_AT, array: $this->config);

		$this->decided = [];
		$store->calls = [];
		$this->runSweep(store: $store);

		$this->assertSame(expected: 1000, actual: $store->calls[1]['filters']['_offset']);
		$this->assertSame(expected: 'ct-a-1000', actual: $this->decided[0]);
	}//end testTheCaseBudgetStopsAndTheNextRunContinues()

	/**
	 * The time budget stops the run after the batch in which it ran out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testTheTimeBudgetIsHonoured(): void {
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => true]], cases: ['ct-a' => 900]);

		// The start, the first budget check, then past the deadline.
		$this->runSweep(store: $store, times: [1000000, 1000000, 1000301]);

		$this->assertCount(expectedCount: 100, haystack: $this->decided);
		$this->assertSame(expected: ['type' => 'ct-a', 'offset' => 100], actual: json_decode($this->config[SilenceSweepCursor::KEY_CURSOR], true));
	}//end testTheTimeBudgetIsHonoured()

	/**
	 * A finished pass is not repeated within a day.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function testAFinishedPassWaitsADay(): void {
		$this->config[SilenceSweepCursor::KEY_DONE_AT] = '990000';
		$store = new SweepCaseStore(types: [['id' => 'ct-a', 'autoCloseOnSilence' => true]], cases: ['ct-a' => 10]);

		$this->runSweep(store: $store);

		$this->assertSame(expected: ['casetype'], actual: array_column($store->calls, 'schema'));
		$this->assertSame(expected: [], actual: $this->decided);
	}//end testAFinishedPassWaitsADay()
}//end class

/**
 * A store with case types and a synthetic number of open cases per type, paged by `_limit` / `_offset`.
 */
class SweepCaseStore {

	/**
	 * The searches made: schema and filters.
	 *
	 * @var list<array{schema: string, filters: array<string, mixed>}>
	 */
	public array $calls = [];

	/**
	 * Constructor.
	 *
	 * @param list<array<string, mixed>> $types The case type rows.
	 * @param array<string, int>         $cases How many open cases each type has.
	 */
	public function __construct(private readonly array $types, private readonly array $cases) {
	}

	/**
	 * Search by slug.
	 *
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $filters  The filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
		$this->calls[] = ['schema' => $schema, 'filters' => $filters];
		if ($schema === 'casetype') {
			return $this->types;
		}

		$type = (string)($filters['caseType'] ?? '');
		$total = ($this->cases[$type] ?? 0);
		$offset = (int)($filters['_offset'] ?? 0);
		$end = min($total, $offset + (int)($filters['_limit'] ?? $total));
		$rows = [];
		for ($i = $offset; $i < $end; $i++) {
			$rows[] = ['id' => $type.'-'.$i, 'caseType' => $type];
		}

		return $rows;
	}
}//end class
