<?php

/**
 * CaseTypeChangeRecords delegation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseType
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Service\CaseType\CaseTypeChangeRecords;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Reading, rebinding and writing a case whose case type changes.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\CaseTypeChangeRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\WorkflowTemplateBinding::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRecordAccess::class)]
class CaseTypeChangeRecordsCoverageTest extends TestCase {

	/**
	 * The case type store.
	 *
	 * @var CaseTypeStore&MockObject
	 */
	private CaseTypeStore $store;

	/**
	 * The object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The records over a recording object service.
	 *
	 * @return CaseTypeChangeRecords The records.
	 */
	private function records(): CaseTypeChangeRecords {
		$this->objects = new class {
			/**
			 * The writes.
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $writes = [];

			/**
			 * The stored case.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options Ignored.
			 *
			 * @return array<string, mixed> The case.
			 */
			public function find(string $id, mixed $options = null): array {
				return ['id' => $id, 'caseType' => 'ct-old'];
			}

			/**
			 * Record a write.
			 *
			 * @param string               $objectId The id.
			 * @param array<string, mixed> $data     The data.
			 *
			 * @return void
			 */
			public function updateObject(string $objectId, array $data): void {
				$this->writes[] = [$objectId, $data];
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '1'], ['case_schema', '', '2']]);
		$this->store = $this->createMock(originalClassName: CaseTypeStore::class);

		return new CaseTypeChangeRecords(settingsService: $settings, store: $this->store);
	}//end records()

	/**
	 * A read answers the stored case as a row.
	 *
	 * @return void
	 */
	public function testReadAnswersTheCaseRow(): void {
		$records = $this->records();
		$this->store->expects($this->once())->method('asRow')->with(['id' => 'case-1', 'caseType' => 'ct-old'])
			->willReturn(['id' => 'case-1', 'caseType' => 'ct-old']);

		self::assertSame(expected: ['id' => 'case-1', 'caseType' => 'ct-old'], actual: $records->read(caseId: 'case-1', done: 'moved'));
	}//end testReadAnswersTheCaseRow()

	/**
	 * Binding takes the target type's active template and its version.
	 *
	 * @return void
	 */
	public function testBindTemplateTakesTheActiveTemplate(): void {
		$records = $this->records();
		$this->store->method('rowsOfType')->with('workflow_template_schema', 'ct-new')
			->willReturn([['id' => 'wt-1', 'isActive' => false], ['id' => 'wt-2', 'isActive' => true, 'version' => 3]]);
		$this->store->method('rowId')->willReturnCallback(static fn (array $row): string => $row['id']);

		self::assertSame(
			expected: ['id' => 'case-1', 'workflowTemplate' => 'wt-2', 'workflowVersion' => 3],
			actual: $records->bindTemplate(case: ['id' => 'case-1'], targetCaseTypeId: 'ct-new')
		);
	}//end testBindTemplateTakesTheActiveTemplate()

	/**
	 * Without the edges a write saves the case as given.
	 *
	 * @return void
	 */
	public function testWriteSavesTheCase(): void {
		$records = $this->records();

		$records->write(caseId: 'case-1', case: ['caseType' => 'ct-new', 'status' => 'st-2'], fromStatus: 'st-1', done: 'moved', rule: 'case-type-change');

		self::assertSame(expected: [['case-1', ['caseType' => 'ct-new', 'status' => 'st-2']]], actual: $this->objects->writes);
	}//end testWriteSavesTheCase()
}//end class
