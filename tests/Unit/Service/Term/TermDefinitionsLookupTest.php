<?php

/**
 * Which term definitions are in force for a case type, and the planned clock
 * a service norm gives.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermDefinitionReadings;
use OCA\Dossiq\Service\Term\TermDefinitions;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The lookup reads the configured register, keeps only definitions valid
 * today, newest first, and degrades to nothing when it cannot read.
 *
 * Validity dates are far in the past or future, so no test depends on today.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Term\TermDefinitions::class)]
#[CoversClass(\OCA\Dossiq\Service\Term\TermDefinitionReadings::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class TermDefinitionsLookupTest extends TestCase {

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the logger before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Definitions over an object service answering the given rows (or failing).
	 *
	 * @param object|null         $objectService The object service, null when OpenRegister has none.
	 * @param array<string,string> $config       Config values by key.
	 * @param WorkingDayRoll|null $roll          The working-day roll.
	 * @param bool                $keepsReads    Keep definitions for the request, as a web request does.
	 *
	 * @return TermDefinitions The subject.
	 */
	private function definitions(?object $objectService, array $config=['register' => '4', 'termijn_definitie_schema' => '9'], ?WorkingDayRoll $roll=null, bool $keepsReads=false): TermDefinitions {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new TermDefinitions(settingsService: $settings, logger: $this->logger, roll: $roll, keepsReads: $keepsReads);
	}//end definitions()

	/**
	 * An object service that records its queries and answers fixed rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return object The service.
	 */
	private function answering(array $rows): object {
		return new class($rows) {
			/**
			 * The queries received.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * @param array<int, array<string, mixed>> $rows The rows.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->queries[] = $query;
				return $this->rows;
			}
		};
	}//end answering()

	/**
	 * The search goes to the configured register and schema, filtered on the case type.
	 *
	 * @return void
	 */
	public function testTheLookupQueriesTheConfiguredSchemaForTheCaseType(): void {
		$service = $this->answering([]);

		$this->assertSame([], $this->definitions(objectService: $service)->allActiveFor(caseType: 'ct-1'));
		$this->assertSame([['caseType' => 'ct-1', '@self' => ['register' => 4, 'schema' => 9]]], $service->queries);
	}//end testTheLookupQueriesTheConfiguredSchemaForTheCaseType()

	/**
	 * Without the object service, the register or the schema nothing is searched.
	 *
	 * @return void
	 */
	public function testWithoutConfigurationNothingIsSearched(): void {
		$service = $this->answering([['id' => 'x']]);

		$this->assertSame([], $this->definitions(objectService: null)->allActiveFor(caseType: 'ct-1'));
		$this->assertSame([], $this->definitions(objectService: $service, config: ['register' => '4'])->allActiveFor(caseType: 'ct-1'));
		$this->assertSame([], $this->definitions(objectService: $service, config: ['termijn_definitie_schema' => '9'])->allActiveFor(caseType: 'ct-1'));
		$this->assertSame([], $service->queries);
	}//end testWithoutConfigurationNothingIsSearched()

	/**
	 * A failed search is logged with the case type and answers nothing.
	 *
	 * @return void
	 */
	public function testAFailedSearchIsLoggedAndAnswersNothing(): void {
		$service = new class {
			/**
			 * @return never
			 */
			public function searchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true): never {
				throw new RuntimeException('index down');
			}
		};
		$this->logger->expects($this->once())
			->method('warning')
			->with('TermDefinitions.allActiveFor lookup failed', ['caseType' => 'ct-1', 'error' => 'index down']);

		$this->assertSame([], $this->definitions(objectService: $service)->allActiveFor(caseType: 'ct-1'));
	}//end testAFailedSearchIsLoggedAndAnswersNothing()

	/**
	 * Only definitions valid today are kept, newest validFrom first.
	 *
	 * @return void
	 */
	public function testOnlyCurrentDefinitionsAreKeptNewestFirst(): void {
		$rows = [
			['id' => 'old', 'validFrom' => '2000-01-01'],
			['id' => 'expired', 'validFrom' => '2000-01-01', 'validUntil' => '2001-01-01'],
			['id' => 'future', 'validFrom' => '2999-01-01'],
			['id' => 'open'],
			['id' => 'new', 'validFrom' => '2010-06-01', 'validUntil' => '2999-12-31'],
		];

		$active = $this->definitions(objectService: $this->answering($rows))->allActiveFor(caseType: 'ct-1');

		$this->assertSame(['new', 'old', 'open'], array_column($active, 'id'));
	}//end testOnlyCurrentDefinitionsAreKeptNewestFirst()

	/**
	 * The statutory term is the newest statutory definition; a service norm is never it.
	 *
	 * @return void
	 */
	public function testTheActiveTermIsTheNewestStatutoryOneAndIsCached(): void {
		$service = $this->answering([
			['id' => 'norm', 'kind' => 'planned', 'validFrom' => '2020-01-01'],
			['id' => 'awb', 'kind' => 'statutory', 'validFrom' => '2010-01-01'],
			['id' => 'legacy', 'validFrom' => '2005-01-01'],
		]);
		$definitions = $this->definitions(objectService: $service);

		$this->assertSame('awb', $definitions->activeFor(caseType: 'ct-1')['id'] ?? null);
		$this->assertSame('awb', $definitions->activeFor(caseType: 'ct-1')['id'] ?? null);
		$this->assertCount(1, $service->queries);
	}//end testTheActiveTermIsTheNewestStatutoryOneAndIsCached()

	/**
	 * A case type with only a service norm has no statutory term, and that answer is not cached.
	 *
	 * @return void
	 */
	public function testOnlyAServiceNormMeansNoStatutoryTerm(): void {
		$service     = $this->answering([['id' => 'norm', 'kind' => 'planned', 'validFrom' => '2020-01-01']]);
		$definitions = $this->definitions(objectService: $service);

		$this->assertNull($definitions->activeFor(caseType: 'ct-1'));
		$this->assertNull($definitions->activeFor(caseType: 'ct-1'));
		$this->assertCount(2, $service->queries);
	}//end testOnlyAServiceNormMeansNoStatutoryTerm()

	/**
	 * Declared days win and count working days; without a definition there is nothing more.
	 *
	 * @return void
	 */
	public function testDeclaredDaysMakeThePlannedClock(): void {
		$expected = ['days' => 5, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => []];

		$readings = new TermDefinitionReadings();

		$this->assertSame(expected: $expected, actual: $readings->plannedClock(declaredDays: 5, definition: ['standardDurationDays' => 30]));
		$this->assertSame(
			expected: ['days' => 0, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => []],
			actual: $readings->plannedClock(declaredDays: 0, definition: null)
		);
	}//end testDeclaredDaysMakeThePlannedClock()

	/**
	 * Without declared days the definition's duration and mode make the clock, and its id is recorded.
	 *
	 * @return void
	 */
	public function testTheDefinitionMakesThePlannedClockWithoutDeclaredDays(): void {
		$readings = new TermDefinitionReadings();

		$this->assertSame(
			expected: ['days' => 10, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => ['deadlineDefinition' => 'def-1']],
			actual: $readings->plannedClock(
				declaredDays: 0,
				definition: ['id' => ' def-1 ', 'standardDurationDays' => '10', 'countingMode' => 'workingDays']
			)
		);
		$this->assertSame(
			expected: ['days' => 0, 'mode' => WorkingDayRoll::MODE_CALENDAR_DAYS, 'extra' => []],
			actual: $readings->plannedClock(declaredDays: -1, definition: ['id' => '  '])
		);
	}//end testTheDefinitionMakesThePlannedClockWithoutDeclaredDays()

	/**
	 * A working-day term ends where the roll says, without a warning.
	 *
	 * @return void
	 */
	public function testAWorkingDayTermEndsWhereTheRollSays(): void {
		$start = new DateTimeImmutable('2026-04-24');
		$roll  = $this->createMock(WorkingDayRoll::class);
		$roll->expects($this->once())
			->method('endAfter')
			->with($start, 3, WorkingDayRoll::MODE_WORKING_DAYS)
			->willReturn(new DateTimeImmutable('2026-04-29'));
		$this->logger->expects($this->never())->method('warning');

		$end = $this->definitions(objectService: null, roll: $roll)->countedEndDateFor(start: $start, days: 3, definitie: ['countingMode' => 'workingDays']);

		$this->assertSame('2026-04-29', $end->format('Y-m-d'));
	}//end testAWorkingDayTermEndsWhereTheRollSays()
	/**
	 * One request searches a case type's definitions once, however often it resolves a term.
	 *
	 * @return void
	 */
	public function testTheDefinitionsOfACaseTypeAreSearchedOncePerRequest(): void {
		$service     = $this->answering([['id' => 'd-1', 'caseType' => 'ct-1', 'validFrom' => '2020-01-01']]);
		$definitions = $this->definitions(objectService: $service, keepsReads: true);

		$first = $definitions->allActiveFor(caseType: 'ct-1');
		$definitions->allActiveFor(caseType: 'ct-1');
		$definitions->allActiveFor(caseType: 'ct-2');

		$this->assertSame(['d-1'], array_column($first, 'id'));
		$this->assertCount(2, $service->queries);
	}//end testTheDefinitionsOfACaseTypeAreSearchedOncePerRequest()

	/**
	 * A write to the definition schema forgets what was kept; a write elsewhere does not.
	 *
	 * @return void
	 */
	public function testAWriteToTheDefinitionSchemaForgetsTheKeptRows(): void {
		$service     = $this->answering([['id' => 'd-1', 'caseType' => 'ct-1', 'validFrom' => '2020-01-01']]);
		$definitions = $this->definitions(objectService: $service, keepsReads: true);

		$definitions->allActiveFor(caseType: 'ct-1');
		$definitions->forgetSchema(schemaId: '7');
		$definitions->allActiveFor(caseType: 'ct-1');
		$this->assertCount(1, $service->queries);

		$definitions->forgetSchema(schemaId: '9');
		$definitions->allActiveFor(caseType: 'ct-1');
		$definitions->forgetSchema(schemaId: '');
		$definitions->allActiveFor(caseType: 'ct-1');
		$this->assertCount(3, $service->queries);
	}//end testAWriteToTheDefinitionSchemaForgetsTheKeptRows()

	/**
	 * A failed search is not kept: the next resolution asks again.
	 *
	 * @return void
	 */
	public function testAFailedSearchIsNotKept(): void {
		$service = new class {
			/**
			 * How often the store was asked.
			 *
			 * @var int
			 */
			public int $asked = 0;

			/**
			 * @param array<string, mixed> $query The query.
			 * @return never
			 */
			public function searchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true): never {
				$this->asked++;
				throw new RuntimeException('store down');
			}
		};
		$definitions = $this->definitions(objectService: $service, keepsReads: true);

		$this->assertSame([], $definitions->allActiveFor(caseType: 'ct-1'));
		$this->assertSame([], $definitions->allActiveFor(caseType: 'ct-1'));
		$this->assertSame(2, $service->asked);
	}//end testAFailedSearchIsNotKept()
	/**
	 * A case type without definitions is asked again, and a CLI process keeps nothing.
	 *
	 * @return void
	 */
	public function testNoDefinitionsAndACliProcessAreNotKept(): void {
		$empty = $this->answering([]);
		$web   = $this->definitions(objectService: $empty, keepsReads: true);
		$web->allActiveFor(caseType: 'ct-1');
		$web->allActiveFor(caseType: 'ct-1');
		$this->assertCount(2, $empty->queries);

		$rows = $this->answering([['id' => 'd-1', 'caseType' => 'ct-1', 'validFrom' => '2020-01-01']]);
		$cli  = $this->definitions(objectService: $rows);
		$cli->allActiveFor(caseType: 'ct-1');
		$cli->allActiveFor(caseType: 'ct-1');
		$this->assertCount(2, $rows->queries);
	}//end testNoDefinitionsAndACliProcessAreNotKept()
}//end class
