<?php

/**
 * CaseTypeStore edge-case unit tests
 *
 * The unconfigured and failing store, the active workflow template choice,
 * the version chain and catalogue reads, the shared rows, and the shapes a
 * row id and a store answer come in.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of CaseTypeStore.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class CaseTypeStoreEdgesTest extends TestCase {

	/**
	 * The object service double: records every call, answers from $rows / $results.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Build the object service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * Every find id asked.
			 *
			 * @var array<int, string>
			 */
			public array $finds = [];

			/**
			 * Every search asked, as [query, rbac, multitenancy].
			 *
			 * @var array<int, array{0: array<string, mixed>, 1: bool, 2: bool}>
			 */
			public array $searches = [];

			/**
			 * Rows by id for find().
			 *
			 * @var array<string, mixed>
			 */
			public array $rows = [];

			/**
			 * What searchObjects() answers.
			 *
			 * @var mixed
			 */
			public mixed $results = [];

			/**
			 * Whether every call throws.
			 *
			 * @var bool
			 */
			public bool $fail = false;

			/**
			 * The row for an id, or nothing.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return mixed
			 */
			public function find(string $id, mixed $options = null): mixed {
				$this->finds[] = $id;
				if ($this->fail === true) {
					throw new RuntimeException('store down');
				}

				return ($this->rows[$id] ?? null);
			}

			/**
			 * The configured answer.
			 *
			 * @param array<string, mixed> $query         The query.
			 * @param bool                 $_rbac         Whether RBAC applies.
			 * @param bool                 $_multitenancy Whether multitenancy applies.
			 *
			 * @return mixed
			 */
			public function searchObjects(array $query, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$this->searches[] = [$query, $_rbac, $_multitenancy];
				if ($this->fail === true) {
					throw new RuntimeException('store down');
				}

				return $this->results;
			}
		};
	}//end setUp()

	/**
	 * The store over the double with this configuration.
	 *
	 * @param array<string, string> $config      Config values by key; unlisted keys answer '65'.
	 * @param bool                  $withObjects Whether the bridge to OpenRegister resolves.
	 *
	 * @return CaseTypeStore
	 */
	private function store(array $config = ['register' => '42'], bool $withObjects = true): CaseTypeStore {
		$settings = $this->createMock(SettingsService::class);
		$objects = null;
		if ($withObjects === true) {
			$objects = $this->objects;
		}

		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? '65'));

		return new CaseTypeStore(settingsService: $settings);
	}//end store()

	/**
	 * An unconfigured or unreachable store, or an empty id, answers empty without asking OpenRegister.
	 *
	 * @return void
	 */
	public function testUnconfiguredStoreAnswersEmptyWithoutReading(): void {
		foreach ([$this->store(withObjects: false), $this->store(config: ['register' => '']), $this->store(config: ['register' => '42', 'case_type_schema' => ''])] as $store) {
			$this->assertSame(expected: [], actual: $store->readCaseType(caseTypeId: 'ct-1'));
			$this->assertSame(expected: [], actual: $store->versionsWithIdentifier(identifier: 'zt-1'));
			$this->assertSame(expected: [], actual: $store->everyCaseType());
		}

		$this->assertSame(expected: [], actual: $this->store()->readCaseType(caseTypeId: ''));
		$this->assertSame(expected: [], actual: $this->store()->rowsOfType(schemaKey: 'status_type_schema', caseTypeId: ''));
		$this->assertSame(expected: [], actual: $this->store()->versionsWithIdentifier(identifier: "  \n"));

		$this->assertSame(expected: [], actual: $this->objects->finds);
		$this->assertSame(expected: [], actual: $this->objects->searches);
	}//end testUnconfiguredStoreAnswersEmptyWithoutReading()

	/**
	 * A failing search answers empty and is not kept: the next read asks again.
	 *
	 * @return void
	 */
	public function testFailingSearchAnswersEmptyAndIsNotKept(): void {
		$store = $this->store();
		$this->objects->fail = true;

		$this->assertSame(expected: [], actual: $store->sharedRows(schemaKey: 'property_definition_schema'));
		$this->assertSame(expected: [], actual: $store->everyCaseType());

		$this->objects->fail = false;
		$this->objects->results = [['id' => 'pd-1']];
		$this->assertSame(expected: [['id' => 'pd-1']], actual: $store->sharedRows(schemaKey: 'property_definition_schema'));
		$this->assertCount(expectedCount: 3, haystack: $this->objects->searches);
	}//end testFailingSearchAnswersEmptyAndIsNotKept()

	/**
	 * Shared rows are searched with caseType IS NULL on the configured schema.
	 *
	 * @return void
	 */
	public function testSharedRowsSearchForRowsWithoutCaseType(): void {
		$this->store(config: ['register' => '42', 'property_definition_schema' => '77'])->sharedRows(schemaKey: 'property_definition_schema');

		$this->assertSame(
			expected: [[['@self' => ['register' => '42', 'schema' => '77'], 'caseType' => 'IS NULL', '_limit' => 200], true, true]],
			actual: $this->objects->searches
		);
	}//end testSharedRowsSearchForRowsWithoutCaseType()

	/**
	 * The version chain is a bare identifier filter on the case type schema, trimmed.
	 *
	 * @return void
	 */
	public function testVersionsWithIdentifierFilterOnBareIdentifier(): void {
		$this->objects->results = ['results' => [['id' => 'v1'], ['id' => 'v2']], 'total' => 2];

		$rows = $this->store(config: ['register' => '42', 'case_type_schema' => '11'])->versionsWithIdentifier(identifier: ' zt-klacht ');

		$this->assertSame(expected: [['id' => 'v1'], ['id' => 'v2']], actual: $rows);
		$this->assertSame(
			expected: [[['@self' => ['register' => '42', 'schema' => '11'], 'identifier' => 'zt-klacht', '_limit' => 200], true, true]],
			actual: $this->objects->searches
		);
	}//end testVersionsWithIdentifierFilterOnBareIdentifier()

	/**
	 * The catalogue reads 200 as the caller, and 5000 with the scope lifted when asked.
	 *
	 * @return void
	 */
	public function testEveryCaseTypeLimitAndScope(): void {
		$this->objects->results = [['id' => 'ct-1'], 'not a row', ['id' => 'ct-2']];
		$store = $this->store(config: ['register' => '42', 'case_type_schema' => '11']);

		$this->assertSame(expected: [['id' => 'ct-1'], ['id' => 'ct-2']], actual: $store->everyCaseType());
		$store->everyCaseType(scope: ['_rbac' => false, '_multitenancy' => false]);

		$this->assertSame(
			expected: [
				[['@self' => ['register' => '42', 'schema' => '11'], '_limit' => 200], true, true],
				[['@self' => ['register' => '42', 'schema' => '11'], '_limit' => 5000], false, false],
			],
			actual: $this->objects->searches
		);
	}//end testEveryCaseTypeLimitAndScope()

	/**
	 * A search answering neither a list nor an envelope of one reads as no rows.
	 *
	 * @return void
	 */
	public function testNonListAnswerReadsAsNoRows(): void {
		$this->objects->results = 'nonsense';
		$this->assertSame(expected: [], actual: $this->store()->everyCaseType());

		$this->objects->results = ['results' => null];
		$this->assertSame(expected: [], actual: $this->store()->everyCaseType());
	}//end testNonListAnswerReadsAsNoRows()

	/**
	 * A named template that resolves wins, whether named by uuid or expanded row.
	 *
	 * @return void
	 */
	public function testNamedTemplateWins(): void {
		$this->objects->rows['wt-named'] = ['id' => 'wt-named', 'title' => 'Named'];

		$this->assertSame(expected: ['id' => 'wt-named', 'title' => 'Named'], actual: $this->store()->activeTemplate(caseTypeId: 'ct-1', named: ' wt-named '));
		$this->assertSame(expected: ['id' => 'wt-named', 'title' => 'Named'], actual: $this->store()->activeTemplate(caseTypeId: 'ct-1', named: ['@self' => ['id' => 'wt-named']]));
		$this->assertSame(expected: [], actual: $this->objects->searches, message: 'no fallback search when the named template resolves');
	}//end testNamedTemplateWins()

	/**
	 * A name that does not resolve falls back to the active template of the case type.
	 *
	 * @return void
	 */
	public function testUnresolvedNameFallsBackToActiveTemplate(): void {
		$this->objects->results = [
			['id' => 'wt-1', 'isActive' => false],
			['id' => 'wt-2', 'isActive' => 'true'],
			['id' => 'wt-3', 'isActive' => true],
			['id' => 'wt-4', 'isActive' => true],
		];

		$template = $this->store(config: ['register' => '42', 'workflow_template_schema' => '33'])->activeTemplate(caseTypeId: 'ct-1', named: 'wt-gone');

		$this->assertSame(expected: ['id' => 'wt-3', 'isActive' => true], actual: $template);
		$this->assertSame(expected: ['wt-gone'], actual: $this->objects->finds);
		$this->assertSame(
			expected: [[['@self' => ['register' => '42', 'schema' => '33'], 'caseType' => 'ct-1', '_limit' => 200], true, true]],
			actual: $this->objects->searches
		);
	}//end testUnresolvedNameFallsBackToActiveTemplate()

	/**
	 * Templates none of which is active answer the first; none at all answers [].
	 *
	 * @return void
	 */
	public function testUnmarkedTemplatesAnswerTheFirstAndNoneAnswerEmpty(): void {
		$this->objects->results = [['id' => 'wt-1'], ['id' => 'wt-2', 'isActive' => false]];
		$this->assertSame(expected: ['id' => 'wt-1'], actual: $this->store()->activeTemplate(caseTypeId: 'ct-1'));
		$this->assertSame(expected: [], actual: $this->objects->finds, message: 'no name, no find');

		$this->objects->results = [];
		$this->assertSame(expected: [], actual: $this->store()->activeTemplate(caseTypeId: 'ct-1', named: null));
	}//end testUnmarkedTemplatesAnswerTheFirstAndNoneAnswerEmpty()

	/**
	 * A row id is read from id, then uuid, then @self.id.
	 *
	 * @return void
	 */
	public function testRowIdShapes(): void {
		$store = $this->store();

		$this->assertSame(expected: 'a', actual: $store->rowId(row: ['id' => 'a', 'uuid' => 'b', '@self' => ['id' => 'c']]));
		$this->assertSame(expected: 'b', actual: $store->rowId(row: ['uuid' => 'b', '@self' => ['id' => 'c']]));
		$this->assertSame(expected: 'c', actual: $store->rowId(row: ['@self' => ['id' => 'c']]));
		$this->assertSame(expected: '', actual: $store->rowId(row: ['@self' => 'c']));
		$this->assertSame(expected: '', actual: $store->rowId(row: ['@self' => []]));
		$this->assertSame(expected: '7', actual: $store->rowId(row: ['id' => 7]));
	}//end testRowIdShapes()

	/**
	 * A reference is a trimmed string or an expanded row's id.
	 *
	 * @return void
	 */
	public function testReferenceIdShapes(): void {
		$store = $this->store();

		$this->assertSame(expected: 'ct-1', actual: $store->referenceId(value: '  ct-1 '));
		$this->assertSame(expected: 'ct-2', actual: $store->referenceId(value: ['uuid' => 'ct-2']));
		$this->assertSame(expected: '', actual: $store->referenceId(value: null));
	}//end testReferenceIdShapes()
}//end class
