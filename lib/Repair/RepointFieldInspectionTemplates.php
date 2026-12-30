<?php

/**
 * Repair step: point every planned field inspection at its folded template.
 *
 * Change inspection-checklists-onto-task, task 4.2b. The offline
 * field-inspection leaf now reads `inspectionChecklistTemplate` instead of
 * `inspectionChecklist`, and finds a planned item's template by the id in its
 * `checklistTemplateRef`. A `fieldInspection` planned before the fold still
 * names an `inspectionChecklistForm` or `inspectionChecklist` uuid, which the leaf
 * would no longer find. This step rewrites that reference to the uuid of the
 * template the fold made from it (matched on the template's `legacyRef`).
 *
 * A reference that already names a template, or that names a source the fold
 * left alone, is not touched: the first needs nothing, the second has no
 * template to point at and is reported. A second run therefore changes
 * nothing. Runs after FoldInspectionChecklistTemplates.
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
 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Inspection\InspectionTemplateMapper;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Rewrites `fieldInspection.checklistTemplateRef` from an older checklist to its template.
 *
 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
 */
class RepointFieldInspectionTemplates implements IRepairStep {
	use SearchesObjects;

	/**
	 * The planned-item schema the offline leaf reads.
	 *
	 * @var string
	 */
	public const PLANNED_SCHEMA = 'fieldInspection';

	/**
	 * The property on a planned item that names its template.
	 *
	 * @var string
	 */
	public const REF_FIELD = 'checklistTemplateRef';

	/**
	 * The `legacyRef` prefixes the fold writes, one per older schema.
	 *
	 * @var array<int, string>
	 */
	private const LEGACY_PREFIXES = ['inspectieChecklist/', 'inspectionChecklist/'];

	/**
	 * Page size for each read.
	 *
	 * @var integer
	 */
	private const LIMIT = 1000;

	/**
	 * OpenRegister's object service, for the current run.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The register, for the current run.
	 *
	 * @var string
	 */
	private string $register;

	/**
	 * Where the current run reports.
	 *
	 * @var IOutput
	 */
	private IOutput $output;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Bridge to OpenRegister and config.
	 * @param LoggerInterface          $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	#[Override]
	public function getName(): string {
		return 'Point Dossiq planned field inspections at their checklist template';
	}//end getName()

	/**
	 * Repoint every planned inspection that names an older checklist, and report the counts.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objects = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $register === '') {
			$output->warning('OpenRegister or the register is not available. Skipping the field inspection repoint.');
			return;
		}

		$this->objects = $objects;
		$this->register = $register;
		$this->output = $output;

		$this->report(counts: $this->runAsSystemIfAvailable(objectService: $objects, operation: fn (): array => $this->repointAll()));
	}//end run()

	/**
	 * Report the counts of a run.
	 *
	 * @param array{repointed: int, already: int, left: int} $counts The counts.
	 *
	 * @return void
	 */
	private function report(array $counts): void {
		$this->output->info(
			sprintf(
				'Field inspection repoint: %d repointed, %d already on a template, %d left for a person to look at.',
				$counts['repointed'],
				$counts['already'],
				$counts['left']
			)
		);
	}//end report()

	/**
	 * Repoint every planned inspection that needs it.
	 *
	 * @return array{repointed: int, already: int, left: int} The counts.
	 */
	private function repointAll(): array {
		$counts = ['repointed' => 0, 'already' => 0, 'left' => 0];
		$index = $this->templateIndex();

		foreach ($this->read(schema: self::PLANNED_SCHEMA) as $planned) {
			$outcome = $this->repointOne(planned: $planned, index: $index);
			if ($outcome !== null) {
				$counts[$outcome]++;
			}
		}

		return $counts;
	}//end repointAll()

	/**
	 * The known templates, and the template folded from each older checklist.
	 *
	 * @return array{templates: array<string, true>, byLegacy: array<string, string>} The index.
	 */
	private function templateIndex(): array {
		$index = ['templates' => [], 'byLegacy' => []];
		foreach ($this->read(schema: InspectionTemplateMapper::SCHEMA) as $template) {
			$id = self::idOf(object: $template);
			if ($id === '') {
				continue;
			}

			$index['templates'][$id] = true;
			$legacy = trim((string)($template['legacyRef'] ?? ''));
			if ($legacy !== '') {
				$index['byLegacy'][$legacy] = $id;
			}
		}

		return $index;
	}//end templateIndex()

	/**
	 * Repoint one planned inspection, and say which count it adds to.
	 *
	 * @param array<string, mixed>                                                      $planned The planned inspection.
	 * @param array{templates: array<string, true>, byLegacy: array<string, string>} $index   The template index.
	 *
	 * @return string|null 'repointed', 'already' or 'left'; null when it names no checklist.
	 */
	private function repointOne(array $planned, array $index): string|null {
		$ref = trim((string)($planned[self::REF_FIELD] ?? ''));
		$id = self::idOf(object: $planned);
		if ($ref === '' || $id === '') {
			return null;
		}

		if (isset($index['templates'][$ref]) === true) {
			return 'already';
		}

		$target = self::folded(byLegacy: $index['byLegacy'], ref: $ref);
		if ($target === null) {
			return $this->unfolded(id: $id, ref: $ref);
		}

		return $this->patched(id: $id, target: $target);
	}//end repointOne()

	/**
	 * Report a planned inspection whose older checklist has no folded template.
	 *
	 * @param string $id  The planned inspection.
	 * @param string $ref The older checklist uuid it names.
	 *
	 * @return string Always 'left'.
	 */
	private function unfolded(string $id, string $ref): string {
		$this->output->warning(sprintf('Field inspection %s names checklist %s, which has no folded template; not repointed.', $id, $ref));
		return 'left';
	}//end unfolded()

	/**
	 * The template folded from an older checklist uuid, or null.
	 *
	 * @param array<string, string> $byLegacy Legacy reference => template uuid.
	 * @param string                $ref      The older checklist uuid.
	 *
	 * @return string|null The template uuid.
	 */
	private static function folded(array $byLegacy, string $ref): ?string {
		foreach (self::LEGACY_PREFIXES as $prefix) {
			if (isset($byLegacy[$prefix . $ref]) === true) {
				return $byLegacy[$prefix . $ref];
			}
		}

		return null;
	}//end folded()

	/**
	 * Write the new reference onto one planned inspection, or log and report why it was refused.
	 *
	 * @param string $id     The planned inspection.
	 * @param string $target The template uuid.
	 *
	 * @return string 'repointed' when it was written, 'left' when it was refused.
	 */
	private function patched(string $id, string $target): string {
		try {
			$this->patchObjectAsArray(
				objectService: $this->objects,
				register: $this->register,
				schema: self::PLANNED_SCHEMA,
				id: $id,
				changes: [self::REF_FIELD => $target]
			);
		} catch (Throwable $e) {
			$this->refused(id: $id, error: $e);
			return 'left';
		}

		return 'repointed';
	}//end patched()

	/**
	 * Log and report a planned inspection whose repoint was refused.
	 *
	 * @param string    $id    The planned inspection.
	 * @param Throwable $error Why it was refused.
	 *
	 * @return void
	 */
	private function refused(string $id, Throwable $error): void {
		$this->logger->warning('Field inspection repoint refused', ['fieldInspection' => $id, 'exception' => $error->getMessage()]);
		$this->output->warning(sprintf('Field inspection %s could not be repointed: %s', $id, $error->getMessage()));
	}//end refused()

	/**
	 * The id of an object, wherever OpenRegister carries it.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string The id, or ''.
	 */
	private static function idOf(array $object): string {
		return (string)($object['@self']['id'] ?? $object['id'] ?? $object['uuid'] ?? '');
	}//end idOf()

	/**
	 * Every object of one schema, or none when the schema is not there.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 */
	private function read(string $schema): array {
		try {
			return $this->searchObjectsAsArraysUnscoped(
				objectService: $this->objects,
				register: $this->register,
				schema: $schema,
				filters: ['_limit' => self::LIMIT]
			);
		} catch (Throwable $e) {
			$this->logger->info('Field inspection repoint: nothing read from ' . $schema, ['exception' => $e->getMessage()]);
			return [];
		}
	}//end read()
}//end class
