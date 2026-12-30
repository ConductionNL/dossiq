<?php

/**
 * The case, its case type and the rows that belong to it, read regardless of the caller.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-the-people-on-the-case-are-granted-read-and-nobody-else-req-cra-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\CaseRecordLookup;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Dossiq\Service\Access\CaseRecordLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseRecordLookupTest extends TestCase {

	private InMemoryRegister $register;

	private CaseRecordLookup $lookup;

	protected function setUp(): void {
		$this->register = new InMemoryRegister();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default
		);
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturnCallback(static fn (string $id): array => ['id' => $id, 'resolved' => true]);

		$this->lookup = new CaseRecordLookup(settingsService: $settings, caseTypes: new CaseTypeStore($settings), resolver: $resolver);

		$this->register->seed('case', 'c-1', ['caseType' => 'ct-1', 'assignee' => 'handler']);
		$this->register->seed('assessment', 'a-1', ['caseRef' => 'c-1']);
		$this->register->seed('assessment', 'a-2', ['caseRef' => 'c-2']);
	}//end setUp()

	public function testTheRowsOfACaseAreOnlyThatCasesRows(): void {
		self::assertSame(['a-1'], array_column($this->lookup->rowsOf(schema: 'assessment', field: 'caseRef', caseId: 'c-1'), 'id'));
		self::assertSame([], $this->lookup->rowsOf(schema: '', field: 'caseRef', caseId: 'c-1'), 'no schema, no rows');
		self::assertSame([], $this->lookup->rowsOf(schema: 'assessment', field: 'caseRef', caseId: ''), 'no case, no rows');
	}//end testTheRowsOfACaseAreOnlyThatCasesRows()

	public function testACaseWithMoreRowsThanOnePageIsReadWhole(): void {
		$this->register->pages = true;
		for ($n = 0; $n < 2300; $n++) {
			$this->register->seed('review', 'r-' . $n, ['case' => 'c-1']);
		}

		self::assertCount(2300, $this->lookup->rowsOf(schema: 'review', field: 'case', caseId: 'c-1'));
	}//end testACaseWithMoreRowsThanOnePageIsReadWhole()

	public function testOnePageSaysHowManyRowsTheStoreAnswered(): void {
		$this->register->pages = true;
		for ($n = 0; $n < 5; $n++) {
			$this->register->seed('case', 'p-' . $n, ['caseType' => 'ct-9']);
		}

		$first = $this->lookup->page(schema: 'case', field: 'caseType', value: 'ct-9', offset: 0, limit: 3);
		$last = $this->lookup->page(schema: 'case', field: 'caseType', value: 'ct-9', offset: 3, limit: 3);

		self::assertSame(['p-0', 'p-1', 'p-2'], array_column($first['rows'], 'id'));
		self::assertSame(3, $first['read']);
		self::assertSame(['p-3', 'p-4'], array_column($last['rows'], 'id'));
		self::assertSame(2, $last['read'], 'fewer than the limit: the last page');
		self::assertSame(['rows' => [], 'read' => 0], $this->lookup->page(schema: '', field: 'caseType', value: 'ct-9', offset: 0, limit: 3));
	}//end testOnePageSaysHowManyRowsTheStoreAnswered()

	public function testAValueWithMoreRowsThanItReadsIsRefusedNotReadInPart(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(
			new class {

				/**
				 * @param array<string, mixed> $filters The filters.
				 *
				 * @return list<array<string, mixed>>
				 */
				public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
					return array_fill(0, (int)$filters['_limit'], ['id' => 'x', 'case' => 'c-1']);
				}//end searchObjectsBySlug()
			}
		);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$lookup = new CaseRecordLookup(settingsService: $settings, caseTypes: new CaseTypeStore($settings), resolver: $this->createMock(CaseTypeResolver::class));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('not read in part');
		$lookup->rowsOf(schema: 'review', field: 'case', caseId: 'c-1');
	}//end testAValueWithMoreRowsThanItReadsIsRefusedNotReadInPart()

	public function testEveryRowOfASchemaIsReadOverItsPages(): void {
		$this->register->pages = true;
		for ($n = 0; $n < 2300; $n++) {
			$this->register->seed('caseType', 'ct-' . $n, ['title' => 'type ' . $n]);
		}

		$rows = $this->lookup->everyRowOf(schema: 'caseType');

		self::assertCount(2300, $rows, 'three pages, none dropped at the first');
		self::assertCount(2300, array_unique(array_column($rows, 'id')), 'no row twice');
		self::assertSame([], $this->lookup->everyRowOf(schema: ''), 'no schema, no rows');
	}//end testEveryRowOfASchemaIsReadOverItsPages()

	public function testASchemaWithMoreRowsThanItReadsIsRefusedNotReadInPart(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(
			new class {

				/**
				 * @param array<string, mixed> $filters The filters.
				 *
				 * @return list<array<string, mixed>>
				 */
				public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
					return array_fill(0, (int)$filters['_limit'], ['id' => 'x']);
				}//end searchObjectsBySlug()
			}
		);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$lookup = new CaseRecordLookup(settingsService: $settings, caseTypes: new CaseTypeStore($settings), resolver: $this->createMock(CaseTypeResolver::class));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('not read in part');
		$lookup->everyRowOf(schema: 'caseType');
	}//end testASchemaWithMoreRowsThanItReadsIsRefusedNotReadInPart()

	public function testAReadThatFailsIsNotAnEmptySchema(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(
			new class {

				/**
				 * @param array<string, mixed> $filters The filters.
				 *
				 * @return never
				 */
				public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): never {
					throw new \RuntimeException('the store is down');
				}//end searchObjectsBySlug()
			}
		);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$lookup = new CaseRecordLookup(settingsService: $settings, caseTypes: new CaseTypeStore($settings), resolver: $this->createMock(CaseTypeResolver::class));

		$this->expectExceptionMessage('the store is down');
		$lookup->everyRowOf(schema: 'caseType');
	}//end testAReadThatFailsIsNotAnEmptySchema()

	public function testTheCaseAndItsCaseType(): void {
		$case = $this->lookup->caseRow(caseId: 'c-1');

		self::assertSame('handler', $case['assignee']);
		self::assertSame(['id' => 'ct-1', 'resolved' => true], $this->lookup->caseTypeOf(case: $case));
		self::assertSame([], $this->lookup->caseRow(caseId: ''));
		self::assertSame([], $this->lookup->caseTypeOf(case: []), 'a case without a case type has none');
	}//end testTheCaseAndItsCaseType()

	/**
	 * A reconcile reads the case regardless of who runs it: the background service account may read no case.
	 *
	 * @return void
	 */
	public function testTheCaseIsReadRegardlessOfTheCallerForAReconcile(): void {
		$objects = new class {
			/**
			 * The case, answered only to a read that asks no permission check.
			 *
			 * @param int|string $id            The id.
			 * @param mixed      $options       The find options.
			 * @param bool       $_rbac         Whether the caller's rights apply.
			 * @param bool       $_multitenancy Whether the caller's organisation applies.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(int|string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				if ($_rbac === true || $_multitenancy === true) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('not for this caller');
				}

				return ['id' => (string)$id, 'assignee' => 'pieter', 'caseType' => 'ct-woo'];
			}//end find()
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default
		);
		$lookup = new CaseRecordLookup(
			settingsService: $settings,
			caseTypes: new CaseTypeStore(settingsService: $settings),
			resolver: $this->createMock(CaseTypeResolver::class)
		);

		self::assertSame(expected: [], actual: $lookup->caseRow(caseId: 'c-woo'), message: 'the caller-scoped read stays scoped');
		self::assertSame(expected: 'pieter', actual: ($lookup->caseRowRegardless(caseId: 'c-woo')['assignee'] ?? null));
		self::assertSame(expected: [], actual: $lookup->caseRowRegardless(caseId: ''));
	}//end testTheCaseIsReadRegardlessOfTheCallerForAReconcile()
}//end class
