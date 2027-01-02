<?php

/**
 * Dossiq Dossier Records
 *
 * The case dossier as it is stored in the register: the zaakinformatieobject
 * joins between a case and its documents, the informatieobject records, and
 * the default confidentiality of a document type.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\InformatieobjectStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ObjectSearch;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The joins and informatieobject records of a case dossier.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DossierRecords {
	use SearchesObjects;

	/**
	 * The rule name OpenRegister gives a refusal of its classification floor.
	 *
	 * @var string
	 */
	private const FLOOR_RULE = 'classification-floor';

	/**
	 * The register, read and refused the one shared way.
	 *
	 * @var DossierRegisterInterface
	 */
	private readonly DossierRegisterInterface $dossierRegister;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service (config + ObjectService).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
		$this->dossierRegister = DossierRegisters::over(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Resolve the ObjectService and register, throwing when unavailable.
	 *
	 * @return array{0: object, 1: string} The object service and the register.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the register is not configured.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function context(): array {
		return $this->dossierRegister->context();
	}//end context()

	/**
	 * Where the informatieobject records are stored.
	 *
	 * @return InformatieobjectStore The object service, the register and the informatieobject schema.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the register is not configured.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function informatieobjects(): InformatieobjectStore {
		[$objectService, $register] = $this->context();

		return new InformatieobjectStore(
			objectService: $objectService,
			register: $register,
			infoSchema: $this->settingsService->getConfigValue('dossier_informatieobject_schema'),
		);
	}//end informatieobjects()

	/**
	 * Link an existing informatieobject to a case without duplicating the join.
	 *
	 * @param string $caseId       The case (zaak) UUID.
	 * @param string $infoObjectId The informatieobject UUID.
	 *
	 * @return array<string, mixed> The join summary.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function link(string $caseId, string $infoObjectId): array {
		$existing = $this->joinsOf(ids: ['caseId' => $caseId, 'infoObjectId' => $infoObjectId], limit: 1);

		if (empty($existing) === false) {
			return [
				'id' => ($existing[0]['id'] ?? ''),
				'case' => $caseId,
				// The join was already there: this link made no new one.
				'duplicated' => true,
			];
		}

		return $this->createJoin(caseId: $caseId, infoObjectId: $infoObjectId);
	}//end link()

	/**
	 * The join records between one case and one informatieobject.
	 *
	 * @param array{caseId: string, infoObjectId: string} $ids   The case (zaak) UUID and the informatieobject UUID.
	 * @param int                                         $limit How many joins to read at most.
	 *
	 * @return array<int, array<string, mixed>> The joins.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 */
	private function joinsOf(array $ids, int $limit): array {
		['caseId' => $caseId, 'infoObjectId' => $infoObjectId] = $ids;
		[$objectService, $register] = $this->context();
		$joinSchema = $this->settingsService->getConfigValue('dossier_zaakinformatieobject_schema');

		return $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $joinSchema,
			filters: ['case' => $caseId, 'informatieobject' => $infoObjectId, '_limit' => $limit],
		);
	}//end joinsOf()

	/**
	 * Unlink an informatieobject from a case: only the join records are deleted.
	 *
	 * @param string $caseId       The case (zaak) UUID.
	 * @param string $infoObjectId The informatieobject UUID.
	 *
	 * @return bool True when at least one join was removed.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function unlink(string $caseId, string $infoObjectId): bool {
		[$objectService, $register] = $this->context();
		$joinSchema = $this->settingsService->getConfigValue('dossier_zaakinformatieobject_schema');

		$joins = $this->joinsOf(ids: ['caseId' => $caseId, 'infoObjectId' => $infoObjectId], limit: 100);

		$removed = false;
		foreach ($joins as $join) {
			$joinId = (string)($join['id'] ?? ($join['uuid'] ?? ''));
			if ($joinId === '') {
				continue;
			}

			$objectService->deleteObject(new ObjectDeletion(uuid: $joinId, target: new ObjectFindTarget(register: $register, schema: $joinSchema)));
			$removed = true;
		}

		return $removed;
	}//end unlink()

	/**
	 * The informatieobjecten joined to a case, as the caller may read them unless a scope lifts that.
	 *
	 * A lifted scope (`['_rbac' => false, '_multitenancy' => false]`) is only for an
	 * answer that counts documents without showing them, such as a case's
	 * completeness, to a caller already allowed to read the case.
	 *
	 * @param string              $caseId The case (zaak) UUID.
	 * @param array<string, bool> $scope  The scope-lifting parameters, or none for the caller's read.
	 *
	 * @return list<array<string, mixed>> The documents.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function documentsOf(string $caseId, array $scope = []): array {
		[$objectService, $register] = $this->context();
		$joinSchema = $this->settingsService->getConfigValue('dossier_zaakinformatieobject_schema');
		$store = new InformatieobjectStore(
			objectService: $objectService, register: $register, infoSchema: $this->settingsService->getConfigValue('dossier_informatieobject_schema'),
		);

		$joins = $this->rowsOf(store: $store, schema: $joinSchema, filters: ['case' => $caseId, '_limit' => 500], scope: $scope);

		return $this->joinedDocuments(store: $store, joins: $joins, scope: $scope);
	}//end documentsOf()

	/**
	 * Rows of one schema in the store's register, in the given scope.
	 *
	 * @param InformatieobjectStore $store   The register and object service.
	 * @param string                $schema  The schema.
	 * @param array<string, mixed>  $filters The search filters.
	 * @param array<string, bool>   $scope   The scope-lifting parameters, or none for the caller's read.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsOf(InformatieobjectStore $store, string $schema, array $filters, array $scope): array {
		return $this->searchObjectsWithin(
			search: new ObjectSearch(
				objectService: $store->objectService,
				register: $store->register,
				schema: $schema,
				filters: $filters,
				scope: $scope
			)
		);
	}//end rowsOf()

	/**
	 * The informatieobjecten the join rows point at, skipping rows without one and documents that do not resolve.
	 *
	 * @param InformatieobjectStore            $store Where the informatieobjecten are read from.
	 * @param array<int, array<string, mixed>> $joins The zaakinformatieobject join rows.
	 * @param array<string, bool>              $scope The scope-lifting parameters, or none for the caller's read.
	 *
	 * @return array<int, array<string, mixed>> The documents.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 */
	private function joinedDocuments(InformatieobjectStore $store, array $joins, array $scope): array {
		$all = array_map(static fn ($join): string => (string)($join['informatieobject'] ?? ''), $joins);
		$ids = array_values(array_filter($all, static fn (string $id): bool => $id !== ''));
		if ($ids === []) {
			return [];
		}

		// ONE READ FOR THE WHOLE CASE, NOT ONE PER DOCUMENT. Every document of
		// the case is asked for by id in a single search, so a case with twenty
		// documents costs one OpenRegister read instead of twenty (making a
		// starting document read the dossier for its file name: ~110 ms of
		// that request). The same access rules apply as to a single find.
		$unique = array_values(array_unique($ids));
		$rows = $this->rowsOf(store: $store, schema: $store->infoSchema, filters: ['_ids' => $unique, '_limit' => count($unique)], scope: $scope);
		$byId = array_column($rows, null, 'id');

		// In the order of the joins, as before.
		$documents = array_map(static fn (string $id): ?array => ($byId[$id] ?? null), $ids);

		return array_values(array_filter($documents, static fn (?array $document): bool => $document !== null));
	}//end joinedDocuments()

	/**
	 * Fetch a single informatieobject as an array.
	 *
	 * @param string $infoObjectId The informatieobject UUID.
	 *
	 * @return array<string, mixed>|null The record, or null when it does not resolve.
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function find(string $infoObjectId): ?array {
		[$objectService, $register] = $this->context();
		$infoSchema = $this->settingsService->getConfigValue('dossier_informatieobject_schema');

		return $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $infoSchema,
			id: $infoObjectId,
		);
	}//end find()

	/**
	 * Apply only the given fields to a stored informatieobject.
	 *
	 * @param string               $infoObjectId The informatieobject UUID.
	 * @param array<string, mixed> $changes      The fields to set.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or config missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function patch(string $infoObjectId, array $changes): void {
		[$objectService, $register] = $this->context();
		$infoSchema = $this->settingsService->getConfigValue('dossier_informatieobject_schema');

		$this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $infoSchema, id: $infoObjectId, changes: $changes);
	}//end patch()

	/**
	 * The default classification of an informatieobjecttype, or `intern`.
	 *
	 * @param string $type The informatieobjecttype UUID.
	 *
	 * @return string The classification.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function defaultClassification(string $type): string {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$typeSchema = $this->settingsService->getConfigValue('dossier_informatieobjecttype_schema');

		if ($objectService === null || $register === '' || $typeSchema === '') {
			return 'intern';
		}

		$record = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $typeSchema, id: $type);

		$level = (string)($record['vertrouwelijkheidaanduiding'] ?? '');
		if ((new DeclaredClassificationLevels())->has(level: $level) === true) {
			return $level;
		}

		return 'intern';
	}//end defaultClassification()

	/**
	 * The confidentiality an upload gets: the submitted one, or the type default.
	 *
	 * A submitted level is asked of OpenRegister's classification floor before
	 * anything is written (the informatieobject schema reads its floor from the
	 * document type), so a refused level leaves no file behind on the case.
	 *
	 * @param string $type The document type uuid.
	 * @param array<string, mixed> $metadata The submitted metadata.
	 *
	 * @return string The classification.
	 *
	 * @throws \InvalidArgumentException When the submitted level is less restrictive than the default.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md
	 */
	public function uploadClassification(string $type, array $metadata): string {
		$classification = (string)($metadata['vertrouwelijkheidaanduiding'] ?? '');
		if ($classification === '') {
			return $this->defaultClassification(type: $type);
		}

		if ($this->belowTypeFloor(type: $type, classification: $classification) === true) {
			// REQ-ZAK-003d: a user may only override to a MORE restrictive level.
			throw new InvalidArgumentException(
				'Classification may not be less restrictive than the document type default'
			);
		}

		return $classification;
	}//end uploadClassification()

	/**
	 * Whether OpenRegister's classification floor refuses a level for a document of this type.
	 *
	 * Only the floor's own verdict counts: the sample carries just the level and
	 * the type, so the schema's other rules are not asked. Without a validate
	 * call (an older OpenRegister) nothing is refused here; the save still
	 * refuses a level below the floor.
	 *
	 * @param string $type           The document type uuid.
	 * @param string $classification The submitted level.
	 *
	 * @return bool True when the level ranks below the type's floor.
	 *
	 * @spec openspec/changes/archive/2026-12-05-document-clearance-declared-on-the-schema/tasks.md
	 */
	private function belowTypeFloor(string $type, string $classification): bool {
		$store = $this->informatieobjects();
		if ($store->infoSchema === '' || method_exists($store->objectService, 'validateObject') === false) {
			return false;
		}

		$verdict = $store->objectService->validateObject(
			object: ['vertrouwelijkheidaanduiding' => $classification, 'informatieobjecttype' => $type],
			register: $store->register,
			schema: $store->infoSchema,
		);

		$floorRule = static fn ($error): bool => (is_array($error) === true && ($error['rule'] ?? '') === self::FLOOR_RULE);

		return array_filter((array)($verdict->errors ?? []), $floorRule) !== [];
	}//end belowTypeFloor()

	/**
	 * Create a zaakinformatieobject join object.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $infoObjectId The informatieobject UUID.
	 *
	 * @return array<string, mixed> The join summary.
	 */
	private function createJoin(string $caseId, string $infoObjectId): array {
		[$objectService, $register] = $this->context();
		$joinSchema = $this->settingsService->getConfigValue('dossier_zaakinformatieobject_schema');

		$summary = ['case' => $caseId, 'informatieobject' => $infoObjectId];
		$saved = $objectService->saveObject(
			object: $summary + ['natureRelationshipDisplay' => 'Hoort at omgekeerd', 'registrationDate' => date('Y-m-d\TH:i:s\Z')],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $joinSchema))
		);

		return ['id' => $this->savedUuid(saved: $saved)] + $summary + ['duplicated' => false];
	}//end createJoin()

	/**
	 * Read the UUID out of whatever `ObjectService::saveObject()` returned.
	 *
	 * OpenRegister returns an ObjectEntity when the register is live and a
	 * plain array in the array-mode/test paths, so both shapes are handled.
	 * The UUID MUST come from the SAVED result — the input payload never
	 * carries an `id`, so reading it back from the payload always yielded ''.
	 *
	 * `is_callable()` rather than `method_exists()`: ObjectEntity declares
	 * `uuid` as a protected property and exposes `getUuid()` only through
	 * `OCP\AppFramework\Db\Entity::__call()`. `method_exists()` does not see
	 * magic methods and would report false for every live object, silently
	 * dropping this to the array branch and returning ''. `is_callable()`
	 * accounts for `__call()`, and `call_user_func()` keeps the invocation
	 * resolvable for static analysis.
	 *
	 * @param mixed $saved The saveObject() return value.
	 *
	 * @return string The saved object UUID, or '' when it cannot be resolved.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function savedUuid(mixed $saved): string {
		if (is_object($saved) === true && is_callable([$saved, 'getUuid']) === true) {
			return (string)call_user_func([$saved, 'getUuid']);
		}

		$row = (array)$saved;
		$self = (array)($row['@self'] ?? []);
		return (string)($row['id'] ?? ($self['id'] ?? ''));
	}//end savedUuid()
}//end class
