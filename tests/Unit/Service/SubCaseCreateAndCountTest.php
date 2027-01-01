<?php

/**
 * SubCaseService create-guard and count tests
 *
 * Covers validateCreate()'s four refusals, createSubCase() handing only an
 * allowed sub-case to the deriver, listSubCases() on an empty parent, and
 * getSubCaseCounts() bucketing one search's rows by parent.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\SubCase\CaseObjectReader;
use OCA\Dossiq\Service\SubCase\SubCaseDeriver;
use OCA\Dossiq\Service\SubCaseService;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for SubCaseService create guards and counts.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SubCaseService::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class SubCaseCreateAndCountTest extends TestCase {

	/**
	 * Settings service, mocked.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * Case reader, mocked.
	 *
	 * @var CaseObjectReader&MockObject
	 */
	private CaseObjectReader $reader;

	/**
	 * Deriver, mocked.
	 *
	 * @var SubCaseDeriver&MockObject
	 */
	private SubCaseDeriver $deriver;

	/**
	 * Configured register and case schema.
	 *
	 * @var array<string, string>
	 */
	private array $config = ['register' => 'dossiq', 'case_schema' => 'case'];

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => $this->config[$key] ?? $default
		);
		$this->reader = $this->createMock(CaseObjectReader::class);
		$this->deriver = $this->createMock(SubCaseDeriver::class);
	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @return SubCaseService The service.
	 */
	private function service(): SubCaseService {
		return new SubCaseService(
			settingsService: $this->settingsService,
			logger: $this->createMock(LoggerInterface::class),
			caseReader: $this->reader,
			deriver: $this->deriver,
		);
	}//end service()

	/**
	 * Let the reader answer a parent case and its case type.
	 *
	 * @param array<string, mixed>|null $parent   The parent case, null when missing.
	 * @param array<string, mixed>|null $caseType The parent's case type, null when missing.
	 *
	 * @return void
	 */
	private function givenParent(?array $parent, ?array $caseType = null): void {
		$this->reader->method('fetchCaseById')->with('parent-1')->willReturn($parent);
		$this->reader->method('loadCaseType')->willReturnCallback(
			static fn (string $id): ?array => ($id === 'ct-parent') ? $caseType : null
		);
	}//end givenParent()

	/**
	 * A stub object service answering one fixed set of rows and recording the filters.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows to answer.
	 *
	 * @return object The stub.
	 */
	private function searchStub(array $rows): object {
		return new class($rows) {
			/**
			 * The filters of the last search.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $filters = null;

			/**
			 * Construct the stub.
			 *
			 * @param array<int, array<string, mixed>> $rows The rows.
			 */
			public function __construct(private array $rows) {
			}//end __construct()

			/**
			 * Mimic the slug-aware search bridge.
			 *
			 * @param string               $register Register slug.
			 * @param string               $schema   Schema slug.
			 * @param array<string, mixed> $filters  Filters.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->filters = $filters;
				return $this->rows;
			}//end searchObjectsBySlug()
		};
	}//end searchStub()

	/**
	 * Data: parents that may not take a sub-case, and the reason each gets.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: string}>
	 */
	public static function refusals(): array {
		$type = ['subCaseTypes' => ['ct-child']];
		return [
			'parent missing' => [null, $type, 'parent_not_found'],
			'parent is itself a sub-case' => [['parentCase' => 'grand', 'caseType' => 'ct-parent'], $type, 'grandparenting_forbidden'],
			'parent closed' => [['endDate' => '2026-01-01', 'caseType' => 'ct-parent'], $type, 'parent_closed'],
			'parent without case type' => [['caseType' => ''], $type, 'parent_missing_case_type'],
			'parent case type gone' => [['caseType' => 'ct-other'], $type, 'parent_case_type_not_found'],
			'empty allow-list' => [['caseType' => 'ct-parent'], ['subCaseTypes' => []], 'case_type_not_allowed'],
			'child not on allow-list' => [['caseType' => 'ct-parent'], ['subCaseTypes' => ['ct-else']], 'case_type_not_allowed'],
		];
	}//end refusals()

	/**
	 * Each refusal names its reason, and createSubCase never reaches the deriver.
	 *
	 * @param array<string, mixed>|null $parent   The parent case.
	 * @param array<string, mixed>|null $caseType The parent's case type.
	 * @param string                    $reason   The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testRefusedSubCaseIsNotDerived(?array $parent, ?array $caseType, string $reason): void {
		$this->givenParent(parent: $parent, caseType: $caseType);
		$this->deriver->expects($this->never())->method('derive');

		$service = $this->service();
		self::assertSame(['ok' => false, 'reason' => $reason], $service->validateCreate('parent-1', 'ct-child'));
		self::assertSame(['ok' => false, 'reason' => $reason], $service->createSubCase('parent-1', 'ct-child', ['title' => 'x']));
	}//end testRefusedSubCaseIsNotDerived()

	/**
	 * An allowed sub-case is derived with its case type set on the child data.
	 *
	 * @return void
	 */
	public function testAllowedSubCaseIsDerivedWithItsCaseType(): void {
		$this->givenParent(parent: ['caseType' => 'ct-parent'], caseType: ['subCaseTypes' => ['ct-child']]);
		$derived = ['ok' => true, 'object' => ['id' => 'child-1'], 'inheritanceApplied' => true];
		$this->deriver->expects($this->once())->method('derive')
			->with('parent-1', ['title' => 'Deel', 'caseType' => 'ct-child'])
			->willReturn($derived);

		$service = $this->service();
		self::assertSame(['ok' => true], $service->validateCreate('parent-1', 'ct-child'));
		self::assertSame($derived, $service->createSubCase('parent-1', 'ct-child', ['title' => 'Deel', 'caseType' => 'spoofed']));
	}//end testAllowedSubCaseIsDerivedWithItsCaseType()

	/**
	 * An empty parent UUID lists nothing and does not search.
	 *
	 * @return void
	 */
	public function testListSubCasesOfEmptyParentIsEmpty(): void {
		$this->settingsService->expects($this->never())->method('getObjectService');
		self::assertSame([], $this->service()->listSubCases(''));
	}//end testListSubCasesOfEmptyParentIsEmpty()

	/**
	 * Counts come from one search, bucketed by parent; unusable ids and foreign rows are ignored.
	 *
	 * @return void
	 */
	public function testCountsBucketOneSearchByParent(): void {
		$stub = $this->searchStub(rows: [
			['id' => 'c1', 'parentCase' => 'p1'],
			['id' => 'c2', 'parentCase' => 'p1'],
			['id' => 'c3', 'parentCase' => 'p2'],
			['id' => 'c4', 'parentCase' => 'elsewhere'],
			['id' => 'c5'],
		]);
		$this->settingsService->method('getObjectService')->willReturn($stub);

		$counts = $this->service()->getSubCaseCounts(['p1', 'p2', 'p3', '', 7]);

		self::assertSame(['p1' => 2, 'p2' => 1, 'p3' => 0], $counts);
		self::assertSame(['p1', 'p2', 'p3'], $stub->filters['parentCase']);
		self::assertSame(5000, $stub->filters['_limit']);
	}//end testCountsBucketOneSearchByParent()

	/**
	 * No usable parent ids means an empty answer without touching OpenRegister.
	 *
	 * @return void
	 */
	public function testCountsWithoutUsableIdsAreEmpty(): void {
		$this->settingsService->expects($this->never())->method('getObjectService');
		self::assertSame([], $this->service()->getSubCaseCounts(['', 3]));
	}//end testCountsWithoutUsableIdsAreEmpty()

	/**
	 * Without OpenRegister every parent counts zero.
	 *
	 * @return void
	 */
	public function testCountsWithoutObjectServiceAreZero(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);
		self::assertSame(['p1' => 0], $this->service()->getSubCaseCounts(['p1']));
	}//end testCountsWithoutObjectServiceAreZero()

	/**
	 * Without a configured case schema every parent counts zero and nothing is searched.
	 *
	 * @return void
	 */
	public function testCountsWithoutCaseSchemaAreZero(): void {
		$this->config['case_schema'] = '';
		$stub = $this->searchStub(rows: [['parentCase' => 'p1']]);
		$this->settingsService->method('getObjectService')->willReturn($stub);

		self::assertSame(['p1' => 0], $this->service()->getSubCaseCounts(['p1']));
		self::assertNull($stub->filters);
	}//end testCountsWithoutCaseSchemaAreZero()

	/**
	 * Unlinking without a configured register is a complete no-op.
	 *
	 * @return void
	 */
	public function testUnlinkWithoutRegisterIsCompleteZero(): void {
		$this->config['register'] = '';
		$stub = $this->searchStub(rows: [['id' => 'c1', 'parentCase' => 'p1']]);
		$this->settingsService->method('getObjectService')->willReturn($stub);

		self::assertSame(
			['unlinked' => 0, 'failed' => 0, 'total' => 0, 'complete' => true],
			$this->service()->unlinkSubCases('p1')
		);
		self::assertNull($stub->filters);
	}//end testUnlinkWithoutRegisterIsCompleteZero()
}//end class
