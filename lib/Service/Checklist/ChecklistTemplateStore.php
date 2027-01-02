<?php

/**
 * Checklist templates: the catalogue an administrator edits.
 *
 * Create, read, update and delete on `inspectionChecklistTemplate` objects,
 * the one template schema. A template belongs to a case type or to none, and
 * says nothing about the procedure it is used in. A run of a template is an
 * OpenRegister task, written and read by
 * {@see \OCA\Dossiq\Service\Inspection\InspectionRunService}.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Checklist
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inspection-checklists/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Checklist;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ChecklistTemplateStoreInterface;
use OCA\Dossiq\Service\Inspection\InspectionTemplateMapper;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Reads and writes checklist templates in the settings editor's flat view.
 *
 * {@see \OCA\Dossiq\Service\ChecklistService} is the other half: it checks
 * the answers of one run against a template. This class only keeps the
 * templates.
 *
 * @spec openspec/specs/inspection-checklists/spec.md
 */
class ChecklistTemplateStore implements ChecklistTemplateStoreInterface {

	use SearchesObjects;

	/**
	 * Maps the editor's flat view onto the template schema and back.
	 *
	 * @var InspectionTemplateMapper
	 */
	private InspectionTemplateMapper $mapper;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings bridge to OpenRegister
	 * @param LoggerInterface $logger Logger
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->mapper = new InspectionTemplateMapper();
	}//end __construct()

	/**
	 * Every checklist template, in the settings editor's flat view.
	 *
	 * Templates are `inspectionChecklistTemplate` objects since
	 * inspection-checklists-onto-task 4.1; the editor keeps its flat shape
	 * (`name`, `caseTypeRef`, `active`, `items`) through
	 * {@see InspectionTemplateMapper}.
	 *
	 * @param string|null $caseTypeRef Optional case type uuid to filter on.
	 *
	 * @return array<int, array<string, mixed>> The checklists.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	#[Override]
	public function all(?string $caseTypeRef = null): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$register = $this->settingsService->getConfigValue('register');
		$params = $this->listFilters(caseTypeRef: $caseTypeRef);

		try {
			$templates = $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: InspectionTemplateMapper::SCHEMA,
				filters: $params
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Failed to list checklist templates: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return [];
		}

		return array_map(fn (array $template): array => $this->mapper->toFlat(template: $template), $templates);
	}//end all()

	/**
	 * The search filters for the template list, narrowed to a case type when one is given.
	 *
	 * @param string|null $caseTypeRef Optional case type uuid to filter on.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function listFilters(?string $caseTypeRef): array {
		$params = ['_limit' => 100, '_order' => 'name'];
		if ($caseTypeRef !== null && $caseTypeRef !== '') {
			$params['caseType'] = $caseTypeRef;
		}

		return $params;
	}//end listFilters()

	/**
	 * Create a checklist template from the editor's flat payload.
	 *
	 * @param array<string, mixed> $data The flat checklist.
	 *
	 * @return array<string, mixed> The created checklist, flat.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	#[Override]
	public function create(array $data): array {
		$template = $this->mapper->fromFlat(flat: $data);
		$template['version'] = (int)($data['version'] ?? 1);

		return $this->saveTemplate(template: $template, id: null);
	}//end create()

	/**
	 * Update a checklist template, moving its version up by one.
	 *
	 * @param string               $id   The template uuid.
	 * @param array<string, mixed> $data The flat checklist.
	 *
	 * @return array<string, mixed> The updated checklist, flat.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	#[Override]
	public function update(string $id, array $data): array {
		$template = $this->mapper->fromFlat(flat: $data);
		$template['version'] = ((int)($data['version'] ?? 1) + 1);

		return $this->saveTemplate(template: $template, id: $id);
	}//end update()

	/**
	 * Delete a checklist template.
	 *
	 * @param string $id The template uuid.
	 *
	 * @return boolean True when deleted.
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	#[Override]
	public function delete(string $id): bool {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return false;
		}

		$register = $this->settingsService->getConfigValue('register');

		try {
			$objectService->deleteObject(
				new ObjectDeletion(
					uuid: $id,
					target: new ObjectFindTarget(register: $register, schema: InspectionTemplateMapper::SCHEMA)
				)
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Failed to delete checklist template ' . $id . ': ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return false;
		}
	}//end delete()

	/**
	 * Save a template and answer it flat.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param string|null          $id       Its uuid on an update.
	 *
	 * @return array<string, mixed> The saved checklist, flat.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 */
	private function saveTemplate(array $template, ?string $id): array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$saved = $this->saveObjectAsArray(
			objectService: $objectService,
			write: new ObjectWrite(
				register: $this->settingsService->getConfigValue('register'),
				schema: InspectionTemplateMapper::SCHEMA,
				object: $template,
				uuid: $id
			)
		);

		return $this->mapper->toFlat(template: ($saved ?? $template));
	}//end saveTemplate()

}//end class
