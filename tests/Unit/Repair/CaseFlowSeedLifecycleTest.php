<?php

/**
 * Unit tests for CaseFlowSeedLifecycle.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CaseFlowSeedLifecycle;
use OCA\Dossiq\Repair\CaseFlowSeedRun;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The seeded case type gets its opening status and the edges its flow walks.
 */
class CaseFlowSeedLifecycleTest extends TestCase {
	private const SCHEMAS = [
		'register' => 'dossiq',
		'caseType' => 'caseType',
		'statusType' => 'statusType',
		'case' => 'case',
	];

	private const ROWS = [
		['id' => 'st-intake', 'name' => 'Ontvangen', 'role' => 'intake', 'order' => 1],
		['id' => 'st-wait', 'name' => 'Wacht op aanvulling', 'role' => 'pending-info', 'order' => 2],
		['id' => 'st-work', 'name' => 'In behandeling', 'role' => 'in-progress', 'order' => 3],
		['id' => 'st-done', 'name' => 'Afgehandeld', 'role' => 'closed', 'order' => 4, 'isFinal' => true],
	];

	private const DECLARED = [
		'title' => 'Kleine bouwactiviteit',
		'lifecycle' => [
			'initial' => 'intake',
			'edges' => [
				['from' => 'intake', 'to' => 'pending-info'],
				['from' => 'intake', 'to' => 'in-progress'],
				['from' => 'in-progress', 'to' => 'closed'],
				['from' => 'in-progress', 'to' => 'unknown-role'],
			],
		],
	];

	/**
	 * An object service double holding a case type and its templates.
	 *
	 * @param array<string, mixed>             $caseType  The stored case type.
	 * @param array<int, array<string, mixed>> $templates The stored templates.
	 *
	 * @return object The double; `patches` and `saved` record the writes.
	 */
	private function store(array $caseType, array $templates): object {
		return new class($caseType, $templates) {
			/** @var array<int, array{id: string, data: array<string, mixed>}> */
			public array $patches = [];

			/** @var array<int, array<string, mixed>> */
			public array $saved = [];

			/** @var array<int, array<string, mixed>> */
			public array $queries = [];

			public function __construct(public array $caseType, public array $templates) {
			}

			public function find(int|string $id, mixed $options = null): array {
				return $this->caseType;
			}

			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->queries[] = $filters;

				return $this->templates;
			}

			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = ['id' => $patch->objectId, 'data' => $patch->data];
				return $patch->data + ['id' => $patch->objectId];
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$this->saved[] = $object;
				return $object + ['id' => 'tpl-new'];
			}
		};
	}//end store()

	/**
	 * Apply the declared lifecycle against a store.
	 *
	 * @param object $store The object service double.
	 *
	 * @return void
	 */
	private function apply(object $store): void {
		$lookup = $this->createMock(StatusTypeLookup::class);
		$lookup->method('rowsOf')->willReturn(self::ROWS);
		$lookup->method('statusesOf')->willReturn(array_column(self::ROWS, 'name', 'id'));

		$run = new CaseFlowSeedRun(
			objectService: $store,
			schemas: self::SCHEMAS,
			data: [],
			output: $this->createMock(IOutput::class)
		);
		$run->caseTypeId = 'ct-1';

		(new CaseFlowSeedLifecycle(statuses: $lookup))->apply(run: $run, caseType: self::DECLARED, templates: 'workflowTemplate');
	}//end apply()

	/**
	 * The patches written to one object.
	 *
	 * @param object $store The double.
	 * @param string $id    The object id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function patchesOf(object $store, string $id): array {
		return array_column(array_values(array_filter($store->patches, static fn (array $p): bool => $p['id'] === $id)), 'data');
	}//end patchesOf()

	public function testACaseTypeWithoutAnOpeningStatusGetsTheDeclaredOne(): void {
		$store = $this->store(caseType: ['id' => 'ct-1', 'title' => 'Kleine bouwactiviteit'], templates: [['id' => 'tpl-1', 'transitions' => []]]);

		$this->apply($store);

		$this->assertContains(['initialStatus' => 'st-intake'], $this->patchesOf($store, 'ct-1'));
	}//end testACaseTypeWithoutAnOpeningStatusGetsTheDeclaredOne()

	public function testAnOpeningStatusAlreadySetIsLeftAlone(): void {
		$store = $this->store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-work'], templates: [['id' => 'tpl-1', 'transitions' => []]]);

		$this->apply($store);

		$this->assertSame([], $this->patchesOf($store, 'ct-1'));
	}//end testAnOpeningStatusAlreadySetIsLeftAlone()

	public function testTheTemplateGainsOnlyTheEdgesItLacks(): void {
		$existing = [
			['id' => 'e-1', 'fromStatus' => 'st-intake', 'toStatus' => 'st-wait', 'label' => 'Wacht op aanvulling'],
			['id' => 'e-2', 'fromStatus' => 'st-wait', 'toStatus' => 'st-work', 'label' => 'In behandeling'],
		];
		$store = $this->store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-intake'], templates: [['id' => 'tpl-1', 'transitions' => $existing]]);

		$this->apply($store);

		$patches = $this->patchesOf($store, 'tpl-1');
		$this->assertCount(1, $patches);
		$this->assertIsString($patches[0]['transitions'], 'the schema stores transitions as JSON text');
		$written = json_decode($patches[0]['transitions'], true);

		$pairs = array_map(static fn (array $t): string => $t['fromStatus'] . '>' . $t['toStatus'], $written);
		$this->assertSame(['st-intake>st-wait', 'st-wait>st-work', 'st-intake>st-work', 'st-work>st-done'], $pairs);
		$this->assertSame('e-1', $written[0]['id'], 'an existing edge keeps its id');
		$this->assertSame('Afgehandeld', $written[3]['label'], 'a new edge is labelled with its target status');
	}//end testTheTemplateGainsOnlyTheEdgesItLacks()

	public function testATemplateThatHasEveryEdgeIsNotWritten(): void {
		$all = [
			['fromStatus' => 'st-intake', 'toStatus' => 'st-wait'],
			['fromStatus' => 'st-intake', 'toStatus' => 'st-work'],
			['fromStatus' => 'st-work', 'toStatus' => 'st-done'],
		];
		$store = $this->store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-intake'], templates: [['id' => 'tpl-1', 'transitions' => json_encode($all)]]);

		$this->apply($store);

		$this->assertSame([], $store->patches);
	}//end testATemplateThatHasEveryEdgeIsNotWritten()

	public function testATemplateWithoutAnIdIsNotWrittenAndTheLookupIsBounded(): void {
		$store = $this->store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-intake'], templates: [['transitions' => json_encode([])]]);

		$this->apply($store);

		$this->assertSame([], $store->patches);
		$this->assertSame(['caseType' => 'ct-1', '_limit' => 100], $store->queries[0]);
	}//end testATemplateWithoutAnIdIsNotWrittenAndTheLookupIsBounded()

	public function testACaseTypeWithNoTemplateGetsOnePinnedOnIt(): void {
		$store = $this->store(caseType: ['id' => 'ct-1', 'title' => 'Kleine bouwactiviteit', 'initialStatus' => 'st-intake'], templates: []);

		$this->apply($store);

		$this->assertCount(1, $store->saved);
		$template = $store->saved[0];
		$this->assertSame('ct-1', $template['caseType']);
		$this->assertTrue($template['isActive']);
		$this->assertSame('published', $template['lifecycleStatus']);
		$this->assertCount(3, json_decode($template['transitions'], true));
		$this->assertContains(['workflowDefinition' => 'tpl-new'], $this->patchesOf($store, 'ct-1'));
	}//end testACaseTypeWithNoTemplateGetsOnePinnedOnIt()

	public function testACaseTypeThatDeclaresNoLifecycleIsNotTouched(): void {
		$store = $this->store(caseType: ['id' => 'ct-1'], templates: []);
		$lookup = $this->createMock(StatusTypeLookup::class);
		$lookup->expects($this->never())->method('rowsOf');
		$run = new CaseFlowSeedRun(objectService: $store, schemas: self::SCHEMAS, data: [], output: $this->createMock(IOutput::class));
		$run->caseTypeId = 'ct-1';

		(new CaseFlowSeedLifecycle(statuses: $lookup))->apply(run: $run, caseType: ['title' => 'x'], templates: 'workflowTemplate');

		$this->assertSame([], $store->patches);
		$this->assertSame([], $store->saved);
	}//end testACaseTypeThatDeclaresNoLifecycleIsNotTouched()
}//end class
