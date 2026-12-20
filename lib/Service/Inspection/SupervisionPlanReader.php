<?php

/**
 * Reads a supervision plan, its categories and their inspections, in the reader's scope.
 *
 * Every search runs with the signed-in user's own access, so an inspection a
 * reader may not see is not counted for them either. A failing read is
 * logged here and answered as a status, so the controller only maps it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One plan with its categories and, when asked, their inspections.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */
class SupervisionPlanReader {
	use SearchesObjects;

	public const FOUND = 200;

	public const NOT_FOUND = 404;

	public const BROKEN = 500;

	public const UNCONFIGURED = 503;

	/**
	 * The app config key of the case-location schema (SchemaSlugMap).
	 */
	private const LOCATION_SCHEMA_KEY = 'location_schema';

	/**
	 * The app config keys of the three schemas (SchemaSlugMap).
	 */
	private const SCHEMA_KEYS = [
		'plan'       => 'supervision_plan_schema',
		'category'   => 'supervision_plan_category_schema',
		'inspection' => 'field_inspection_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settings The object service, the register and the schemas.
	 * @param SupervisionPlanProgress  $progress Record ids.
	 * @param LoggerInterface          $logger   The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		private readonly SupervisionPlanProgress $progress,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The plan, its categories and, when asked, the inspections naming them.
	 *
	 * @param string $id              The supervisionPlan uuid.
	 * @param bool   $withInspections Whether to read the inspections too.
	 *
	 * @return array<string, mixed> `status` FOUND with `plan`, `categories` and, when asked,
	 *                              `inspections`; or only NOT_FOUND, UNCONFIGURED or BROKEN.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function read(string $id, bool $withInspections): array {
		$store = $this->planStore();
		if ($store === null) {
			return ['status' => self::UNCONFIGURED];
		}

		try {
			return $this->readPlan(store: $store, id: $id, withInspections: $withInspections);
		} catch (Throwable $e) {
			$this->logger->error('dossiq: the supervision plan could not be read', ['exception' => $e, 'plan' => $id]);
			return ['status' => self::BROKEN];
		}
	}//end read()

	/**
	 * Where the plan records live, or null when the app is not configured.
	 *
	 * @return array{objectService: object, register: string, schemas: array<string, string>}|null The store.
	 */
	private function planStore(): ?array {
		$object = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		$schemas = array_map(fn (string $key): string => $this->settings->getConfigValue($key), self::SCHEMA_KEYS);
		if ($object === null || $register === '' || in_array('', $schemas, true) === true) {
			return null;
		}

		return ['objectService' => $object, 'register' => $register, 'schemas' => $schemas];
	}//end planStore()

	/**
	 * Read the plan, its categories and, when asked, its inspections.
	 *
	 * @param array{objectService: object, register: string, schemas: array<string, string>} $store           Where the records live.
	 * @param string                                                                       $id              The plan id.
	 * @param bool                                                                         $withInspections Whether to read the inspections.
	 *
	 * @return array<string, mixed> FOUND with the records, or NOT_FOUND.
	 *
	 * @throws Throwable When a read fails.
	 */
	private function readPlan(array $store, string $id, bool $withInspections): array {
		$plan = $this->planOf(store: $store, id: $id);
		if ($plan === null) {
			return ['status' => self::NOT_FOUND];
		}

		$categories = $this->categoriesOf(store: $store, id: $id);
		$read = ['status' => self::FOUND, 'plan' => $plan, 'categories' => $categories];
		if ($withInspections === true) {
			$read['inspections'] = $this->inspectionsIn(store: $store, categories: $categories);
		}

		return $read;
	}//end readPlan()

	/**
	 * The plan record, or null.
	 *
	 * @param array{objectService: object, register: string, schemas: array<string, string>} $store Where the records live.
	 * @param string                                                                       $id    The plan id.
	 *
	 * @return array<string, mixed>|null The plan.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function planOf(array $store, string $id): ?array {
		return $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schemas']['plan'],
			id: $id
		);
	}//end planOf()

	/**
	 * The field inspections of the categories of a plan.
	 *
	 * @param array{objectService: object, register: string, schemas: array<string, string>} $store      Where the records live.
	 * @param list<array<string, mixed>>                                                   $categories The categories.
	 *
	 * @return list<array<string, mixed>> The inspections.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function inspectionsIn(array $store, array $categories): array {
		return $this->inspectionsOf(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schemas']['inspection'],
			categories: $categories
		);
	}//end inspectionsIn()

	/**
	 * The categories of a plan.
	 *
	 * @param array{objectService: object, register: string, schemas: array<string, string>} $store Where the records live.
	 * @param string                                                                       $id    The plan id.
	 *
	 * @return list<array<string, mixed>> The categories.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function categoriesOf(array $store, string $id): array {
		return $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schemas']['category'],
			filters: ['plan' => $id]
		);
	}//end categoriesOf()

	/**
	 * The id of the plan for a year, so a page can open a plan by its year.
	 *
	 * @param int $year The plan year.
	 *
	 * @return array{status: int, id?: string} FOUND with the id, NOT_FOUND, BROKEN or UNCONFIGURED.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function idForYear(int $year): array {
		$objectService = $this->settings->getObjectService();
		$register      = $this->settings->getConfigValue('register');
		$schema        = $this->settings->getConfigValue(self::SCHEMA_KEYS['plan']);
		if ($objectService === null || $register === '' || $schema === '') {
			return ['status' => self::UNCONFIGURED];
		}

		try {
			$plans = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: ['year' => $year]);
		} catch (Throwable $e) {
			$this->logger->error('dossiq: the supervision plan of a year could not be read', ['exception' => $e, 'year' => $year]);
			return ['status' => self::BROKEN];
		}

		return $this->foundIn(plans: $plans, year: $year);
	}//end idForYear()

	/**
	 * The first plan of that year that has an id, among the plans the search answered.
	 *
	 * @param array<int, array<string, mixed>> $plans The plans found.
	 * @param int                              $year  The plan year.
	 *
	 * @return array{status: int, id?: string} FOUND with the id, or NOT_FOUND.
	 */
	private function foundIn(array $plans, int $year): array {
		foreach ($plans as $plan) {
			$id = $this->progress->idOf(record: $plan);
			if ($id !== '' && (int)($plan['year'] ?? 0) === $year) {
				return ['status' => self::FOUND, 'id' => $id];
			}
		}

		return ['status' => self::NOT_FOUND];
	}//end foundIn()

	/**
	 * The case-location records of each case, read in the reader's own scope.
	 *
	 * @param list<string> $caseIds The case uuids.
	 *
	 * @return array<string, list<array<string, mixed>>> The records per case id; a case
	 *                                                  without any, or a failed read, has none.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function locationsOfCases(array $caseIds): array {
		$store = $this->locationStore();
		if ($store === null) {
			return [];
		}

		$locations = [];
		foreach (array_unique(array_filter($caseIds, static fn (string $id): bool => $id !== '')) as $caseId) {
			try {
				$locations[$caseId] = $this->locationsOfCase(store: $store, caseId: $caseId);
			} catch (Throwable $e) {
				$this->logger->warning('dossiq: the location of a case could not be read', ['exception' => $e, 'case' => $caseId]);
			}
		}

		return $locations;
	}//end locationsOfCases()

	/**
	 * Where the location records live, or null when the app is not configured.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null The store.
	 */
	private function locationStore(): ?array {
		$objectService = $this->settings->getObjectService();
		$register      = $this->settings->getConfigValue('register');
		$schema        = $this->settings->getConfigValue(self::LOCATION_SCHEMA_KEY);
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end locationStore()

	/**
	 * The location records of one case.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store  Where the records live.
	 * @param string                                                         $caseId The case uuid.
	 *
	 * @return list<array<string, mixed>> The records.
	 *
	 * @throws Throwable When the read fails.
	 */
	private function locationsOfCase(array $store, string $caseId): array {
		return $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			filters: ['case' => $caseId]
		);
	}//end locationsOfCase()

	/**
	 * The field inspections that name one of the categories.
	 *
	 * @param object                     $objectService The object service.
	 * @param string                     $register      The register.
	 * @param string                     $schema        The field inspection schema.
	 * @param list<array<string, mixed>> $categories    The categories.
	 *
	 * @return list<array<string, mixed>> The inspections.
	 */
	private function inspectionsOf(object $objectService, string $register, string $schema, array $categories): array {
		$inspections = [];
		foreach ($categories as $category) {
			$categoryId = $this->progress->idOf(record: $category);
			if ($categoryId !== '') {
				$found       = $this->searchObjectsAsArrays(
					objectService: $objectService,
					register: $register,
					schema: $schema,
					filters: ['planCategory' => $categoryId]
				);
				$inspections = array_merge($inspections, $found);
			}
		}

		return $inspections;
	}//end inspectionsOf()
}//end class
