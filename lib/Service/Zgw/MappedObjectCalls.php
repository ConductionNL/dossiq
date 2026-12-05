<?php

/**
 * Dossiq mapped object calls
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Zgw
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;

/**
 * The calls on OpenRegister's object service for an object of a mapped
 * schema: find, save, delete, lock and unlock, each with the register and
 * schema the ZGW mapping names (`sourceRegister`, `sourceSchema`).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class MappedObjectCalls {
	/**
	 * Find one object of the mapped schema.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param string               $uuid          The object.
	 * @param array<string, mixed> $mapping       The ZGW mapping.
	 *
	 * @return mixed The stored row.
	 *
	 * @throws \Throwable When the object cannot be found.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function find(object $objectService, string $uuid, array $mapping): mixed {
		return $objectService->find(
			$uuid,
			new ObjectFindOptions(register: $mapping['sourceRegister'], schema: $mapping['sourceSchema'])
		);
	}//end find()

	/**
	 * Save an object in the mapped schema: a new one without a uuid, else the object with that uuid.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $data          The object data.
	 * @param array<string, mixed> $mapping       The ZGW mapping.
	 * @param string|null          $uuid          The object to save over, null for a new one.
	 *
	 * @return mixed The saved row.
	 *
	 * @throws \Throwable When the object cannot be saved.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function save(object $objectService, array $data, array $mapping, ?string $uuid=null): mixed {
		return $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $mapping['sourceRegister'], schema: $mapping['sourceSchema']),
				uuid: $uuid
			)
		);
	}//end save()

	/**
	 * Delete an object.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $uuid          The object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function delete(object $objectService, string $uuid): void {
		$objectService->deleteObject(new ObjectDeletion(uuid: $uuid));
	}//end delete()

	/**
	 * Lock an object through OpenRegister.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $uuid          The object.
	 *
	 * @return bool False when OpenRegister answers that the object is already locked.
	 *
	 * @throws \Throwable When OpenRegister fails the lock for any other reason.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function lock(object $objectService, string $uuid): bool {
		try {
			$objectService->lockObject(new LockRequest(identifier: $uuid));
		} catch (LockedException $e) {
			return false;
		}

		return true;
	}//end lock()

	/**
	 * Unlock an object through OpenRegister.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param string $uuid          The object.
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister fails the unlock.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function unlock(object $objectService, string $uuid): void {
		$objectService->unlockObject(new UnlockRequest(identifier: $uuid));
	}//end unlock()
}//end class
