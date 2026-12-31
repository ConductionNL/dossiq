<?php

/**
 * Repair-step tests for the inspection run carry-over.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CarryInspectionRunsOntoTasks;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineInboxQuery;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see CarryInspectionRunsOntoTasks}.
 */
#[CoversClass(\OCA\Dossiq\Repair\CarryInspectionRunsOntoTasks::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionRunCarryOver::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\OfflineChecklistResult::class)]
#[UsesClass(\OCA\Dossiq\Service\ChecklistService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ChecklistPayloadReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class CarryInspectionRunsOntoTasksTest extends TestCase {

	/**
	 * Every source is carried once; a second run carries nothing; a refusal is counted.
	 *
	 * @return void
	 */
	public function testEachRunIsCarriedOnceAndARefusalIsCounted(): void {
		$tasks = self::taskLayer(refuse: 'inspectionResult/c-bad');
		$store = self::store(
			[
				'inspectionChecklistTemplate' => [['@self' => ['id' => 't-1'], 'name' => 'Fundering', 'legacyRef' => 'inspectieChecklist/a-1', 'sections' => []]],
				'inspectionReport' => [['@self' => ['id' => 'r-1'], 'case' => 'case-1', 'checklist' => 'a-1', 'inspector' => 'u1', 'result' => 'conform', 'items' => []]],
				'inspectionChecklistRun' => [['@self' => ['id' => 'b-1'], 'case' => 'case-1', 'template' => 't-1', 'status' => 'submitted', 'inspector' => 'u1', 'responses' => []]],
				'inspectionResult' => [['@self' => ['id' => 'c-bad'], 'case' => 'case-2', 'checklist' => 'x', 'completedBy' => 'u2', 'answers' => []]],
			]
		);

		$first = $this->createMock(IOutput::class);
		$first->expects($this->once())->method('warning')->with($this->stringContains('inspectionResult/c-bad'));
		$first->expects($this->once())->method('info')->with($this->stringContains('2 carried, 0 already carried, 1 failed'));
		$this->step(store: $store, tasks: $tasks)->run($first);

		$this->assertSame(['inspectionReport/r-1', 'inspectionChecklistRun/b-1'], array_map(static fn (array $t): string => $t['metadata']['legacyRef'], $tasks->imported));
		$this->assertSame('t-1', $tasks->imported[0]['templateId'], 'the report found the template folded from its checklist');
		$this->assertSame([7, 11], [$tasks->imported[0]['registerId'], $tasks->imported[0]['schemaId']]);
		$this->assertSame('system:dossiq', $tasks->actors[0]);

		$second = $this->createMock(IOutput::class);
		$second->expects($this->once())->method('info')->with($this->stringContains('0 carried, 2 already carried, 1 failed'));
		$this->step(store: $store, tasks: $tasks)->run($second);
		$this->assertCount(2, $tasks->imported);
	}//end testEachRunIsCarriedOnceAndARefusalIsCounted()

	/**
	 * A report carried before its schema was renamed is not carried again under the new slug.
	 *
	 * @return void
	 */
	public function testAReportCarriedUnderItsDutchSlugIsNotCarriedAgain(): void {
		$tasks = self::taskLayer(refuse: '');
		$tasks->imported[] = ['objectUuid' => 'case-1', 'kind' => 'inspection', 'metadata' => ['legacyRef' => 'inspectieRapport/r-1']];
		$store = self::store(
			['inspectionReport' => [['@self' => ['id' => 'r-1'], 'case' => 'case-1', 'checklist' => 'a-1', 'inspector' => 'u1', 'result' => 'conform', 'items' => []]]]
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('0 carried, 1 already carried, 0 failed'));
		$this->step(store: $store, tasks: $tasks)->run($output);

		$this->assertCount(1, $tasks->imported);
	}//end testAReportCarriedUnderItsDutchSlugIsNotCarriedAgain()

	/**
	 * An offline leaf result is carried onto the case and inspector of its
	 * planned inspection; one whose planned inspection names no case is not.
	 *
	 * @return void
	 */
	public function testAnOfflineResultIsCarriedOntoItsPlannedInspectionsCase(): void {
		$tasks = self::taskLayer(refuse: '');
		$store = self::store(
			rows: [
				'inspectionChecklistTemplate' => [['@self' => ['id' => 't-c'], 'name' => 'Brand', 'legacyRef' => 'inspectionChecklist/c-1', 'sections' => []]],
				'fieldInspection' => [
					['@self' => ['id' => 'fi-1'], 'caseRef' => 'case-9', 'inspectorRef' => 'inspecteur-b'],
					['@self' => ['id' => 'fi-2'], 'inspectorRef' => 'inspecteur-b'],
				],
				'checklistResult' => [
					[
						'@self' => ['id' => 'cr-1'],
						'inspectionRef' => 'fi-1',
						'checklistTemplateRef' => 'c-1',
						'items' => [['questionId' => 'q1', 'answer' => 'no', 'evidenceRefs' => ['41'], 'answeredAt' => '2026-11-01T09:00:00Z']],
					],
					['@self' => ['id' => 'cr-2'], 'inspectionRef' => 'fi-2', 'checklistTemplateRef' => 'c-1', 'items' => []],
				],
			]
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			'Inspection run checklistResult/cr-2 names no planned inspection with a case; not carried over.'
		);
		$output->expects($this->once())->method('info')->with($this->stringContains(string: '1 carried, 0 already carried, 1 failed'));
		$this->step(store: $store, tasks: $tasks)->run($output);

		$this->assertCount(expectedCount: 1, haystack: $tasks->imported);
		$task = $tasks->imported[0];
		$this->assertSame(expected: 'case-9', actual: $task['objectUuid']);
		$this->assertSame(expected: 'inspecteur-b', actual: $task['assignee']);
		$this->assertSame(expected: 't-c', actual: $task['templateId'], message: 'the result found the template folded from its checklist');
		$this->assertSame(expected: 'checklistResult/cr-1', actual: $task['metadata']['legacyRef']);
		$this->assertSame(expected: 'fi-1', actual: $task['metadata']['inspection']);
		$this->assertSame(expected: [['itemId' => 'q1', 'value' => 'nee', 'photos' => ['41']]], actual: $task['responses']);
		$this->assertSame(expected: ['41'], actual: $task['evidence']);
	}//end testAnOfflineResultIsCarriedOntoItsPlannedInspectionsCase()

	/**
	 * Without the task layer the step says so and does nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheTaskLayerTheStepSkips(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('Skipping'));

		(new CarryInspectionRunsOntoTasks($settings, $this->createMock(EngineInboxQuery::class), $this->createMock(LoggerInterface::class)))->run($output);
	}//end testWithoutTheTaskLayerTheStepSkips()

	/**
	 * A fresh step over the store and the task layer, with an inbox reading what was imported.
	 *
	 * @param object $store The object store.
	 * @param object $tasks The task layer.
	 *
	 * @return CarryInspectionRunsOntoTasks The step.
	 */
	private function step(object $store, object $tasks): CarryInspectionRunsOntoTasks {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getOpenRegisterClass')->willReturn($tasks);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '7'], ['case_schema', '', '11']]);

		$inbox = $this->createMock(EngineInboxQuery::class);
		$inbox->method('scope')->willReturn('all');
		$inbox->method('rows')->willReturnCallback(
			static fn (array $criteria): array => array_values(
				array_filter($tasks->imported, static fn (array $t): bool => $t['objectUuid'] === $criteria['objectUuid'] && $t['kind'] === $criteria['kind'])
			)
		);

		return new CarryInspectionRunsOntoTasks($settings, $inbox, $this->createMock(LoggerInterface::class));
	}//end step()

	/**
	 * A task layer recording imports, refusing one legacy reference.
	 *
	 * @param string $refuse The legacyRef to refuse.
	 *
	 * @return object The layer.
	 */
	private static function taskLayer(string $refuse): object {
		return new class($refuse) {
			/**
			 * Imported task fields.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $imported = [];

			/**
			 * The actors of each import.
			 *
			 * @var array<int, string|null>
			 */
			public array $actors = [];

			/**
			 * Hold the reference to refuse.
			 *
			 * @param string $refuse The legacyRef.
			 */
			public function __construct(private readonly string $refuse) {
			}//end __construct()

			/**
			 * Record an import, or refuse it.
			 *
			 * @param array<string, mixed> $data  The task fields.
			 * @param string|null          $actor The actor.
			 *
			 * @return object The task.
			 */
			public function import(array $data, ?string $actor): object {
				if ($data['metadata']['legacyRef'] === $this->refuse) {
					throw new \RuntimeException('refused');
				}

				$this->imported[] = $data;
				$this->actors[] = $actor;

				return new \stdClass();
			}
		};
	}//end taskLayer()

	/**
	 * An in-memory ObjectService keyed by schema slug.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Objects per schema.
	 *
	 * @return object The store.
	 */
	private static function store(array $rows): object {
		return new class($rows) {
			/**
			 * Hold the rows.
			 *
			 * @param array<string, array<int, array<string, mixed>>> $rows Objects per schema.
			 */
			public function __construct(private readonly array $rows) {
			}//end __construct()

			/**
			 * Every object of one schema.
			 *
			 * @param string               $register      The register.
			 * @param string               $schema        The schema slug.
			 * @param array<string, mixed> $filters       Ignored.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>> The objects.
			 *
			 * @SuppressWarnings(PHPMD.UnusedFormalParameter) OpenRegister's signature.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				return ($this->rows[$schema] ?? []);
			}
		};
	}//end store()
}//end class
