<?php

/**
 * CaseFlowSeedLifecycle edge tests: no template schema, a fresh template, odd stored shapes.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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

namespace OCA\Dossiq\Tests\Unit\Repair;

use JsonSerializable;
use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Repair\CaseFlowSeedLifecycle;
use OCA\Dossiq\Repair\CaseFlowSeedRun;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The lifecycle seed's less travelled paths.
 */
#[CoversClass(\OCA\Dossiq\Repair\CaseFlowSeedLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Repair\CaseFlowSeedRun::class)]
#[UsesClass(\OCA\Dossiq\Repair\CaseFlowSeedPhaseBackfill::class)]
#[UsesClass(\OCA\Dossiq\Service\Workflow\BackfilledTemplateShape::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Repair\TransitionPairs::class)]
class CaseFlowSeedLifecycleCoverageTest extends TestCase {

	/**
	 * The declared case type: two statuses, one real edge, one stray entry.
	 */
	private const DECLARED = [
		'lifecycle' => [
			'initial' => 'intake',
			'edges' => ['not an edge', ['from' => 'intake', 'to' => 'closed']],
		],
	];

	/**
	 * A store answering the given case type, templates and save result.
	 *
	 * @param array<string, mixed>             $caseType  The stored case type.
	 * @param array<int, array<string, mixed>> $templates The stored templates.
	 * @param mixed                            $created   What saveObject answers.
	 *
	 * @return object The store.
	 */
	private static function store(array $caseType, array $templates, mixed $created = null): object {
		return new class ($caseType, $templates, $created) {
			/**
			 * The patches written.
			 *
			 * @var array<int, array{id: string, data: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * The objects saved.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * The template searches made.
			 *
			 * @var integer
			 */
			public int $searches = 0;

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>             $caseType  The case type.
			 * @param array<int, array<string, mixed>> $templates The templates.
			 * @param mixed                            $created   The save result.
			 */
			public function __construct(private array $caseType, private array $templates, private mixed $created) {
			}

			/**
			 * The case type.
			 *
			 * @param int|string $id      The id.
			 * @param mixed      $options Ignored.
			 *
			 * @return array<string, mixed> The case type.
			 */
			public function find(int|string $id, mixed $options = null): array {
				return $this->caseType;
			}

			/**
			 * The templates.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>> The templates.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->searches++;

				return $this->templates;
			}

			/**
			 * Record a patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed> The patched object.
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = ['id' => $patch->objectId, 'data' => $patch->data];

				return $patch->data + ['id' => $patch->objectId];
			}

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return mixed The configured result.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				$this->saved[] = $object;

				return $this->created;
			}
		};
	}//end store()

	/**
	 * Apply the declared lifecycle for case type ct-1.
	 *
	 * @param object $store     The store.
	 * @param string $templates The template schema.
	 *
	 * @return void
	 */
	private function apply(object $store, string $templates): void {
		$rows = [
			['id' => 'st-intake', 'name' => 'Ontvangen', 'role' => 'intake', 'order' => 1],
			['id' => 'st-done', 'name' => 'Afgehandeld', 'role' => 'closed', 'order' => 2, 'isFinal' => true],
		];
		$lookup = $this->createMock(StatusTypeLookupInterface::class);
		$lookup->method('rowsOf')->willReturn($rows);
		$lookup->method('statusesOf')->willReturn(array_column($rows, 'name', 'id'));

		$run = new CaseFlowSeedRun(
			objectService: $store,
			schemas: ['register' => 'dossiq', 'caseType' => 'caseType', 'statusType' => 'statusType'],
			data: [],
			output: $this->createMock(IOutput::class)
		);
		$run->caseTypeId = 'ct-1';

		(new CaseFlowSeedLifecycle(statuses: $lookup))->apply(run: $run, caseType: self::DECLARED, templates: $templates);
	}//end apply()

	/**
	 * Without a template schema only the opening status is set; no template is looked for.
	 *
	 * @return void
	 */
	public function testWithoutATemplateSchemaOnlyTheOpeningStatusIsSet(): void {
		$store = self::store(caseType: ['id' => 'ct-1'], templates: []);

		$this->apply(store: $store, templates: '');

		self::assertSame(expected: [['id' => 'ct-1', 'data' => ['initialStatus' => 'st-intake']]], actual: $store->patches);
		self::assertSame(expected: 0, actual: $store->searches);
	}//end testWithoutATemplateSchemaOnlyTheOpeningStatusIsSet()

	/**
	 * A case type without a title gets a template named Workflow, linked through the entity's serialised id.
	 *
	 * @return void
	 */
	public function testAFreshTemplateIsTitledWorkflowAndLinked(): void {
		$created = new class implements JsonSerializable {
			/**
			 * The saved entity.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'tpl-new'];
			}
		};
		$store = self::store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-intake'], templates: [], created: $created);

		$this->apply(store: $store, templates: 'workflowTemplate');

		self::assertCount(expectedCount: 1, haystack: $store->saved);
		self::assertSame(expected: 'Workflow', actual: $store->saved[0]['title']);
		$transitions = json_decode($store->saved[0]['transitions'], true);
		$pairs = array_map(static fn (array $t): array => [$t['fromStatus'], $t['toStatus'], $t['label']], $transitions);
		self::assertSame(expected: [['st-intake', 'st-done', 'Afgehandeld']], actual: $pairs);
		self::assertSame(expected: [['id' => 'ct-1', 'data' => ['workflowDefinition' => 'tpl-new']]], actual: $store->patches);
	}//end testAFreshTemplateIsTitledWorkflowAndLinked()

	/**
	 * A save that answers no usable id links nothing.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnIdLinksNothing(): void {
		$store = self::store(
			caseType: ['id' => 'ct-1', 'title' => 'Melding', 'initialStatus' => 'st-intake'],
			templates: [],
			created: ['id' => ['not', 'scalar']]
		);

		$this->apply(store: $store, templates: 'workflowTemplate');

		self::assertSame(expected: 'Melding', actual: $store->saved[0]['title']);
		self::assertSame(expected: [], actual: $store->patches);
	}//end testASaveWithoutAnIdLinksNothing()

	/**
	 * Transitions stored as unreadable text count as none, so the declared edge is written.
	 *
	 * @return void
	 */
	public function testUnreadableStoredTransitionsCountAsNone(): void {
		$store = self::store(caseType: ['id' => 'ct-1', 'initialStatus' => 'st-intake'], templates: [['id' => 'tpl-1', 'transitions' => 'not json']]);

		$this->apply(store: $store, templates: 'workflowTemplate');

		self::assertCount(expectedCount: 1, haystack: $store->patches);
		self::assertSame(expected: 'tpl-1', actual: $store->patches[0]['id']);
		$written = json_decode($store->patches[0]['data']['transitions'], true);
		self::assertSame(expected: ['st-intake', 'st-done'], actual: [$written[0]['fromStatus'], $written[0]['toStatus']]);
		self::assertCount(expectedCount: 1, haystack: $written);
	}//end testUnreadableStoredTransitionsCountAsNone()
}//end class
