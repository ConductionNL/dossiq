<?php

/**
 * Dossiq milestone repository.
 *
 * The single OpenRegister read path for milestone definitions (per caseType)
 * and milestone records (per case). Split out of MilestoneService so both that
 * service and StalledCaseDetector can read the same data without either
 * depending on the other — a repository in the middle is what keeps those two
 * collaborators free of a construction cycle.
 *
 * An unconfigured definition/record schema is not an error on the read path:
 * it yields an empty list, exactly as the pre-split service did. A missing
 * OpenRegister *is* an error on the definition path, because a caller that
 * silently sees "no milestones" would report every case as having no progress.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Milestone
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Milestone;

use OCA\Dossiq\Kernel\Contracts\MilestoneRepositoryInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use RuntimeException;
use Override;

/**
 * OpenRegister reads for milestone definitions and records.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */
class MilestoneRepository implements MilestoneRepositoryInterface {

	use SearchesObjects;
	use RequiresObjectService;

	/**
	 * Reads a configured schema, or answers an empty list when it cannot.
	 *
	 * @var ConfiguredSchemaRows
	 */
	private readonly ConfiguredSchemaRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service (config + ObjectService).
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
		$this->rows = new ConfiguredSchemaRows(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Get the milestone definitions declared for a case type.
	 *
	 * @param string $caseTypeId The case type UUID.
	 *
	 * @return array<int, array<string, mixed>> Milestone definitions.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	#[Override]
	public function findDefinitions(string $caseTypeId): array {
		$objectService = $this->requireObjectService();

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('milestone_definition_schema');

		if (empty($register) === true || empty($schema) === true) {
			return [];
		}

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['caseType' => $caseTypeId, '_limit' => 100],
		);
	}//end findDefinitions()

	/**
	 * Get the milestone records recorded against a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>> Milestone records.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	/**
	 * The case type a case belongs to.
	 *
	 * Exists so a caller can ask for a case's progress WITHOUT already knowing
	 * its type. Making the client supply it created a race: the manifest tile
	 * built its URL from the loaded record, and on the first render the record
	 * is not there yet, so the type resolved to an empty path segment and the
	 * request 404'd before the corrected one followed.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return string|null The case type UUID, or null when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function findCaseTypeId(string $caseId): ?string {
		$source = $this->caseSource();
		if ($source === null) {
			return null;
		}

		[$objectService, $register, $schema] = $source;

		try {
			$objectService->setRegister($register);
			$objectService->setSchema($schema);
			$objectService->setObject($caseId);
			$case = $objectService->getObject();
		} catch (\Throwable $e) {
			return null;
		}

		return $this->caseTypeOf(case: $case);
	}//end findCaseTypeId()

	/**
	 * The group a case's type names as allowed to reverse milestones.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return string|null The group, an empty string when the type names none, or null when the type cannot be found; a failing read propagates.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	#[Override]
	public function findReversalGroup(string $caseId): ?string {
		$caseType = $this->caseTypeObjectOf(caseId: $caseId);
		if ($caseType === null) {
			return null;
		}

		$group = ($caseType->getObject()['milestoneReversalGroup'] ?? '');
		if (is_string($group) === false) {
			return '';
		}

		return trim($group);
	}//end findReversalGroup()

	/**
	 * The case type object of a case, or null when the case, its type or the configuration is missing.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return object|null
	 */
	private function caseTypeObjectOf(string $caseId): ?object {
		$caseTypeId = $this->findCaseTypeId(caseId: $caseId);
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_type_schema');
		if ($caseTypeId === null || $objectService === null || empty($register) === true || empty($schema) === true) {
			return null;
		}

		$objectService->setRegister($register);
		$objectService->setSchema($schema);
		$objectService->setObject($caseTypeId);

		return $objectService->getObject();
	}//end caseTypeObjectOf()

	/**
	 * The object service with the configured register and case schema.
	 *
	 * @return array{0: object, 1: mixed, 2: mixed}|null The service, register and schema, or null when one is missing.
	 */
	private function caseSource(): array|null {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');

		if (empty($register) === true || empty($schema) === true) {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end caseSource()

	/**
	 * The case type uuid a read case carries.
	 *
	 * @param mixed $case The case entity, or null when it was not found.
	 *
	 * @return string|null The case type UUID, or null when the case or its type is missing.
	 */
	private function caseTypeOf(mixed $case): string|null {
		if ($case === null) {
			return null;
		}

		$data = $case->getObject();
		$caseTypeId = ($data['caseType'] ?? null);

		if (is_string($caseTypeId) === false || $caseTypeId === '') {
			return null;
		}

		return $caseTypeId;
	}//end caseTypeOf()

	/**
	 * Get the milestone records recorded against a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>> Milestone records.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function findRecords(string $caseId): array {
		return $this->rows->search(
			schemaKey: 'milestone_record_schema',
			filters: ['case' => $caseId, '_limit' => 100]
		);
	}//end findRecords()
}//end class
