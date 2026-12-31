<?php

/**
 * Repair step: carry every older stored inspection run onto a task.
 *
 * Change inspection-checklists-onto-task, task 4.2. Every `inspectionReport`,
 * `inspectionChecklistRun` and `inspectionResult`, and (task 4.2b) every
 * `checklistResult` the offline leaf queued, becomes one inspection
 * task through OpenRegister's trusted import path, carrying
 * `metadata.legacyRef`. A source whose reference already sits on one of its
 * case's inspection tasks is skipped, so a second run creates nothing. The
 * sources are not deleted: step 5 retires their schemas one release later.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\EngineInboxQueryInterface;
use OCA\Dossiq\Kernel\Contracts\InspectionRunServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Inspection\InspectionRunCarryOver;
use OCA\Dossiq\Service\Inspection\InspectionTemplateMapper;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Carries stack A, B and C runs onto inspection tasks.
 *
 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
 */
class CarryInspectionRunsOntoTasks implements IRepairStep {
	use SearchesObjects;

	/**
	 * The identity the import is recorded under.
	 *
	 * @var string
	 */
	public const ACTOR = 'system:dossiq';

	/**
	 * Page size for each read.
	 *
	 * @var integer
	 */
	private const LIMIT = 1000;

	/**
	 * Maps a source run onto task fields.
	 *
	 * @var InspectionRunCarryOver
	 */
	private InspectionRunCarryOver $carry;

	/**
	 * Legacy references already on a task, per case.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private array $carried = [];

	/**
	 * Templates by uuid and by legacyRef.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $templates = [];

	/**
	 * The case and inspector of each planned field inspection, by its uuid; null until read.
	 *
	 * @var array<string, array{case: string, inspector: string}>|null
	 */
	private ?array $plannedCases = null;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService Bridge to OpenRegister and config.
	 * @param EngineInboxQueryInterface $inbox           The task inbox read.
	 * @param LoggerInterface  $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly EngineInboxQueryInterface $inbox,
		private readonly LoggerInterface $logger,
	) {
		$this->carry = new InspectionRunCarryOver();
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
	 */
	#[Override]
	public function getName(): string {
		return 'Carry Dossiq inspection runs onto OpenRegister tasks';
	}//end getName()

	/**
	 * Carry every source not carried yet, and report the counts.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-rapport-creation
	 */
	#[Override]
	public function run(IOutput $output): void {
		$place = $this->carryPlace();
		if ($place === null) {
			$output->warning('OpenRegister, its task layer or the register is not available. Skipping the inspection run carry-over.');
			return;
		}

		$counts = ['carried' => 0, 'already' => 0, 'failed' => 0];
		$work = function () use ($place, &$counts, $output): void {
			$counts = $this->carryAll(place: $place, sink: ['tasks' => $place['tasks'], 'output' => $output]);
		};
		$this->runAsSystemIfAvailable(objectService: $place['objects'], operation: $work);

		$output->info(
			sprintf('Inspection run carry-over: %d carried, %d already carried, %d failed.', $counts['carried'], $counts['already'], $counts['failed'])
		);
	}//end run()

	/**
	 * OpenRegister's object service, its TaskService and the register, or null when one is missing.
	 *
	 * @return array{objects: object, tasks: object, register: string}|null Where the runs are carried.
	 */
	private function carryPlace(): array|null {
		$objects = $this->settingsService->getObjectService();
		$tasks = $this->settingsService->getOpenRegisterClass(class: InspectionRunServiceInterface::TASK_SERVICE);
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $tasks === null || $register === '') {
			return null;
		}

		return ['objects' => $objects, 'tasks' => $tasks, 'register' => $register];
	}//end carryPlace()

	/**
	 * Carry every source run of every source schema, and count the outcomes.
	 *
	 * @param array{objects: object, tasks: object, register: string} $place OpenRegister's object service and the register.
	 * @param array{tasks: object, output: IOutput}                    $sink  OpenRegister's TaskService and the output.
	 *
	 * @return array<string, int> The carried, already and failed counts.
	 */
	private function carryAll(array $place, array $sink): array {
		['objects' => $objects, 'register' => $register] = $place;
		$counts = ['carried' => 0, 'already' => 0, 'failed' => 0];
		$this->loadTemplates(objects: $objects, register: $register);
		foreach (array_keys(InspectionRunCarryOver::SOURCES) as $schema) {
			foreach ($this->read(objects: $objects, place: [$register, $schema]) as $object) {
				if ($schema === InspectionRunCarryOver::OFFLINE_RESULT) {
					$object = $this->withPlannedCase(objects: $objects, register: $register, object: $object);
				}

				$counts[$this->carryOne(sink: $sink, source: ['schema' => $schema, 'object' => $object])]++;
			}
		}

		return $counts;
	}//end carryAll()

	/**
	 * Carry one source run, unless its case already holds it.
	 *
	 * @param array{tasks: object, output: IOutput}               $sink   OpenRegister's TaskService and the output.
	 * @param array{schema: string, object: array<string, mixed>} $source The source schema slug and the source run.
	 *
	 * @return string The count it adds to: `already`, `failed` or `carried`.
	 */
	private function carryOne(array $sink, array $source): string {
		['tasks' => $tasks, 'output' => $output] = $sink;
		['schema' => $schema, 'object' => $object] = $source;
		$ref = $this->carry->legacyRef(schema: $schema, object: $object);
		$caseId = (string)($object['case'] ?? '');
		if ($caseId === '' && $schema === InspectionRunCarryOver::OFFLINE_RESULT) {
			$output->warning(sprintf('Inspection run %s names no planned inspection with a case; not carried over.', $ref));
			return 'failed';
		}
		if ($this->isCarried(caseId: $caseId, source: $source) === true) {
			return 'already';
		}

		$template = ($this->templates[$this->carry->templateRef(schema: $schema, object: $object)] ?? null);
		try {
			$tasks->import(data: $this->withLocation(data: $this->carry->taskData(schema: $schema, object: $object, template: $template)), actor: self::ACTOR);
		} catch (Throwable $e) {
			$this->logger->warning('Inspection run carry-over refused', ['source' => $ref, 'exception' => $e->getMessage()]);
			$output->warning(sprintf('Inspection run %s was not carried over: %s', $ref, $e->getMessage()));
			return 'failed';
		}

		$this->carried[$caseId][$ref] = true;
		return 'carried';
	}//end carryOne()

	/**
	 * Whether the case already holds the run, under its reference or the one it had before.
	 *
	 * @param string                                              $caseId The case uuid.
	 * @param array{schema: string, object: array<string, mixed>} $source The source schema slug and the source run.
	 *
	 * @return bool True when it was carried already.
	 */
	private function isCarried(string $caseId, array $source): bool {
		$carried = $this->carriedFor(caseId: $caseId);
		$ref     = $this->carry->legacyRef(schema: $source['schema'], object: $source['object']);
		$earlier = $this->carry->earlierLegacyRef(schema: $source['schema'], object: $source['object']);

		return isset($carried[$ref]) === true || ($earlier !== '' && isset($carried[$earlier]) === true);
	}//end isCarried()

	/**
	 * The legacy references already on a case's inspection tasks.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, bool> Reference => true.
	 */
	private function carriedFor(string $caseId): array {
		if (isset($this->carried[$caseId]) === true) {
			return $this->carried[$caseId];
		}

		$refs = [];
		$rows = $this->inbox->rows(
			criteria: [
				'uid' => self::ACTOR,
				'isAdmin' => true,
				'scope' => $this->inbox->scope(name: 'SCOPE_ALL'),
				'objectUuid' => $caseId,
				'kind' => InspectionRunServiceInterface::KIND,
			],
			limit: self::LIMIT,
			failure: ['Dossiq: could not read the inspection tasks of a case', ['case' => $caseId]]
		);
		foreach ($rows as $row) {
			$ref = (string)($row['metadata']['legacyRef'] ?? '');
			if ($ref !== '') {
				$refs[$ref] = true;
			}
		}

		$this->carried[$caseId] = $refs;

		return $refs;
	}//end carriedFor()

	/**
	 * Add the case's register and schema, so the task is located.
	 *
	 * @param array<string, mixed> $data The task fields.
	 *
	 * @return array<string, mixed> The task fields, located.
	 */
	private function withLocation(array $data): array {
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($register !== '' && $schema !== '') {
			$data['registerId'] = (int)$register;
			$data['schemaId'] = (int)$schema;
		}

		return $data;
	}//end withLocation()

	/**
	 * An offline result with the case and inspector of the planned inspection it belongs to.
	 *
	 * @param object               $objects  The ObjectService.
	 * @param string               $register The register id.
	 * @param array<string, mixed> $object   The `checklistResult` row.
	 *
	 * @return array<string, mixed> The row, with `case` and `inspector` when its planned inspection names them.
	 */
	private function withPlannedCase(object $objects, string $register, array $object): array {
		if ($this->plannedCases === null) {
			$this->plannedCases = [];
			foreach ($this->read(objects: $objects, place: [$register, 'fieldInspection']) as $planned) {
				$id = (string)($planned['@self']['id'] ?? $planned['id'] ?? '');
				if ($id !== '') {
					$this->plannedCases[$id] = [
						'case' => trim((string)($planned['caseRef'] ?? '')),
						'inspector' => trim((string)($planned['inspectorRef'] ?? '')),
					];
				}
			}
		}

		$planned = ($this->plannedCases[(string)($object['inspectionRef'] ?? '')] ?? ['case' => '', 'inspector' => '']);
		foreach (['case' => 'case', 'inspector' => 'inspector'] as $from => $to) {
			if ($planned[$from] !== '' && trim((string)($object[$to] ?? '')) === '') {
				$object[$to] = $planned[$from];
			}
		}

		return $object;
	}//end withPlannedCase()

	/**
	 * Index every template by uuid and by the source it was folded from.
	 *
	 * @param object $objects  The ObjectService.
	 * @param string $register The register id.
	 *
	 * @return void
	 */
	private function loadTemplates(object $objects, string $register): void {
		foreach ($this->read(objects: $objects, place: [$register, InspectionTemplateMapper::SCHEMA]) as $template) {
			$id = (string)($template['@self']['id'] ?? $template['id'] ?? '');
			if ($id !== '') {
				$this->templates[$id] = $template;
			}

			$ref = (string)($template['legacyRef'] ?? '');
			if ($ref !== '') {
				$this->templates[$ref] = $template;
			}
		}
	}//end loadTemplates()

	/**
	 * Every object of one schema, or none when the schema is not there.
	 *
	 * @param object                     $objects The ObjectService.
	 * @param array{0: string, 1: string} $place   The register id and the schema slug.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 */
	private function read(object $objects, array $place): array {
		[$register, $schema] = $place;
		try {
			return $this->searchObjectsAsArraysUnscoped(objectService: $objects, register: $register, schema: $schema, filters: ['_limit' => self::LIMIT]);
		} catch (Throwable $e) {
			$this->logger->info('Inspection run carry-over: nothing read from ' . $schema, ['exception' => $e->getMessage()]);
			return [];
		}
	}//end read()
}//end class
