<?php

/**
 * Unit tests for PackageAdminTabs: only an installed package that declares an
 * admin tab is listed, with the ids of what the ledger says it installed,
 * grouped by the lists the tab declares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\PackageAdminTab;
use OCA\Dossiq\Service\CaseDefinition\PackageAdminTabs;
use OCA\Dossiq\Service\CaseDefinition\PackageDirectory;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use OCA\Dossiq\Service\Starter\StarterStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\PackageAdminTabs::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\PackageAdminTab::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDefinition\PackageDirectory::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class PackageAdminTabsTest extends TestCase {

	/**
	 * A temporary package directory.
	 *
	 * @var string
	 */
	private string $root = '';

	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/dq-admin-tabs-' . bin2hex(random_bytes(4));
		mkdir($this->root);
	}//end setUp()

	protected function tearDown(): void {
		foreach ((array)glob($this->root . '/*/package.json') as $file) {
			unlink((string)$file);
			rmdir(dirname((string)$file));
		}

		rmdir($this->root);
	}//end tearDown()

	/**
	 * Write a package manifest.
	 *
	 * @param string               $id       The package id.
	 * @param array<string, mixed> $manifest The manifest.
	 */
	private function package(string $id, array $manifest): void {
		mkdir($this->root . '/' . $id);
		file_put_contents($this->root . '/' . $id . '/package.json', (string)json_encode(['id' => $id] + $manifest));
	}//end package()

	/**
	 * A store whose ledger holds these rows and whose schemas hold these objects.
	 *
	 * @param array<string, array<int, array<string, mixed>>|null> $ledger  Ledger rows by package id.
	 * @param array<string, array<string, array<string, mixed>>>   $objects Rows by config key and id.
	 * @param array<string, string>                                $ids     Schema ids by config key.
	 *
	 * @return StarterStore&MockObject
	 */
	private function store(array $ledger, array $objects = [], array $ids = []): StarterStore {
		$store = $this->createMock(StarterStore::class);
		$store->method('rows')->willReturnCallback(
			function (string $configKey, array $filters) use ($ledger, $objects): ?array {
				if ($configKey !== 'shipped_origin_schema') {
					return $this->objectsById(objects: ($objects[$configKey] ?? []), filters: $filters);
				}

				$rows = [];
				foreach ((array)$filters['set'] as $set) {
					if (array_key_exists($set, $ledger) === true && $ledger[$set] === null) {
						return null;
					}

					$rows = array_merge($rows, ($ledger[$set] ?? []));
				}

				return $rows;
			}
		);
		$store->expects($this->never())->method('row');
		$store->method('schemaIdOf')->willReturnCallback(
			static fn (string $configKey): string => ($ids[$configKey] ?? '')
		);

		return $store;
	}//end store()

	/**
	 * The rows an `_ids` read of one schema answers, each carrying its id as OpenRegister's search does.
	 *
	 * @param array<string, array<string, mixed>> $objects Rows by id.
	 * @param array<string, mixed>                $filters The read's filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsById(array $objects, array $filters): array {
		$this->assertSame(expected: count($filters['_ids']), actual: $filters['_limit']);
		$rows = [];
		foreach ($filters['_ids'] as $id) {
			if (isset($objects[$id]) === true) {
				$rows[] = ['id' => $id] + $objects[$id];
			}
		}

		return $rows;
	}//end objectsById()

	/**
	 * The reader over the temporary directory and this store.
	 *
	 * @param StarterStore $store The store.
	 *
	 * @return PackageAdminTabs
	 */
	private function tabs(StarterStore $store): PackageAdminTabs {
		return new PackageAdminTabs(packages: new PackageDirectory(root: $this->root), store: $store);
	}//end tabs()

	public function testAnInstalledPackageListsWhatItInstalledByDeclaredList(): void {
		$this->package('vth', ['adminTab' => ['title' => 'VTH', 'lists' => ['caseTypes', 'flows', 'feeRules', 'checklists']]]);
		$ledger = [
			'vth' => [
				['set' => 'vth', 'setVersion' => '1.3.1', 'targetSchema' => 'package', 'targetObject' => 'vth'],
				['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => 'caseType', 'targetObject' => 'ct-1'],
				['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => '165', 'targetObject' => 'ct-2'],
				['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => 'workflowTemplate', 'targetObject' => 'fl-1'],
				['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => 'statusType', 'targetObject' => 'st-1'],
				['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => 'inspectionChecklistTemplate', 'targetObject' => 'ck-1'],
				['set' => 'other', 'setVersion' => '9.0.0', 'targetSchema' => 'caseType', 'targetObject' => 'foreign'],
			],
		];
		$objects = [
			'case_type_schema' => ['ct-1' => ['title' => 'Sloopmelding'], 'ct-2' => ['title' => ['nl' => 'Handhavingszaak']]],
			'workflow_template_schema' => ['fl-1' => ['title' => 'Handhavingstraject', 'lifecycleStatus' => 'draft']],
			'inspection_checklist_template_schema' => ['ck-1' => ['name' => 'Fundering', 'status' => 'active']],
		];

		$tabs = $this->tabs($this->store(ledger: $ledger, objects: $objects, ids: ['case_type_schema' => '165']))->installed();

		$this->assertSame(
			[
				[
					'id' => 'vth',
					'version' => '1.4.0',
					'title' => 'VTH',
					'lists' => [
						'caseTypes' => [
							['id' => 'ct-1', 'title' => 'Sloopmelding', 'status' => ''],
							['id' => 'ct-2', 'title' => 'Handhavingszaak', 'status' => ''],
						],
						'flows' => [['id' => 'fl-1', 'title' => 'Handhavingstraject', 'status' => 'draft']],
						'feeRules' => [],
						'checklists' => [['id' => 'ck-1', 'title' => 'Fundering', 'status' => 'active']],
					],
				],
			],
			$tabs
		);
	}//end testAnInstalledPackageListsWhatItInstalledByDeclaredList()

	public function testAnUninstalledPackageHasNoTab(): void {
		$this->package('subsidie', ['adminTab' => ['title' => 'Subsidie', 'lists' => ['caseTypes']]]);

		$this->assertSame([], $this->tabs($this->store(ledger: ['subsidie' => []]))->installed());
	}//end testAnUninstalledPackageHasNoTab()

	public function testAnUnreachableLedgerListsNoTab(): void {
		$this->package('vth', ['adminTab' => ['title' => 'VTH', 'lists' => ['caseTypes']]]);

		$this->assertSame([], $this->tabs($this->store(ledger: ['vth' => null]))->installed());
	}//end testAnUnreachableLedgerListsNoTab()

	public function testAPackageWithoutATabIsNeverAskedAbout(): void {
		$this->package('woo', ['title' => 'Woo']);
		$this->package('broken', ['adminTab' => ['title' => 'Broken', 'lists' => ['payments']]]);
		$store = $this->createMock(StarterStore::class);
		$store->expects($this->never())->method('rows');

		$this->assertSame([], $this->tabs($store)->installed());
	}//end testAPackageWithoutATabIsNeverAskedAbout()

	/**
	 * A package whose manifest does not decode declares no tab, and the
	 * ledger is never asked about it.
	 *
	 * @return void
	 */
	public function testAPackageWithAnUnreadableManifestHasNoTab(): void {
		mkdir($this->root . '/garbled');
		file_put_contents($this->root . '/garbled/package.json', '{"id": "garbled", "adminTab": ');
		$store = $this->createMock(StarterStore::class);
		$store->expects($this->never())->method('rows');

		$this->assertSame([], $this->tabs($store)->installed());
	}//end testAPackageWithAnUnreadableManifestHasNoTab()

	/**
	 * Every package that declares a tab is read from the ledger in one request,
	 * rows of a package without a tab are ignored, and the slugs are read once.
	 *
	 * @return void
	 */
	public function testEveryDeclaredPackageIsReadFromTheLedgerInOneRequest(): void {
		$this->package(id: 'vth', manifest: ['adminTab' => ['title' => 'VTH', 'lists' => ['caseTypes']]]);
		$this->package(id: 'subsidie', manifest: ['adminTab' => ['title' => 'Subsidie', 'lists' => ['caseTypes']]]);
		$this->package(id: 'woo', manifest: ['title' => 'Woo']);
		$store = $this->createMock(StarterStore::class);
		$reads = [];
		$store->method('rows')->willReturnCallback(
			static function (string $configKey, array $filters) use (&$reads): array {
				$reads[] = [$configKey, $filters];
				if ($configKey !== 'shipped_origin_schema') {
					return [];
				}

				return [
					['set' => 'vth', 'setVersion' => '1.4.0', 'targetSchema' => 'caseType', 'targetObject' => 'ct-1'],
					['set' => 'subsidie', 'setVersion' => '1.10.0', 'targetSchema' => 'caseType', 'targetObject' => 'ct-2'],
					['set' => 'woo', 'setVersion' => '2.0.0', 'targetSchema' => 'caseType', 'targetObject' => 'ct-3'],
				];
			}
		);
		$slugReads = 0;
		$store->method('schemaIdOf')->willReturnCallback(
			static function () use (&$slugReads): string {
				$slugReads++;
				return '';
			}
		);
		$store->expects($this->never())->method('row');

		$tabs = $this->tabs(store: $store)->installed();

		$this->assertSame(
			expected: [
				['shipped_origin_schema', ['set' => ['subsidie', 'vth'], '_limit' => 1000]],
				['case_type_schema', ['_ids' => ['ct-2', 'ct-1'], '_limit' => 2]],
			],
			actual: $reads,
			message: 'one ledger read for every package, and one item read for every schema'
		);

		$this->assertSame(expected: ['subsidie', 'vth'], actual: array_column($tabs, 'id'));
		$this->assertSame(expected: ['1.10.0', '1.4.0'], actual: array_column($tabs, 'version'));
		$this->assertSame(expected: [['id' => 'ct-2', 'title' => '', 'status' => '']], actual: $tabs[0]['lists']['caseTypes']);
		$this->assertSame(expected: [['id' => 'ct-1', 'title' => '', 'status' => '']], actual: $tabs[1]['lists']['caseTypes']);
		$this->assertSame(
			expected: $this->slugReadsForOnePass(),
			actual: $slugReads,
			message: 'the schema slugs are read once, not once per tab'
		);
	}//end testEveryDeclaredPackageIsReadFromTheLedgerInOneRequest()

	/**
	 * How many schema ids one slug pass reads: every list slug that has a config key.
	 *
	 * @return int
	 */
	private function slugReadsForOnePass(): int {
		$reads = 0;
		foreach (PackageAdminTab::LISTS as $slugs) {
			foreach ($slugs as $slug) {
				if ((SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug] ?? '') !== '') {
					$reads++;
				}
			}
		}

		return $reads;
	}//end slugReadsForOnePass()

	public function testAnItemThisAppDoesNotStoreKeepsItsIdWithoutATitle(): void {
		$this->package('vth', ['adminTab' => ['title' => 'VTH', 'lists' => ['feeRules']]]);
		$ledger = ['vth' => [['set' => 'vth', 'setVersion' => '1.0.0', 'targetSchema' => 'FeeSchedule', 'targetObject' => 'fee-1']]];

		// A read without a schema would land on whatever answers for no config key: it must not be made.
		$tabs = $this->tabs($this->store(ledger: $ledger, objects: ['' => ['fee-1' => ['title' => 'Not this app\'s']]]))->installed();

		$this->assertSame(['feeRules' => [['id' => 'fee-1', 'title' => '', 'status' => '']]], $tabs[0]['lists']);
	}//end testAnItemThisAppDoesNotStoreKeepsItsIdWithoutATitle()

	/**
	 * Every item of one schema is read in one request, across lists and tabs; an item the read does not return keeps its id without a title.
	 *
	 * @return void
	 */
	public function testTheItemsOfOneSchemaAreReadInOneRequest(): void {
		$this->package(id: 'vth', manifest: ['adminTab' => ['title' => 'VTH', 'lists' => ['templates']]]);
		$ledger = [
			'vth' => [
				['set' => 'vth', 'setVersion' => '1.0.0', 'targetSchema' => 'contentTemplate', 'targetObject' => 'tp-1'],
				['set' => 'vth', 'setVersion' => '1.0.0', 'targetSchema' => 'contentTemplate', 'targetObject' => 'tp-2'],
				['set' => 'vth', 'setVersion' => '1.0.0', 'targetSchema' => 'contentTemplate', 'targetObject' => 'tp-gone'],
			],
		];
		$configKey = SchemaSlugMap::SLUG_TO_CONFIG_KEY['contentTemplate'];
		$objects = [$configKey => ['tp-1' => ['title' => 'Besluit'], 'tp-2' => ['title' => 'Brief', 'status' => 'active']]];
		$store = $this->store(ledger: $ledger, objects: $objects);

		$tabs = $this->tabs(store: $store)->installed();

		$this->assertSame(
			expected: [
				['id' => 'tp-1', 'title' => 'Besluit', 'status' => ''],
				['id' => 'tp-2', 'title' => 'Brief', 'status' => 'active'],
				['id' => 'tp-gone', 'title' => '', 'status' => ''],
			],
			actual: $tabs[0]['lists']['templates']
		);
	}//end testTheItemsOfOneSchemaAreReadInOneRequest()
}//end class
