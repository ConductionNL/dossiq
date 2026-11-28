<?php

/**
 * An in-memory OpenRegister object service for the Documenten helper tests.
 *
 * Holds objects by uuid, records every save, delete, lock and unlock, and
 * answers a search from a queue of prepared pages. `getLockInfo()` is left
 * out on purpose: the lock helpers probe for it and fall back to the object,
 * which is the path these tests exercise. {@see DrcFakeLockingObjectService}
 * adds it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use RuntimeException;

/**
 * In-memory object service: find, save, delete, lock, unlock and search.
 */
class DrcFakeObjectService {

	/**
	 * The stored objects, keyed by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $objects = [];

	/**
	 * Every save: the data and the options it was saved with.
	 *
	 * @var array<int, array{object: array<string, mixed>, options: ObjectSaveOptions}>
	 */
	public array $saves = [];

	/**
	 * The uuids deleted, in order.
	 *
	 * @var array<int, string>
	 */
	public array $deleted = [];

	/**
	 * The uuids locked through the lock system, in order.
	 *
	 * @var array<int, string>
	 */
	public array $locked = [];

	/**
	 * The uuids unlocked through the lock system, in order.
	 *
	 * @var array<int, string>
	 */
	public array $unlocked = [];

	/**
	 * The search pages to answer, in order; an exception in the queue is thrown.
	 *
	 * @var array<int, array<string, mixed>|\Throwable>
	 */
	public array $pages = [];

	/**
	 * The parameters of every search built, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $queries = [];

	/**
	 * What lockObject() and unlockObject() throw, if anything.
	 *
	 * @var \Throwable|null
	 */
	public ?\Throwable $lockFailure = null;

	/**
	 * Find an object by uuid.
	 *
	 * @param int|string             $id      The uuid.
	 * @param ObjectFindOptions|null $options Where to look.
	 *
	 * @return array<string, mixed> The stored object.
	 *
	 * @throws RuntimeException When no object has that uuid.
	 */
	public function find(int|string $id='', ?ObjectFindOptions $options=null): array {
		if (isset($this->objects[(string)$id]) === false) {
			throw new RuntimeException(message: 'Not found: ' . $id);
		}

		return $this->objects[(string)$id];
	}//end find()

	/**
	 * Save an object, storing it under its uuid when the options name one.
	 *
	 * @param array<string, mixed> $object  The data.
	 * @param ObjectSaveOptions    $options Where and under which uuid.
	 *
	 * @return array<string, mixed> The saved object, with an id.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): array {
		$this->saves[] = ['object' => $object, 'options' => $options];
		$uuid = $options->uuid ?? ($object['id'] ?? 'new-uuid');
		$this->objects[$uuid] = ['id' => $uuid] + $object;

		return $this->objects[$uuid];
	}//end saveObject()

	/**
	 * Delete an object.
	 *
	 * @param ObjectDeletion $deletion The object to delete.
	 *
	 * @return bool Always true.
	 */
	public function deleteObject(ObjectDeletion $deletion): bool {
		$this->deleted[] = $deletion->uuid;
		unset($this->objects[$deletion->uuid]);

		return true;
	}//end deleteObject()

	/**
	 * Take the lock system's lock.
	 *
	 * @param LockRequest $request The object to lock.
	 *
	 * @return bool Always true.
	 *
	 * @throws \Throwable The configured lock failure.
	 */
	public function lockObject(LockRequest $request): bool {
		if ($this->lockFailure !== null) {
			throw $this->lockFailure;
		}

		$this->locked[] = $request->identifier;

		return true;
	}//end lockObject()

	/**
	 * Release the lock system's lock.
	 *
	 * @param UnlockRequest $request The object to unlock.
	 *
	 * @return bool Always true.
	 *
	 * @throws \Throwable The configured lock failure.
	 */
	public function unlockObject(UnlockRequest $request): bool {
		if ($this->lockFailure !== null) {
			throw $this->lockFailure;
		}

		$this->unlocked[] = $request->identifier;

		return true;
	}//end unlockObject()

	/**
	 * Build a search query: the parameters with the register and schema.
	 *
	 * @param array<string, mixed> $requestParams The search parameters.
	 * @param mixed                $register      The register.
	 * @param mixed                $schema        The schema.
	 *
	 * @return array<string, mixed> The query.
	 */
	public function buildSearchQuery(array $requestParams, mixed $register=null, mixed $schema=null): array {
		$query = $requestParams + ['@register' => $register, '@schema' => $schema];
		$this->queries[] = $query;

		return $query;
	}//end buildSearchQuery()

	/**
	 * Answer the next prepared page.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @throws \Throwable A queued failure.
	 */
	public function searchObjectsPaginated(array $query): array {
		$page = array_shift(array: $this->pages) ?? ['results' => [], 'total' => 0];
		if ($page instanceof \Throwable) {
			throw $page;
		}

		return $page;
	}//end searchObjectsPaginated()
}//end class
