<?php

/**
 * Dossiq SearchesObjects trait
 *
 * Shared helper that bridges dossiq's lib/ to OpenRegister's real
 * ObjectService search API. OpenRegister's ObjectService has NO
 * `findObjects()` method — the correct entry points are
 * `searchObjects(array $query)` (numeric register/schema IDs in the
 * `@self` block, object-field filters at the top level) and
 * `searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters)`
 * (slug-aware bridge that resolves the slugs and merges `@self` itself).
 *
 * Every dossiq service/controller/job that previously called the
 * non-existent `findObjects()` (which 500-ed the entire complaints,
 * hearing, DSO and raadsinformatie surface) now funnels through
 * {@see self::searchObjectsAsArrays()}, which:
 *   - picks the numeric-ID path or the slug path automatically,
 *   - keeps the register/schema context in `@self`,
 *   - passes object-field filters (status, caseType, …) and OpenRegister
 *     pagination keys (`_limit`, `_offset`) straight through, and
 *   - normalises the `ObjectEntity[]|int` return into a plain
 *     `array<int, array<string, mixed>>` so existing array-access callers
 *     (`$row['field']`) keep working.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
 */

namespace OCA\Dossiq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IUserSession;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/**
 * Trait providing the canonical OpenRegister object-search bridge.
 *
 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
 */
trait SearchesObjects {
	/**
	 * Search OpenRegister objects and return them as plain associative arrays.
	 *
	 * Replacement for the non-existent `ObjectService::findObjects()`. Reads
	 * as the caller: whatever RBAC and tenancy allow them.
	 *
	 * @param object $objectService The OpenRegister ObjectService instance.
	 * @param int|string $register Register numeric ID or slug.
	 * @param int|string $schema Schema numeric ID or slug.
	 * @param array<string, mixed> $filters Object-field filters plus OpenRegister
	 *                                      pagination keys (`_limit`, `_offset`).
	 *
	 * @return array<int, array<string, mixed>> Matching objects as associative arrays.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a slug cannot be resolved
	 *                                                    in the caller's organisation.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function searchObjectsAsArrays(
		object $objectService,
		int|string $register,
		int|string $schema,
		array $filters = [],
	): array {
		return $this->searchObjectsWithin(
			search: new ObjectSearch(objectService: $objectService, register: $register, schema: $schema, filters: $filters, scope: [])
		);
	}//end searchObjectsAsArrays()

	/**
	 * The objects of one store that match the filters, read as the caller.
	 *
	 * @param array{objectService: object, register: int|string, schema: int|string} $store   Where the objects live.
	 * @param array<string, mixed>                                                   $filters Object-field filters.
	 *
	 * @return array<int, array<string, mixed>> Matching objects as associative arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function searchStoreAsArrays(array $store, array $filters): array {
		[$service, $register, $schema] = [$store['objectService'], $store['register'], $store['schema']];
		return $this->searchObjectsAsArrays(objectService: $service, register: $register, schema: $schema, filters: $filters);
	}//end searchStoreAsArrays()

	/**
	 * The same search past the caller's property and object read rules, within the active organisation.
	 *
	 * For a read the app has already authorised itself, under its own gate,
	 * audit and redaction, where OpenRegister's read rules would refuse a
	 * filter the gate permits (the citizen lookup filters on a property only
	 * a sensitive group may read). Multitenancy stays on, so the read never
	 * leaves the caller's organisation; only RBAC is lifted.
	 *
	 * @param object               $objectService The OpenRegister ObjectService instance.
	 * @param int|string           $register      Register numeric ID or slug.
	 * @param int|string           $schema        Schema numeric ID or slug.
	 * @param array<string, mixed> $filters       Object-field filters plus OpenRegister
	 *                                            pagination keys (`_limit`, `_offset`).
	 *
	 * @return array<int, array<string, mixed>> Matching objects as associative arrays.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a slug cannot be resolved.
	 *
	 * @spec openspec/specs/security-hardening/spec.md#requirement-a-citizen-lookup-answers-only-the-fields-the-caller-may-read-req-sec-cl-1
	 */
	protected function searchObjectsAsArraysPastReadRules(object $objectService, int|string $register, int|string $schema, array $filters = []): array {
		$search = new ObjectSearch(objectService: $objectService, register: $register, schema: $schema, filters: $filters, scope: ['_rbac' => false]);

		return $this->searchObjectsWithin(search: $search);
	}//end searchObjectsAsArraysPastReadRules()

	/**
	 * The same search, reading the whole register regardless of the caller.
	 *
	 * For seeding and repair, which run with no user session: OpenRegister
	 * fail-closes an anonymous caller, so a scoped read there returns nothing
	 * and the step reports success over an empty result.
	 *
	 * @param object $objectService The OpenRegister ObjectService instance.
	 * @param int|string $register Register numeric ID or slug.
	 * @param int|string $schema Schema numeric ID or slug.
	 * @param array<string, mixed> $filters Object-field filters plus OpenRegister
	 *                                      pagination keys (`_limit`, `_offset`).
	 *
	 * @return array<int, array<string, mixed>> Matching objects as associative arrays.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a slug cannot be resolved.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function searchObjectsAsArraysUnscoped(
		object $objectService,
		int|string $register,
		int|string $schema,
		array $filters = [],
	): array {
		return $this->searchObjectsWithin(
			search: new ObjectSearch(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: $filters,
				scope: ['_rbac' => false, '_multitenancy' => false]
			)
		);
	}//end searchObjectsAsArraysUnscoped()

	/**
	 * The one bridge both entry points run through.
	 *
	 * Chooses the id search when the schema is a numeric id (the register may be
	 * an id or a slug there), otherwise delegates to the slug-aware bridge.
	 *
	 * @param ObjectSearch $search Where to look, what to match and in which scope.
	 *
	 * @return array<int, array<string, mixed>> Matching objects as associative arrays.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a slug cannot be resolved.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-numeric-schema-id-takes-the-id-search-whatever-the-register-is-req-sst-002
	 */
	private function searchObjectsWithin(ObjectSearch $search): array {
		// Slug path: only for a schema slug. OpenRegister's slug search
		// resolves the schema by slug alone, so a schema id must not go there
		// (dossiq#1361: register 'dossiq' with the configured case schema id).
		if ($search->bySchemaId() === false) {
			return $this->normaliseObjectRows(
				rows: $search->objectService->searchObjectsBySlug(
					...self::slugSearchTarget(search: $search),
					...[$search->filters],
					// Passed only when asked, so a service without these
					// parameters still accepts the call.
					...$search->scope
				)
			);
		}

		// Id path: register/schema go into the `@self` metadata block,
		// object-field filters stay at the top level. A register slug is
		// passed as given; OpenRegister's id search resolves it.
		$query = $search->filters;
		$self = ($query['@self'] ?? []);
		$self['register'] = $search->registerReference();
		$self['schema'] = (int)$search->schema;
		$query['@self'] = $self;

		return $this->normaliseObjectRows(rows: $search->objectService->searchObjects($query, ...$search->scope));
	}//end searchObjectsWithin()

	/**
	 * The register and schema slugs in the shape the service's slug search takes.
	 *
	 * OpenRegister main takes one `Contract\RegisterSchemaSlugs` value as the
	 * first argument; released OpenRegister versions take the two slugs as
	 * strings. The service's own first parameter decides, so dossiq runs on
	 * both without a version check.
	 *
	 * @param ObjectSearch $search Where to look.
	 *
	 * @return list<mixed> The leading arguments of searchObjectsBySlug().
	 *
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-slug-search-passes-the-target-openregister-asks-for-req-sst-001
	 */
	private static function slugSearchTarget(ObjectSearch $search): array {
		$register = (string)$search->register;
		$schema = (string)$search->schema;

		$first = (new ReflectionMethod($search->objectService, 'searchObjectsBySlug'))->getParameters()[0] ?? null;
		$type = $first?->getType();
		if ($type instanceof ReflectionNamedType && $type->isBuiltin() === false && class_exists($type->getName()) === true) {
			$class = $type->getName();
			return [new $class($register, $schema)];
		}

		return [$register, $schema];
	}//end slugSearchTarget()

	/**
	 * Fetch a single OpenRegister object by id and return it as a plain array.
	 *
	 * Replacement for the non-existent `ObjectService::findObject()`. The real
	 * single-object entry point is `find(int|string $id, ?array $_extend, bool
	 * $files, register, schema)`, which returns an `ObjectEntity` or throws
	 * `DoesNotExistException` when the id is unknown. Dossiq callers expect a
	 * nullable associative array, so a missing object is mapped to `null`.
	 *
	 * @param object $objectService The OpenRegister ObjectService instance.
	 * @param int|string $register Register numeric ID or slug.
	 * @param int|string $schema Schema numeric ID or slug.
	 * @param string $id Object UUID / identifier.
	 *
	 * @return array<string, mixed>|null The object as an associative array, or
	 *                                   null when it does not exist.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function findObjectAsArray(
		object $objectService,
		int|string $register,
		int|string $schema,
		string $id,
	): ?array {
		try {
			$object = $objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}

		return $this->objectToArrayOrNull(value: $object);
	}//end findObjectAsArray()

	/**
	 * Read one object without RBAC or tenancy, for a lookup the app makes itself.
	 *
	 * A scoped read inside OpenRegister's anonymous evaluation scope (a portal
	 * filing) finds nothing even under runAsSystem().
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param int|string $register      Register id, UUID or slug.
	 * @param int|string $schema        Schema id, UUID or slug.
	 * @param string     $id            The object id.
	 *
	 * @return array<string,mixed>|null The object, or null when it does not exist.
	 *
	 * @spec openspec/changes/archive/2026-12-02-a-portal-filed-case-opens-like-a-staff-created-one/tasks.md
	 */
	protected function findObjectAsArrayUnscoped(
		object $objectService,
		int|string $register,
		int|string $schema,
		string $id,
	): ?array {
		try {
			$object = $objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}

		return $this->objectToArrayOrNull(value: $object);
	}//end findObjectAsArrayUnscoped()

	/**
	 * Read one stored object as an array, without OpenRegister's render.
	 *
	 * The same read and the same permission checks as {@see findObjectAsArray()},
	 * but OpenRegister hands back the stored object: no inlined relations, and a
	 * translatable field as its language map. Cheaper, for a lookup that only
	 * reads plain stored values (a duration, a number, a uuid, an identifier).
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param int|string $register      Register id, UUID or slug.
	 * @param int|string $schema        Schema id, UUID or slug.
	 * @param string     $id            The object id.
	 *
	 * @return array<string,mixed>|null The object, or null when it does not exist.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	protected function findStoredObjectAsArray(
		object $objectService,
		int|string $register,
		int|string $schema,
		string $id,
	): ?array {
		return $this->findStoredWithGuards(
			objectService: $objectService,
			lookup: [
				'id' => $id,
				'options' => new ObjectFindOptions(register: $register, schema: $schema, render: false),
				'guards' => ['_rbac' => true, '_multitenancy' => true],
			],
		);
	}//end findStoredObjectAsArray()

	/**
	 * Find one object as an array without its render, past RBAC and tenancy.
	 *
	 * The unscoped twin of findStoredObjectAsArray(), as findObjectAsArrayUnscoped()
	 * is to findObjectAsArray().
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param int|string $register      Register id, UUID or slug.
	 * @param int|string $schema        Schema id, UUID or slug.
	 * @param string     $id            The object id.
	 *
	 * @return array<string,mixed>|null The object, or null when it does not exist.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	protected function findStoredObjectAsArrayUnscoped(
		object $objectService,
		int|string $register,
		int|string $schema,
		string $id,
	): ?array {
		return $this->findStoredWithGuards(
			objectService: $objectService,
			lookup: [
				'id' => $id,
				'options' => new ObjectFindOptions(register: $register, schema: $schema, render: false),
				'guards' => ['_rbac' => false, '_multitenancy' => false],
			],
		);
	}//end findStoredObjectAsArrayUnscoped()

	/**
	 * Find one object without its render, with the given RBAC and tenancy guards.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $lookup        The object id, its ObjectFindOptions and the _rbac and _multitenancy switches.
	 *
	 * @return array<string,mixed>|null The object, or null when it does not exist.
	 */
	private function findStoredWithGuards(object $objectService, array $lookup): ?array {
		try {
			$object = $objectService->find(
				id: $lookup['id'],
				options: $lookup['options'],
				_rbac: $lookup['guards']['_rbac'],
				_multitenancy: $lookup['guards']['_multitenancy']
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}

		return $this->objectToArrayOrNull(value: $object);
	}//end findStoredWithGuards()

	/**
	 * Persist an object and return it as an array.
	 *
	 * The symmetric counterpart to findObjectAsArray(), and needed for the same
	 * reason. `ObjectServiceInterface::saveObject()` returns an
	 * `ObjectEntityInterface` (ADR-084); several callers here declare `: array`
	 * and returned what saveObject() gave them. That worked only while the
	 * service was reached through an untyped container lookup, which returned
	 * whatever it returned and told no one.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param int|string $register Register id, UUID or slug.
	 * @param int|string $schema Schema id, UUID or slug.
	 * @param array<string,mixed> $object The object to store.
	 * @param string|null $uuid The UUID of the object to update, or null to create.
	 *
	 * @return array<string,mixed>|null The stored object, or null if it cannot be represented as one.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function saveObjectAsArray(
		object $objectService,
		int|string $register,
		int|string $schema,
		array $object,
		?string $uuid = null,
	): ?array {
		return $this->objectToArrayOrNull(
			value: $objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuid
				)
			)
		);
	}//end saveObjectAsArray()

	/**
	 * Save an object without RBAC, for a record the app keeps itself.
	 *
	 * OpenRegister's runAsSystem() does not elevate inside its anonymous
	 * evaluation scope, which is where portaliq files a resident's case, so a
	 * listener on that save is refused unless the write itself bypasses RBAC.
	 *
	 * @param object              $objectService The OpenRegister object service.
	 * @param int|string          $register      Register id, UUID or slug.
	 * @param int|string          $schema        Schema id, UUID or slug.
	 * @param array<string,mixed> $object        The object to store.
	 * @param string|null         $uuid          The UUID of the object to update, or null to create.
	 *
	 * @return array<string,mixed>|null The stored object, or null if it cannot be represented as one.
	 *
	 * @spec openspec/changes/archive/2026-12-02-a-portal-filed-case-opens-like-a-staff-created-one/tasks.md
	 */
	protected function saveObjectAsArrayUnscoped(
		object $objectService,
		int|string $register,
		int|string $schema,
		array $object,
		?string $uuid = null,
	): ?array {
		return $this->objectToArrayOrNull(
			value: $objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuid
				),
				_rbac: false
			)
		);
	}//end saveObjectAsArrayUnscoped()

	/**
	 * Write a partial update past the caller's read and write rules.
	 *
	 * For a row a guard already let the caller act on: OpenRegister's
	 * patchObject() looks its target up under the caller's read rules whatever
	 * the flags, so the row is read past RBAC and multitenancy and saved whole.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array{0: int|string, 1: int|string} $target Register and schema.
	 * @param string               $id            The object UUID.
	 * @param array<string, mixed> $changes       The fields to write.
	 *
	 * @return array<string, mixed>|null The stored object.
	 *
	 * @throws RuntimeException When the row is not there.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	protected function patchObjectAsArrayUnscoped(object $objectService, array $target, string $id, array $changes): ?array {
		[$register, $schema] = $target;
		$stored = $this->findObjectAsArrayUnscoped(objectService: $objectService, register: $register, schema: $schema, id: $id);
		if ($stored === null) {
			throw new RuntimeException('object_not_found_for_partial_write');
		}

		unset($stored['@self'], $stored['id'], $stored['uuid']);

		return $this->saveObjectAsArrayUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			object: array_merge($stored, $changes),
			uuid: $id
		);
	}//end patchObjectAsArrayUnscoped()

	/**
	 * Write only these fields onto a stored object, and return it as an array.
	 *
	 * `saveObject()` with a uuid is PUT-semantic: the payload IS the new
	 * object. A property it leaves out is written back as null, and with hard
	 * validation on (OpenRegister's default) a payload missing a required
	 * property is refused. So a save of `['status' => ...]` alone does not
	 * change a status; it fails, or it wipes the rest of the record.
	 *
	 * This is the PATCH seam for a caller that owns a few fields:
	 *
	 *  - `patchObject()` when the installed OpenRegister has it, which reads,
	 *    merges and saves under one roof, with validation, audit trail and
	 *    events still applied;
	 *  - otherwise a fresh read with the changes merged on top, saved whole.
	 *    The `@self` metadata block and the id stay out of that payload, so a
	 *    save never re-applies the owner, organisation or folder it read.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param int|string           $register      Register id, UUID or slug.
	 * @param int|string           $schema        Schema id, UUID or slug.
	 * @param string               $id            The stored object's uuid.
	 * @param array<string, mixed> $changes       The fields to write, and nothing else.
	 *
	 * @return array<string, mixed>|null The stored object, or null if it cannot be represented as one.
	 *
	 * @throws RuntimeException When the object cannot be read on the fallback path,
	 *                           or the service offers no seam that writes partially.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function patchObjectAsArray(
		object $objectService,
		int|string $register,
		int|string $schema,
		string $id,
		array $changes,
	): ?array {
		$request = ['id' => $id, 'changes' => $changes, 'register' => $register, 'schema' => $schema];
		if (method_exists($objectService, 'patchObject') === true) {
			return $this->patchThroughObjectService(objectService: $objectService, request: $request);
		}

		if (method_exists($objectService, 'find') === false) {
			// Neither seam: a partial payload would replace the object, and
			// saving one is exactly the defect this method exists to remove.
			throw new RuntimeException('object_service_cannot_write_partially');
		}

		return $this->patchByReadAndSave(objectService: $objectService, request: $request);
	}//end patchObjectAsArray()

	/**
	 * Patch through the object service's own patchObject() seam.
	 *
	 * @param object                                                                              $objectService The OpenRegister object service.
	 * @param array{id: string, changes: array<string, mixed>, register: int|string, schema: int|string} $request       What to patch.
	 *
	 * @return array<string, mixed>|null The stored object, or null if it cannot be represented as one.
	 */
	private function patchThroughObjectService(object $objectService, array $request): ?array {
		$target = new ObjectFindTarget(register: $request['register'], schema: $request['schema']);
		$patch = new ObjectPatch(objectId: $request['id'], data: $request['changes'], target: $target);

		return $this->objectToArrayOrNull(value: $objectService->patchObject($patch));
	}//end patchThroughObjectService()

	/**
	 * Read the stored object, merge the changes on top and save it whole.
	 *
	 * @param object                                                                              $objectService The OpenRegister object service.
	 * @param array{id: string, changes: array<string, mixed>, register: int|string, schema: int|string} $request       What to patch.
	 *
	 * @return array<string, mixed>|null The stored object, or null if it cannot be represented as one.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function patchByReadAndSave(object $objectService, array $request): ?array {
		$stored = $this->storedForPartialWrite(objectService: $objectService, request: $request);

		return $this->saveObjectAsArray(
			objectService: $objectService,
			register: $request['register'],
			schema: $request['schema'],
			object: array_merge($stored, $request['changes']),
			uuid: $request['id']
		);
	}//end patchByReadAndSave()

	/**
	 * Read the object a partial write targets, without its `@self` block and id.
	 *
	 * @param object                                                                              $objectService The OpenRegister object service.
	 * @param array{id: string, changes: array<string, mixed>, register: int|string, schema: int|string} $request       What to patch.
	 *
	 * @return array<string, mixed> The stored fields.
	 *
	 * @throws RuntimeException When the object is not there.
	 */
	private function storedForPartialWrite(object $objectService, array $request): array {
		$stored = $this->findObjectAsArray(
			objectService: $objectService,
			register: $request['register'],
			schema: $request['schema'],
			id: $request['id']
		);
		if ($stored === null) {
			throw new RuntimeException('object_not_found_for_partial_write');
		}

		unset($stored['@self'], $stored['id']);

		return $stored;
	}//end storedForPartialWrite()

	/**
	 * Coerce an ObjectService write result to an array.
	 *
	 * @param mixed $value The raw result.
	 *
	 * @return array<string, mixed>|null The object data, or null when uncoercible.
	 */
	private function objectToArrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$serialized = $value->jsonSerialize();
			if (is_array($serialized) === true) {
				return $serialized;
			}
		}

		return null;
	}//end objectToArrayOrNull()

	/**
	 * Run a callable through `ObjectService::runAsSystem()` when available,
	 * falling back to a direct call otherwise.
	 *
	 * Repair steps and boot-time seed services run with NO Nextcloud user
	 * session — anonymous callers are fail-closed for create/update/delete
	 * (OpenRegister #1955) and, on schemas without an explicit `public`
	 * grant, for reads too. `ObjectService::runAsSystem()` scopes a trusted
	 * "system principal" elevation to exactly the callable passed in, so
	 * only wrap operations whose inputs originate from code or the app's
	 * own shipped seed data — never user-supplied request data.
	 *
	 * The `method_exists()` guard keeps this call site working against
	 * older OpenRegister releases that predate `runAsSystem()`, running the
	 * operation directly (the pre-existing behaviour) instead of failing.
	 *
	 * @param object $objectService The OpenRegister ObjectService instance.
	 * @param callable $operation The trusted, code/seed-data-driven operation to run.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @phpstan-impure This RUNS the caller's closure, so anything it touches —
	 *      instance counters included — has changed by the time this returns.
	 *      Without the tag PHPStan carries the pre-call state across, and
	 *      reported a counter incremented inside the closure as "always 0".
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	protected function runAsSystemIfAvailable(object $objectService, callable $operation): mixed {
		if (method_exists($objectService, 'runAsSystem') === true) {
			return $objectService->runAsSystem($operation);
		}

		return $operation();
	}//end runAsSystemIfAvailable()

	/**
	 * Patch fields the platform itself produces as a system operation.
	 *
	 * For fields the schema declares `readOnly` (a client never writes them):
	 * OpenRegister refuses a readOnly change outside a system operation
	 * ("Cannot modify readOnly properties"), so the service that IS their
	 * writer patches them through here. Only the given fields are written, and
	 * only pass values the calling service computed, never request data.
	 *
	 * @param array{0: object, 1: int|string, 2: int|string} $source  The object service, register and schema.
	 * @param string                                         $id      The object id.
	 * @param array<string, mixed>                           $changes The platform-owned fields to write.
	 *
	 * @return array<string, mixed>|null The stored object, or null when the store answers none.
	 *
	 * @phpstan-impure Writes the object.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
	 */
	protected function patchObjectAsSystem(array $source, string $id, array $changes): ?array {
		[$objectService, $register, $schema] = $source;
		$patch = fn (): ?array => $this->patchObjectAsArray(
			objectService: $objectService, register: $register, schema: $schema, id: $id, changes: $changes
		);

		return $this->runAsSystemIfAvailable(objectService: $objectService, operation: $patch);
	}//end patchObjectAsSystem()

	/**
	 * Run an operation as the system when nobody is signed in, else as the caller.
	 *
	 * An install, an import, an occ command or a cron job has no user, and
	 * OpenRegister refuses every read by "Anonymous". A signed-in caller
	 * keeps their own rights: this never elevates a request that has a user.
	 *
	 * @param object            $objectService The OpenRegister ObjectService instance.
	 * @param IUserSession|null $userSession   The session; null runs the operation as it is.
	 * @param callable          $operation     The operation.
	 *
	 * @return mixed Whatever the callable returns.
	 *
	 * @phpstan-impure Runs the caller's closure.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-read-or-write-with-nobody-signed-in-runs-as-the-system-req-cm-83
	 */
	protected function asSystemWithoutUser(object $objectService, ?IUserSession $userSession, callable $operation): mixed {
		if ($userSession === null || $userSession->getUser() !== null) {
			return $operation();
		}

		return $this->runAsSystemIfAvailable(objectService: $objectService, operation: $operation);
	}//end asSystemWithoutUser()

	/**
	 * Coerce a searchObjects()/searchObjectsBySlug() return into a list of arrays.
	 *
	 * The OpenRegister search API returns `ObjectEntity[]` for a normal query or
	 * an `int` in count mode; either way callers in dossiq expect a list of
	 * associative arrays. ObjectEntity instances are flattened via jsonSerialize().
	 *
	 * @param mixed $rows Raw search result.
	 *
	 * @return array<int, array<string, mixed>> Normalised list of object arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	private function normaliseObjectRows(mixed $rows): array {
		if (is_array($rows) === false) {
			return [];
		}

		$list = [];
		foreach ($rows as $item) {
			if (is_array($item) === true) {
				$list[] = $item;
				continue;
			}

			if (is_object($item) === false) {
				continue;
			}

			// OpenRegister returns ObjectEntity instances which expose
			// jsonSerialize(); fall back to a plain object cast for any other
			// object shape so callers always receive associative arrays.
			if (method_exists($item, 'jsonSerialize') === true) {
				$serialized = $item->jsonSerialize();
				if (is_array($serialized) === true) {
					$list[] = $serialized;
					continue;
				}
			}

			$list[] = (array)$item;
		}//end foreach

		return $list;
	}//end normaliseObjectRows()
}//end trait
