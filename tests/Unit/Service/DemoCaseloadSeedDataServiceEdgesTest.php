<?php

/**
 * DemoCaseloadSeedDataService edge-case unit tests
 *
 * A case type that is not installed, a case without a title, a case the store
 * refuses, an unknown priority, an unreadable processing deadline, a task the
 * engine refuses, and case-type and status-type rows without an identifier or
 * name.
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
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\DemoCaseloadGateway;
use OCA\Dossiq\Service\DemoCaseloadSeedDataService;
use OCA\Dossiq\Service\DemoSeedRun;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Stringable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

require_once __DIR__ . '/../../Support/function-shadows.php';

/**
 * Edge cases of DemoCaseloadSeedDataService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DemoCaseloadSeedDataService::class)]
#[UsesClass(\OCA\Dossiq\Service\DemoSeedRun::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class DemoCaseloadSeedDataServiceEdgesTest extends TestCase {

	/**
	 * The gateway mock.
	 *
	 * @var DemoCaseloadGateway&MockObject
	 */
	private DemoCaseloadGateway $gateway;

	/**
	 * The engine task gateway mock.
	 *
	 * @var EngineTaskGateway&MockObject
	 */
	private EngineTaskGateway $engineTask;

	/**
	 * Logged records: [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logged = [];

	/**
	 * The service under test.
	 *
	 * @var DemoCaseloadSeedDataService
	 */
	private DemoCaseloadSeedDataService $service;

	/**
	 * Set up the mocks and a recording logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gateway = $this->createMock(DemoCaseloadGateway::class);
		$this->engineTask = $this->createMock(EngineTaskGateway::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$logged = &$this->logged;
		$logger = new class ($logged) extends AbstractLogger {
			/**
			 * @param array $logged Where to record.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * @param mixed             $level   Level.
			 * @param string|Stringable $message Message.
			 * @param array             $context Context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->logged[] = [(string)$level, (string)$message, $context];
			}
		};

		$this->gateway->method('schemaIds')->willReturn(
			['register' => 'r', 'case' => 'c', 'caseType' => 'ct', 'statusType' => 'st']
		);
		$this->gateway->method('toArray')->willReturnCallback(static fn (mixed $o): array => (array)$o);
		$this->gateway->method('idOf')->willReturnCallback(static fn (object $o): string => (string)$o->id);

		$this->service = new DemoCaseloadSeedDataService(
			gateway: $this->gateway,
			engineTask: $this->engineTask,
			userSession: $session,
			logger: $logger,
		);
	}

	/**
	 * Build a stdClass row.
	 *
	 * @param array<string, mixed> $fields The fields.
	 *
	 * @return stdClass The row.
	 */
	private static function row(array $fields): stdClass {
		return (object)$fields;
	}

	/**
	 * The messages logged at one level.
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, array{0: string, 1: array}>
	 */
	private function messagesAt(string $level): array {
		$out = [];
		foreach ($this->logged as [$lvl, $msg, $ctx]) {
			if ($lvl === $level) {
				$out[] = [$msg, $ctx];
			}
		}

		return $out;
	}

	/**
	 * A dataset that is missing, unreadable or not JSON stops the seed before OpenRegister is asked for anything.
	 *
	 * @return void
	 */
	public function testAnUnusableDatasetStopsTheSeed(): void {
		$this->gateway->expects($this->never())->method('objectService');
		$isSeed = static fn (string $path): bool => str_ends_with($path, 'demo_caseload_seed_data.json');
		$failures = [];
		foreach ([
			['is_file', static fn (string $path): bool => $isSeed($path) === false && \is_file($path)],
			['file_get_contents', static fn (string $path): string|false => $isSeed($path) === true ? false : \file_get_contents($path)],
			['file_get_contents', static fn (string $path): string|false => $isSeed($path) === true ? '[1, 2' : \file_get_contents($path)],
		] as [$function, $impl]) {
			try {
				FunctionShadow::with($function, $impl, fn (): array => $this->service->seed(now: new DateTimeImmutable('2026-12-01')));
				$failures[] = 'seeded';
			} catch (RuntimeException $e) {
				$failures[] = preg_replace('/: .*$/', '', $e->getMessage());
				$this->assertStringEndsWith('demo_caseload_seed_data.json', $e->getMessage());
			}
		}

		$this->assertSame(
			[
				'The demo caseload dataset is missing',
				'The demo caseload dataset could not be read',
				'The demo caseload dataset is not valid JSON',
			],
			$failures
		);
	}

	/**
	 * A given file that does not exist stops the seed with a message naming it.
	 *
	 * @return void
	 */
	public function testAMissingGivenFileStopsTheSeedNamingIt(): void {
		$this->gateway->expects($this->never())->method('objectService');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo caseload dataset is missing: /nonexistent/dawo-cases.json');

		$this->service->seed(now: new DateTimeImmutable('2026-12-01'), file: '/nonexistent/dawo-cases.json');
	}

	/**
	 * With no case types installed, every shipped case is skipped with a warning
	 * naming it, and nothing is created.
	 *
	 * @return void
	 */
	public function testCasesOfAnUninstalledCaseTypeAreSkippedWithAWarning(): void {
		$objectService = new stdClass();
		$this->gateway->method('objectService')->willReturn($objectService);
		$this->gateway->method('asSystem')->willReturnCallback(
			static fn (object $objectService, callable $operation): mixed => $operation()
		);
		$this->gateway->method('findMany')->willReturn([]);
		$this->gateway->method('exists')->willReturn(false);
		$this->gateway->expects($this->never())->method('create');

		$result = $this->service->seed(new DateTimeImmutable('2026-09-02'));

		$this->assertSame(['cases' => 0, 'tasks' => 0, 'skipped' => 0], $result);

		$shipped = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/demo_caseload_seed_data.json'), true);
		$warnings = $this->messagesAt('warning');
		$this->assertCount(count($shipped['cases']), $warnings);
		$first = $shipped['cases'][0];
		$this->assertSame(
			[
				'Dossiq: Demo seed skipped a case whose case type is not installed',
				['case' => $first['title'], 'caseType' => $first['caseType']],
			],
			$warnings[0]
		);
		$this->assertSame([['Dossiq: Demo caseload seeded', $result]], $this->messagesAt('info'));
	}

	/**
	 * A custom seed through the private seeding path: untitled case ignored, a
	 * refused case counts nothing, an unknown priority falls back to normal, an
	 * unreadable processing deadline opens the case today, and a refused task
	 * is logged with the engine's reason. Rows without an identifier or name
	 * are left out of the lookups.
	 *
	 * @return void
	 */
	public function testRefusalsAndUnusableRowsThroughTheSeedingPath(): void {
		$this->gateway->method('findMany')->willReturnCallback(
			static fn (object $os, string $registerId, string $schemaId, array $filters): array => match ($schemaId) {
				'ct' => [
					self::row(['id' => 'ct-blank', 'identifier' => '']),
					self::row(['id' => 'ct-1', 'identifier' => 'grant', 'processingDeadline' => '']),
				],
				'st' => [
					self::row(['id' => 'st-blank', 'name' => '', 'caseType' => 'ct-1']),
					self::row(['id' => 'st-1', 'name' => 'Open', 'caseType' => 'ct-1']),
				],
				default => [],
			}
		);
		$this->gateway->method('exists')->willReturn(false);

		$created = [];
		$this->gateway->method('create')->willReturnCallback(
			static function (object $os, string $registerId, string $schemaId, array $data) use (&$created): string {
				$created[] = $data;
				return ($data['title'] === 'Refused') ? '' : 'case-1';
			}
		);
		$this->engineTask->expects($this->once())->method('mirrorImport')
			->with(
				[
					'title' => 'T',
					'description' => '',
					'case' => 'case-1',
					'assignee' => '',
					'status' => 'available',
					'priority' => 'normal',
				],
				'case-1',
				null
			)
			->willReturn('');
		$this->engineTask->method('lastError')->willReturn('terminal state');

		$now = new DateTimeImmutable('2026-09-02');
		$run = new DemoSeedRun(objectService: new stdClass(), now: $now);
		$seed = [
			'cases' => [
				['title' => ''],
				['title' => 'Refused', 'caseType' => 'grant', 'startInDays' => 0],
				[
					'title' => 'Kept',
					'caseType' => 'grant',
					'priority' => 'bogus',
					'status' => 'Open',
					'deadlineInDays' => 5,
					'tasks' => [['title' => 'T']],
				],
			],
		];

		$method = new ReflectionMethod(DemoCaseloadSeedDataService::class, 'seedWith');
		$result = $method->invoke($this->service, $seed, $run);

		$this->assertSame(['cases' => 1, 'tasks' => 0, 'skipped' => 0], $result);
		$this->assertSame(['grant' => ['id' => 'ct-1', 'processingDeadline' => '']], $run->caseTypes);
		$this->assertSame(['ct-1|Open' => 'st-1'], $run->statuses);
		$this->assertCount(2, $created);
		$this->assertSame('2026-09-02', $created[1]['startDate']);
		$this->assertSame('medium', $created[1]['impact']);
		$this->assertSame('medium', $created[1]['urgency']);
		$this->assertSame('st-1', $created[1]['status']);
		$this->assertSame(
			[
				[
					'Dossiq: Demo seed could not read a processing deadline, opening the case today',
					['case' => 'Kept', 'processingDeadline' => ''],
				],
				[
					'Dossiq: the engine refused a demo task',
					['case' => 'case-1', 'title' => 'T', 'reason' => 'terminal state'],
				],
			],
			$this->messagesAt('warning')
		);
	}
}
