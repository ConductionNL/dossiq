<?php

/**
 * Dossiq Workflow Definition Repository.
 *
 * Every OpenRegister read and write the workflow-definition lifecycle
 * performs. Split out of WorkflowDefinitionService so that service keeps only
 * the lifecycle decisions — publish, deprecate, clone, pin — while the
 * mechanics of reaching the object store live here: resolving the
 * ObjectService bridge, reading register/schema ids out of configuration,
 * coercing ObjectEntity results to plain arrays, and swallowing a store
 * failure into the "null / empty / conservative-true" answers the lifecycle
 * expects.
 *
 * The repository spans the four schemas one definition lifecycle touches —
 * `workflowTemplate`, `case`, `caseType` and `statusType` — because they
 * share exactly one concern: they are the persistence surface of a single
 * workflow definition and the referential integrity around it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Workflow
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
 * @spec openspec/specs/workflow-definition-model/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Workflow;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * OpenRegister persistence for workflowTemplate objects and their references.
 *
 * @spec openspec/specs/workflow-definition-model/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class WorkflowDefinitionRepository {

	use SearchesObjects;

	/**
	 * Configuration key holding the workflowTemplate schema id.
	 *
	 * @var string
	 */
	public const SCHEMA_DEFINITION = 'workflow_template_schema';

	/**
	 * Configuration key holding the case schema id.
	 *
	 * @var string
	 */
	public const SCHEMA_CASE = 'case_schema';

	/**
	 * Configuration key holding the caseType schema id.
	 *
	 * @var string
	 */
	public const SCHEMA_CASE_TYPE = 'case_type_schema';

	/**
	 * Configuration key holding the statusType schema id.
	 *
	 * @var string
	 */
	public const SCHEMA_STATUS_TYPE = 'status_type_schema';

	/**
	 * The workflowTemplate properties stored as a JSON string.
	 *
	 * A read answers with them decoded, so an update has to encode them again.
	 *
	 * @var array<int, string>
	 */
	private const JSON_STRING_PROPERTIES = ['steps', 'transitions', 'nodePositions'];

	/**
	 * The message logged when a single-object read of a schema throws.
	 *
	 * @var array<string, string>
	 */
	private const READ_FAILURES = [
		self::SCHEMA_DEFINITION => 'Dossiq: failed to load workflow definition',
		self::SCHEMA_CASE_TYPE => 'Dossiq: failed to load case type for its default route',
		self::SCHEMA_CASE => 'Dossiq: failed to load case for definition lookup',
	];

	/**
	 * Sorts, reads ids from and encodes the rows this repository reads and writes.
	 *
	 * @var DefinitionRows
	 */
	private readonly DefinitionRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings/config + ObjectService bridge.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->rows = new DefinitionRows();
	}//end __construct()

	/**
	 * Resolve the ObjectService bridge plus the register and schema ids for
	 * one schema configuration key.
	 *
	 * A null return means OpenRegister is absent or the register/schema pair
	 * is not configured — the two cases every caller collapses into its own
	 * "cannot reach the store" answer.
	 *
	 * @param string $schemaKey One of the SCHEMA_* configuration keys.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null
	 *                                                                             The resolved context, or null when the store is unreachable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function context(string $schemaKey): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue($schemaKey);
		if ($register === '' || $schema === '') {
			return null;
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end context()

	/**
	 * Whether the store is reachable and the given schema is configured.
	 *
	 * @param string $schemaKey One of the SCHEMA_* configuration keys.
	 *
	 * @return bool True when reads/writes against that schema can be attempted.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function isConfiguredFor(string $schemaKey): bool {
		return ($this->context(schemaKey: $schemaKey) !== null);
	}//end isConfiguredFor()

	/**
	 * Load a single definition by UUID.
	 *
	 * @param string $id The definition UUID.
	 *
	 * @return array<string, mixed>|null The definition, or null when unavailable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function findById(string $id): ?array {
		return $this->findOne(schemaKey: self::SCHEMA_DEFINITION, uuid: $id);
	}//end findById()

	/**
	 * Read one object of one schema by uuid, or null on any condition that makes
	 * it unreadable.
	 *
	 * The three public readers below are the same eight lines with a different
	 * schema and a different log line, and they were three copies of them until
	 * a fourth was nearly added. One copy, three callers.
	 *
	 * @param string $schemaKey The schema configuration key, one of READ_FAILURES' keys.
	 * @param string $uuid The object UUID.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function findOne(string $schemaKey, string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		$context = $this->context(schemaKey: $schemaKey);
		if ($context === null) {
			return null;
		}

		try {
			return $this->normalize(row: $this->findStored(context: $context, uuid: $uuid));
		} catch (\Throwable $e) {
			$this->logger->error(self::READ_FAILURES[$schemaKey], ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end findOne()

	/**
	 * Load a case type row, used to resolve its default route.
	 *
	 * `caseType.workflowDefinition` is the one place a case type's default
	 * route is recorded. Reading it needs the caseType schema, which this
	 * repository already configures for the pin write.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 *
	 * @return array<string, mixed>|null The case type, or null when unavailable.
	 *
	 * @spec openspec/specs/workflow-variants/spec.md
	 */
	public function findCaseType(string $caseTypeId): ?array {
		return $this->findOne(schemaKey: self::SCHEMA_CASE_TYPE, uuid: $caseTypeId);
	}//end findCaseType()

	/**
	 * Fetch all versions of the definition for a caseType, sorted by version
	 * descending.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 *
	 * @return array<int, array<string, mixed>> The versions, newest first.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function listVersionsForCaseType(string $caseTypeId): array {
		$context = $this->context(schemaKey: self::SCHEMA_DEFINITION);
		if ($context === null) {
			return [];
		}

		try {
			$results = $this->searchDefinitions(context: $context, caseTypeId: $caseTypeId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to list workflow definitions for caseType', ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->rows->newestFirst(results: $results);
	}//end listVersionsForCaseType()

	/**
	 * Search the definitions of a caseType.
	 *
	 * @param array<string, mixed> $context    The object service, register and schema.
	 * @param string               $caseTypeId The caseType UUID.
	 *
	 * @return array<int, array<string, mixed>> The raw rows.
	 *
	 * @throws \Throwable When the search fails.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function searchDefinitions(array $context, string $caseTypeId): array {
		return $this->searchObjectsAsArrays(
			objectService: $context['objectService'],
			register: $context['register'],
			schema: $context['schema'],
			filters: ['caseType' => $caseTypeId, '_limit' => 500],
		);
	}//end searchDefinitions()

	/**
	 * Resolve the next monotonically increasing version number for a given
	 * caseType. Falls back to 1 when no prior versions exist.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 *
	 * @return int Next version number.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function nextVersionFor(string $caseTypeId): int {
		$max = 0;
		foreach ($this->listVersionsForCaseType(caseTypeId: $caseTypeId) as $row) {
			$candidate = (int)($row['version'] ?? 0);
			if ($candidate > $max) {
				$max = $candidate;
			}
		}

		return ($max + 1);
	}//end nextVersionFor()

	/**
	 * Create or update a workflowTemplate row.
	 *
	 * Passing a uuid updates that row; omitting it creates a new one.
	 *
	 * 🔴 AN UPDATE CARRIES THE WHOLE ROW, NOT THE FIELDS THAT CHANGED.
	 * OpenRegister validates the payload it is handed as the complete object
	 * and stores exactly that, so a three-key payload is a three-key object.
	 * `workflowTemplate` requires `title` and `caseType`, so every partial
	 * update was refused with "The required properties (title, caseType) are
	 * missing" and this method turned that throw into a null.
	 *
	 * That null is what `publish()` reported. Measured on a clean rig on
	 * 2026-09-04: three VTH templates created as drafts, all three refused at
	 * publish, all three left at `lifecycleStatus=draft, isActive=false` with
	 * "publish returned null" logged at ERROR on every install. Merging here
	 * rather than in `publish()` covers `deprecate()` and every later caller
	 * for the same reason, and a failed read refuses the write instead of
	 * replacing the row with the fragment.
	 *
	 * @param array<string, mixed> $payload The properties to write.
	 * @param string|null $uuid The row to update, or null to create.
	 *
	 * @return array<string, mixed>|null The written row, or null on failure.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function save(array $payload, ?string $uuid = null): ?array {
		$context = $this->context(schemaKey: self::SCHEMA_DEFINITION);
		if ($context === null) {
			return null;
		}

		try {
			$written = $this->writeDefinition(context: $context, payload: $payload, uuid: $uuid);
		} catch (\Throwable $e) {
			$failure = ['app' => AppIdentity::APP_ID, 'uuid' => $uuid, 'exception' => $e->getMessage()];
			$this->logger->error('Dossiq: failed to save workflow definition', $failure);
			return null;
		}//end try

		return $this->normalize(row: $written);
	}//end save()

	/**
	 * Create the definition, or update it when a uuid is given.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param array<string, mixed> $payload The definition's properties.
	 * @param string|null          $uuid    The row to update, or null to create.
	 *
	 * @return mixed What the object service wrote, or null when the stored row is unreadable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function writeDefinition(array $context, array $payload, ?string $uuid): mixed {
		if ($uuid === null) {
			return $this->createDefinition(context: $context, payload: $payload);
		}

		return $this->updateDefinition(context: $context, update: ['uuid' => $uuid, 'payload' => $payload]);
	}//end writeDefinition()

	/**
	 * Save a merged row under its uuid.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param array<string, mixed> $merged The full object to store.
	 * @param string               $uuid   The row's uuid.
	 *
	 * @return mixed What the object service wrote.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function saveMerged(array $context, array $merged, string $uuid): mixed {
		$target = new ObjectFindTarget(register: $context['register'], schema: $context['schema']);

		return $context['objectService']->saveObject(object: $merged, options: new ObjectSaveOptions(target: $target, uuid: $uuid));
	}//end saveMerged()

	/**
	 * The rows of the context's schema that belong to one case type.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context    The store context.
	 * @param string                                                          $caseTypeId The caseType UUID.
	 * @param int                                                             $limit      The most rows to read.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function searchByCaseType(array $context, string $caseTypeId, int $limit): array {
		return $this->searchObjectsAsArrays(
			objectService: $context['objectService'],
			register: $context['register'],
			schema: $context['schema'],
			filters: ['caseType' => $caseTypeId, '_limit' => $limit],
		);
	}//end searchByCaseType()

	/**
	 * Read one row from the context's schema.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param string                                                          $uuid    The row's uuid.
	 *
	 * @return mixed What the object service found.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function findStored(array $context, string $uuid): mixed {
		$options = new ObjectFindOptions(register: $context['register'], schema: $context['schema']);

		return $context['objectService']->find($uuid, $options);
	}//end findStored()

	/**
	 * Log that an update was refused because the stored row cannot be read.
	 *
	 * @param string      $uuid      The row being updated.
	 * @param string|null $exception The failure behind it, when there was one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function refuseUnreadable(string $uuid, ?string $exception=null): void {
		$context = ['app' => AppIdentity::APP_ID, 'uuid' => $uuid];
		if ($exception !== null) {
			$context['exception'] = $exception;
		}

		$this->logger->error('Dossiq: refusing to update a row that cannot be read', $context);
	}//end refuseUnreadable()

	/**
	 * The case type as stored, with the definition pinned on it.
	 *
	 * @param array{objectService: object, register: string, schema: string}|null $context      The store context.
	 * @param string                                                               $caseTypeId   The caseType UUID.
	 * @param string                                                               $definitionId The definition UUID to pin.
	 *
	 * @return array<string, mixed>|null The full object to store, or null when the store or the row is unreadable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function pinnedRow(?array $context, string $caseTypeId, string $definitionId): ?array {
		if ($context === null) {
			return null;
		}

		return $this->mergeOntoStored(context: $context, uuid: $caseTypeId, payload: ['workflowDefinition' => $definitionId]);
	}//end pinnedRow()

	/**
	 * Merge the changed properties onto a stored definition and write it.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param array{uuid: string, payload: array<string, mixed>} $update The row to update, and the properties to write.
	 *
	 * @return mixed What the object service wrote, or null when the stored row is unreadable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function updateDefinition(array $context, array $update): mixed {
		['uuid' => $uuid, 'payload' => $payload] = $update;
		$merged = $this->mergeOntoStored(
			context: $context,
			uuid: $uuid,
			payload: $payload,
			jsonProperties: self::JSON_STRING_PROPERTIES,
		);
		if ($merged === null) {
			return null;
		}

		return $this->saveMerged(context: $context, merged: $merged, uuid: $uuid);
	}//end updateDefinition()

	/**
	 * Create a workflow definition row.
	 *
	 * @param array<string, mixed> $context The object service, register and schema.
	 * @param array<string, mixed> $payload The properties to write.
	 *
	 * @return array<string, mixed>|null The written row.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function createDefinition(array $context, array $payload): ?array {
		return $this->normalize(
			row: $context['objectService']->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $context['register'], schema: $context['schema']))
			)
		);
	}//end createDefinition()

	/**
	 * Lay the changed properties over the row as it is stored.
	 *
	 * Returns null when the row cannot be read, because writing the fragment
	 * on its own would replace a whole workflow with three keys.
	 *
	 * The metadata keys are dropped: `@self` is OpenRegister's own envelope and
	 * `id` is the uuid, which travels as the `uuid` argument.
	 *
	 * 🔑 A READ HANDS BACK `steps` AND `transitions` DECODED. They are stored as
	 * JSON strings, and OpenRegister answers a read with the decoded arrays, so
	 * merging the read straight back is refused with "Property 'steps' should
	 * be type 'string or null' but is 'array'". `$jsonProperties` names the
	 * properties to encode again on the way out. The list is per schema, and
	 * `caseType` has none: its array properties really are arrays.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param string $uuid The row being updated.
	 * @param array<string, mixed> $payload The properties to write.
	 * @param array<int, string> $jsonProperties Properties the schema stores as a JSON string.
	 *
	 * @return array<string, mixed>|null The full object to store, or null when the row is unreadable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function mergeOntoStored(array $context, string $uuid, array $payload, array $jsonProperties = []): ?array {
		$current = $this->storedRow(context: $context, uuid: $uuid);
		if ($current === null) {
			return null;
		}

		unset($current['@self'], $current['id']);

		$merged = array_merge($current, $payload);
		return $this->rows->withJsonEncoded(merged: $merged, jsonProperties: $jsonProperties);
	}//end mergeOntoStored()

	/**
	 * The row as it is stored, or null (logged) when it cannot be read.
	 *
	 * @param array{objectService: object, register: string, schema: string} $context The store context.
	 * @param string $uuid The row being updated.
	 *
	 * @return array<string, mixed>|null The stored row, or null when it is unreadable.
	 */
	private function storedRow(array $context, string $uuid): ?array {
		try {
			$current = $this->normalize(row: $this->findStored(context: $context, uuid: $uuid));
		} catch (\Throwable $e) {
			$this->refuseUnreadable(uuid: $uuid, exception: $e->getMessage());
			return null;
		}

		if ($current === null) {
			$this->refuseUnreadable(uuid: $uuid);
		}

		return $current;
	}//end storedRow()

	/**
	 * Pin `caseType.workflowDefinition` to a definition id.
	 *
	 * Pinning failure is non-fatal, because the consumer entrypoint falls back
	 * to the published and active row, so the failure is logged and swallowed.
	 *
	 * The pin travels on the whole case type for the reason `save()` gives: a
	 * one-key payload is a one-key object, and `caseType` requires a title.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 * @param string $definitionId The definition UUID to pin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function pinWorkflowDefinition(string $caseTypeId, string $definitionId): void {
		$context = $this->context(schemaKey: self::SCHEMA_CASE_TYPE);
		$merged = $this->pinnedRow(context: $context, caseTypeId: $caseTypeId, definitionId: $definitionId);
		if ($merged === null) {
			return;
		}

		try {
			$this->saveMerged(context: $context, merged: $merged, uuid: $caseTypeId);
		} catch (\Throwable $e) {
			$this->logger->error('Dossiq: failed to pin caseType.workflowDefinition', ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]);
		}
	}//end pinWorkflowDefinition()

	/**
	 * Load a case row, used to resolve the definition pinned to a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed>|null The case, or null when unavailable.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function findCase(string $caseId): ?array {
		return $this->findOne(schemaKey: self::SCHEMA_CASE, uuid: $caseId);
	}//end findCase()

	/**
	 * Fetch every statusType id belonging to a given caseType.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 *
	 * @return array<int, string> The statusType UUIDs.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function listStatusTypeIds(string $caseTypeId): array {
		$context = $this->context(schemaKey: self::SCHEMA_STATUS_TYPE);
		if ($context === null) {
			return [];
		}

		try {
			$rows = $this->searchByCaseType(context: $context, caseTypeId: $caseTypeId, limit: 500);
		} catch (\Throwable $e) {
			$this->logger->error('Dossiq: failed to list statusTypes for caseType', ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]);
			return [];
		}

		return $this->rows->idsOf(rows: $rows);
	}//end listStatusTypeIds()

	/**
	 * Whether the caseType has any cases pinned to it.
	 *
	 * Conservative — returns true when the count cannot be established, so a
	 * deprecation that would strand open cases is refused rather than risked.
	 *
	 * @param string $caseTypeId The caseType UUID.
	 *
	 * @return bool True when cases exist, or when the answer is unknown.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	public function hasCasesFor(string $caseTypeId): bool {
		$context = $this->context(schemaKey: self::SCHEMA_CASE);
		if ($context === null) {
			return true;
		}

		try {
			$results = $this->searchByCaseType(context: $context, caseTypeId: $caseTypeId, limit: 1);
		} catch (\Throwable $e) {
			$this->logger->error('Dossiq: failed to count open cases for caseType', ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]);
			return true;
		}

		return (count($results) > 0);
	}//end hasCasesFor()

	/**
	 * Coerce an OpenRegister result row to an associative array.
	 *
	 * @param mixed $row Result row from ObjectService.
	 *
	 * @return array<string, mixed>|null The row as an array, or null when uncoercible.
	 *
	 * @spec openspec/specs/workflow-definition-model/spec.md
	 */
	private function normalize(mixed $row): ?array {
		return $this->objectToArrayOrNull(value: $row);
	}//end normalize()
}//end class
