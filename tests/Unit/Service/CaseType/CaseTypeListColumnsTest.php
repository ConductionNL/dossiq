<?php

/**
 * The "In the list" switch writes the case type's case list columns (dossiq#6402).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseType
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-the-velden-table-shows-inherited-fields-and-where-each-comes-from
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Service\CaseType\CaseTypeListColumns;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for CaseTypeListColumns.
 */
class CaseTypeListColumnsTest extends TestCase {
	/**
	 * A ticked field is added after the columns the case type already has.
	 *
	 * @return void
	 */
	public function testShowingAFieldAddsItLast(): void {
		$columns = CaseTypeListColumns::withField(columns: ['identifier', 'title'], name: 'welstandsgebied', shown: true);
		$this->assertSame(expected: ['identifier', 'title', 'welstandsgebied'], actual: $columns);
	}//end testShowingAFieldAddsItLast()

	/**
	 * A case type without columns of its own starts from the shared ones.
	 *
	 * @return void
	 */
	public function testTheFirstFieldStartsFromTheSharedColumns(): void {
		$columns = CaseTypeListColumns::withField(columns: [], name: 'bouwkosten', shown: true);
		$this->assertSame(expected: [...CaseTypeListColumns::SHARED_COLUMNS, 'bouwkosten'], actual: $columns);
	}//end testTheFirstFieldStartsFromTheSharedColumns()

	/**
	 * Unticking takes the field off, a bare or a keyed entry, and nothing else.
	 *
	 * @return void
	 */
	public function testHidingAFieldTakesOnlyItOff(): void {
		$columns = ['identifier', ['key' => 'bouwkosten', 'label' => 'Building costs'], 'status'];
		$this->assertSame(expected: ['identifier', 'status'], actual: CaseTypeListColumns::withField(columns: $columns, name: 'bouwkosten', shown: false));
		$moved = CaseTypeListColumns::withField(columns: ['identifier', 'bouwkosten', 'status'], name: 'bouwkosten', shown: true);
		$this->assertSame(expected: ['identifier', 'status', 'bouwkosten'], actual: $moved);
	}//end testHidingAFieldTakesOnlyItOff()

	/**
	 * The case type is saved with the new columns and answered as read back.
	 *
	 * @return void
	 */
	public function testSetShownSavesTheCaseTypeAndAnswersIt(): void {
		$objects = new class {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options=null): array {
				$this->saved[] = $object;
				return $object;
			}//end saveObject()
		};
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('readCaseType')->willReturnOnConsecutiveCalls(
			['id' => 'ct-1', 'title' => 'Bouw', 'x-index' => ['columns' => ['identifier'], 'title' => 'Bouw']],
			['id' => 'ct-1', 'x-index' => ['columns' => ['identifier', 'welstandsgebied']]]
		);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objects);
		$settings->method('getConfigValue')->willReturn(value: 'x');

		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$answer = $service->setShown(caseTypeId: 'ct-1', name: 'welstandsgebied', shown: true);

		$this->assertSame(expected: ['identifier', 'welstandsgebied'], actual: $objects->saved[0]['x-index']['columns']);
		$this->assertSame(expected: 'Bouw', actual: $objects->saved[0]['x-index']['title']);
		$this->assertSame(expected: ['identifier', 'welstandsgebied'], actual: $answer['x-index']['columns']);
	}//end testSetShownSavesTheCaseTypeAndAnswersIt()

	/**
	 * Hiding through setShown writes the columns without the field.
	 *
	 * @return void
	 */
	public function testSetShownHidingWritesTheColumnsWithoutTheField(): void {
		$objects = new class {
			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options=null): array {
				$this->saved[] = $object;
				return $object;
			}//end saveObject()
		};
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('readCaseType')->willReturn(['id' => 'ct-1', 'x-index' => ['columns' => ['identifier', 'wijk']]]);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objects);
		$settings->method('getConfigValue')->willReturn(value: 'x');

		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$service->setShown(caseTypeId: 'ct-1', name: 'wijk', shown: false);

		$this->assertSame(expected: ['identifier'], actual: $objects->saved[0]['x-index']['columns']);
	}//end testSetShownHidingWritesTheColumnsWithoutTheField()

	/**
	 * An unreadable case type or a failed save answers null.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrUnsavedCaseTypeAnswersNull(): void {
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('readCaseType')->willReturn(value: []);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$this->assertNull(actual: $service->setShown(caseTypeId: 'gone', name: 'wijk', shown: true));

		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('readCaseType')->willReturn(value: ['id' => 'ct-1']);
		$failing = new class {
			/**
			 * Refuse.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return never
			 */
			public function saveObject(array $object, mixed $options=null): never {
				throw new RuntimeException('refused');
			}//end saveObject()
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $failing);
		$settings->method('getConfigValue')->willReturn(value: 'x');
		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$this->assertNull(actual: $service->setShown(caseTypeId: 'ct-1', name: 'wijk', shown: true));
	}//end testAnUnreadableOrUnsavedCaseTypeAnswersNull()

	/**
	 * Without an object store nothing is written and the answer is null.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectStoreNothingIsWritten(): void {
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->expects($this->once())->method('readCaseType')->willReturn(value: ['id' => 'ct-1']);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: null);
		$settings->method('getConfigValue')->willReturn(value: 'x');

		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertNull(actual: $service->setShown(caseTypeId: 'ct-1', name: 'wijk', shown: true));
	}//end testWithoutAnObjectStoreNothingIsWritten()

	/**
	 * A case type that cannot be read back after the save is answered as written.
	 *
	 * @return void
	 */
	public function testAnUnreadableReadBackAnswersTheWrittenCaseType(): void {
		$objects = new class {
			/**
			 * Accept a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options=null): array {
				return $object;
			}//end saveObject()
		};
		$store = $this->createMock(originalClassName: CaseTypeStore::class);
		$store->method('readCaseType')->willReturnOnConsecutiveCalls(['id' => 'ct-1', 'x-index' => 'not a map'], []);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objects);
		$settings->method('getConfigValue')->willReturn(value: 'x');

		$service = new CaseTypeListColumns(store: $store, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$answer = $service->setShown(caseTypeId: 'ct-1', name: 'wijk', shown: true);

		$this->assertSame(
			expected: ['id' => 'ct-1', 'x-index' => ['columns' => ['identifier', 'title', 'status', 'assignee', 'deadline', 'wijk']]],
			actual: $answer
		);
	}//end testAnUnreadableReadBackAnswersTheWrittenCaseType()

	/**
	 * A column entry that is neither a name nor a `{key}` object is kept, never matched.
	 *
	 * @return void
	 */
	public function testAnUnkeyedColumnIsKeptAsItIs(): void {
		$this->assertSame(
			expected: [42, ['label' => 'x'], ['key' => 'title'], 'wijk'],
			actual: CaseTypeListColumns::withField(columns: [42, ['label' => 'x'], ['key' => 'title'], 'wijk'], name: 'wijk', shown: true)
		);
		$this->assertSame(
			expected: [42, ['label' => 'x']],
			actual: CaseTypeListColumns::withField(columns: [42, ['label' => 'x'], ['key' => 'title']], name: 'title', shown: false)
		);
	}//end testAnUnkeyedColumnIsKeptAsItIs()
}//end class
