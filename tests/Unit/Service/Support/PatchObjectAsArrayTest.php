<?php

/**
 * SearchesObjects::patchObjectAsArray(): both seams, and both refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/complaint-management/tasks.md#task-TASK-CM-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\SearchesObjects;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Exposes the trait's protected seam to the test.
 */
class PatchingHost {

	use SearchesObjects;

	/**
	 * Call the seam.
	 *
	 * @param object               $objectService The object service.
	 * @param array<string, mixed> $changes       The fields to write.
	 *
	 * @return array<string, mixed>|null
	 */
	public function patch(object $objectService, array $changes): ?array {
		return $this->patchObjectAsArray(
			objectService: $objectService,
			register: 'dossiq',
			schema: 'consultation',
			id: 'obj-1',
			changes: $changes
		);
	}

	/**
	 * Call the unscoped patch seam.
	 *
	 * @param object               $objectService The object service.
	 * @param array<string, mixed> $changes       The fields to write.
	 *
	 * @return array<string, mixed>|null
	 */
	public function patchUnscoped(object $objectService, array $changes): ?array {
		return $this->patchObjectAsArrayUnscoped(objectService: $objectService, target: ['dossiq', 'consultation'], id: 'obj-1', changes: $changes);
	}

	/**
	 * Call the stored-read seam.
	 *
	 * @param object $objectService The object service.
	 * @param bool   $scoped        Whether the read keeps RBAC and tenancy.
	 *
	 * @return array<string, mixed>|null
	 */
	public function stored(object $objectService, bool $scoped): ?array {
		if ($scoped === false) {
			return $this->findStoredObjectAsArrayUnscoped(objectService: $objectService, register: 'dossiq', schema: 'consultation', id: 'obj-1');
		}

		return $this->findStoredObjectAsArray(objectService: $objectService, register: 'dossiq', schema: 'consultation', id: 'obj-1');
	}
}//end class

/**
 * The PATCH seam behind every partial write in lib/.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class PatchObjectAsArrayTest extends TestCase {

	/**
	 * With patchObject() available, only the changes travel.
	 *
	 * @return void
	 */
	public function testThePatchSeamCarriesOnlyTheChanges(): void {
		$objectService = new class {
			/** @var array<string, mixed> */
			public array $call = [];

			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				$this->call = ['id' => $objectId, 'data' => $data, 'register' => $register, 'schema' => $schema];

				return ['id' => $objectId, 'status' => 'closed', 'title' => 'kept'];
			}

			public function saveObject(array $object, mixed ...$rest): array {
				$rest = LegacyObjectArgs::flatten(args: $rest);
				throw new RuntimeException('saveObject must not be used while patchObject exists');
			}
		};

		$result = (new PatchingHost())->patch(objectService: $objectService, changes: ['status' => 'closed']);

		$this->assertSame(
			['id' => 'obj-1', 'data' => ['status' => 'closed'], 'register' => 'dossiq', 'schema' => 'consultation'],
			$objectService->call
		);
		$this->assertSame('kept', $result['title']);

	}//end testThePatchSeamCarriesOnlyTheChanges()

	/**
	 * Without patchObject(), the save carries the fresh read plus the changes.
	 *
	 * @return void
	 */
	public function testTheFallbackSavesTheWholeObjectWithoutItsMetadata(): void {
		$objectService = new class {
			/** @var array<string, mixed> */
			public array $saved = [];

			/** @var string|null */
			public ?string $savedUuid = null;

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options?->register;
				$schema = $options?->schema;
				return [
					'id' => $id,
					'title' => 'Advies brandweer',
					'status' => 'open',
					'@self' => ['id' => $id, 'owner' => 'someone-else', 'folder' => 42],
				];
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saved = $object;
				$this->savedUuid = $uuid;

				return $object;
			}
		};

		(new PatchingHost())->patch(objectService: $objectService, changes: ['status' => 'closed']);

		$this->assertSame('obj-1', $objectService->savedUuid);
		$this->assertSame(['title' => 'Advies brandweer', 'status' => 'closed'], $objectService->saved);

	}//end testTheFallbackSavesTheWholeObjectWithoutItsMetadata()

	/**
	 * An object the fallback cannot read is refused, never saved blind.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectIsRefused(): void {
		$objectService = new class {
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				return null;
			}

			public function saveObject(array $object, mixed ...$rest): array {
				$rest = LegacyObjectArgs::flatten(args: $rest);
				throw new RuntimeException('nothing may be saved when the read found nothing');
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('object_not_found_for_partial_write');

		(new PatchingHost())->patch(objectService: $objectService, changes: ['status' => 'closed']);

	}//end testAnUnreadableObjectIsRefused()

	/**
	 * A service with neither seam is refused rather than handed a partial object.
	 *
	 * @return void
	 */
	public function testAServiceWithNoSeamIsRefused(): void {
		$objectService = new class {
			public function saveObject(array $object, mixed ...$rest): array {
				$rest = LegacyObjectArgs::flatten(args: $rest);
				return $object;
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('object_service_cannot_write_partially');

		(new PatchingHost())->patch(objectService: $objectService, changes: ['status' => 'closed']);

	}//end testAServiceWithNoSeamIsRefused()
	/**
	 * The unscoped patch reads past RBAC and tenancy and refuses a row that is not there,
	 * saving nothing.
	 *
	 * @return void
	 */
	public function testAnUnscopedPatchOfAMissingRowIsRefused(): void {
		$objectService = new class {
			public array $finds = [];

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$this->finds[] = [$id, $options?->register, $options?->schema, $_rbac, $_multitenancy];
				throw new \OCP\AppFramework\Db\DoesNotExistException('gone');
			}

			public function saveObject(array $object, mixed ...$rest): array {
				throw new RuntimeException('nothing may be saved when the read found nothing');
			}
		};

		try {
			(new PatchingHost())->patchUnscoped(objectService: $objectService, changes: ['status' => 'closed']);
			self::fail('a missing row must be refused');
		} catch (RuntimeException $e) {
			self::assertSame('object_not_found_for_partial_write', $e->getMessage());
		}

		self::assertSame([['obj-1', 'dossiq', 'consultation', false, false]], $objectService->finds);
	}//end testAnUnscopedPatchOfAMissingRowIsRefused()

	/**
	 * A stored read of a row that does not exist answers null, scoped or not, without a render.
	 *
	 * @return void
	 */
	public function testAStoredReadOfAMissingRowIsNull(): void {
		$objectService = new class {
			public array $finds = [];

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$this->finds[] = [$options?->render, $_rbac, $_multitenancy];
				throw new \OCP\AppFramework\Db\DoesNotExistException('gone');
			}
		};

		self::assertNull((new PatchingHost())->stored(objectService: $objectService, scoped: true));
		self::assertNull((new PatchingHost())->stored(objectService: $objectService, scoped: false));
		self::assertSame([[false, true, true], [false, false, false]], $objectService->finds);
	}//end testAStoredReadOfAMissingRowIsNull()
}//end class
