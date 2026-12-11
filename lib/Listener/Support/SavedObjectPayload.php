<?php

/**
 * Reading a saved OpenRegister object off an object event.
 *
 * The created event names its getter `getObject()`, the updated event
 * `getNewObject()` and `getOldObject()`, and each hands back an entity.
 * Listeners that sync something to a saved object need the same three
 * answers: the object after the save, the object before it, and whether it
 * belongs to a configured schema. This trait gives them once.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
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
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCP\EventDispatcher\Event;

/**
 * The saved object, the object before the save, and its schema.
 *
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */
trait SavedObjectPayload {

	/**
	 * The object after the save, with a top-level id.
	 *
	 * @param Event $event An ObjectCreatedEvent or ObjectUpdatedEvent.
	 *
	 * @return array<string, mixed>|null
	 */
	private function savedObject(Event $event): ?array {
		$entity = $this->eventValue(event: $event, method: 'getObject') ?? $this->eventValue(event: $event, method: 'getNewObject');

		return $this->objectArray(entity: $entity);
	}//end savedObject()

	/**
	 * The object before the save, null on a create.
	 *
	 * @param Event $event An object event.
	 *
	 * @return array<string, mixed>|null
	 */
	private function previousObject(Event $event): ?array {
		return $this->objectArray(entity: $this->eventValue(event: $event, method: 'getOldObject'));
	}//end previousObject()

	/**
	 * Whether the save left these fields as they were.
	 *
	 * A create has no before, so it always counts as a change.
	 *
	 * @param array<string, mixed>|null $before The object before the save.
	 * @param array<string, mixed>      $after  The object after it.
	 * @param string[]                  $fields The fields that matter.
	 *
	 * @return bool True when every field is unchanged.
	 */
	private function unchanged(?array $before, array $after, array $fields): bool {
		if ($before === null) {
			return false;
		}

		foreach ($fields as $field) {
			if (json_encode($before[$field] ?? null) !== json_encode($after[$field] ?? null)) {
				return false;
			}
		}

		return true;
	}//end unchanged()

	/**
	 * Whether the saved object is outside the configured schema, read without serialising it.
	 *
	 * Every object save in any schema reaches the timer listeners, and serialising the
	 * object costs milliseconds; the entity's own schema answers most of them. False when
	 * the entity cannot tell, so the caller then checks the serialised payload as before.
	 *
	 * @param Event  $event      An ObjectCreatedEvent or ObjectUpdatedEvent.
	 * @param string $configured The configured schema id or slug.
	 *
	 * @return bool True only when the saved object certainly is not in that schema.
	 *
	 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
	 */
	private function savedOutsideSchema(Event $event, string $configured): bool {
		if ($configured === '') {
			return true;
		}

		$entity = $this->eventValue(event: $event, method: 'getObject') ?? $this->eventValue(event: $event, method: 'getNewObject');
		if (is_object($entity) === false || method_exists($entity, 'getSchema') === false) {
			return false;
		}

		$schema = $entity->getSchema();
		if ($schema !== null && is_string($schema) === false) {
			return false;
		}

		return $this->inSchema(object: ['schema' => (string) $schema], configured: $configured) === false;
	}//end savedOutsideSchema()

	/**
	 * Whether the object belongs to the schema a config key names.
	 *
	 * @param array<string, mixed> $object    The object payload.
	 * @param string               $configured The configured schema id or slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function inSchema(array $object, string $configured): bool {
		return (new SchemaMembership())->belongsTo(object: $object, expected: $configured);
	}//end inSchema()

	/**
	 * Call an event getter when the event has it.
	 *
	 * @param Event  $event  The event.
	 * @param string $method The getter.
	 *
	 * @return mixed The value, or null.
	 */
	private function eventValue(Event $event, string $method): mixed {
		if (method_exists($event, $method) === false) {
			return null;
		}

		return $event->{$method}();
	}//end eventValue()

	/**
	 * An entity or array as the object's array, with a top-level id.
	 *
	 * @param mixed $entity The entity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function objectArray(mixed $entity): ?array {
		$data = $this->entityData(entity: $entity);
		if ($data === null) {
			return null;
		}

		$data['id'] = (string) ($data['id'] ?? ($data['@self']['id'] ?? ''));
		return $data;
	}//end objectArray()

	/**
	 * An array as it is, or what a serialisable entity serialises to when that is an array.
	 *
	 * @param mixed $entity The entity.
	 *
	 * @return array<string, mixed>|null
	 */
	private function entityData(mixed $entity): ?array {
		if (is_array($entity) === true) {
			return $entity;
		}

		if (is_object($entity) === false || method_exists($entity, 'jsonSerialize') === false) {
			return null;
		}

		$serialized = $entity->jsonSerialize();
		if (is_array($serialized) === false) {
			return null;
		}

		return $serialized;
	}//end entityData()
}//end trait
