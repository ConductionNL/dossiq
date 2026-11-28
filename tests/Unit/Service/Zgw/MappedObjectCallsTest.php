<?php

/**
 * Mapped Object Calls Test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use PHPUnit\Framework\TestCase;

/**
 * An object service that records what it is asked, and refuses a lock when told to.
 */
final class RecordingMappedObjectService {
	/**
	 * Every call, in order: the method and its arguments.
	 *
	 * @var array<int, array{0: string, 1: array<int|string, mixed>}>
	 */
	public array $calls = [];

	/**
	 * Whether lockObject() answers that the object is already locked.
	 *
	 * @var bool
	 */
	public bool $alreadyLocked = false;

	public function find(string $id, ObjectFindOptions $options): array {
		$this->calls[] = ['find', [$id, $options]];
		return ['id' => $id];
	}

	public function saveObject(array $object, ObjectSaveOptions $options): array {
		$this->calls[] = ['saveObject', [$object, $options]];
		return $object + ['id' => ($options->uuid ?? 'new')];
	}

	public function deleteObject(ObjectDeletion $deletion): void {
		$this->calls[] = ['deleteObject', [$deletion]];
	}

	public function lockObject(LockRequest $request): void {
		$this->calls[] = ['lockObject', [$request]];
		if ($this->alreadyLocked === true) {
			throw new LockedException('locked');
		}
	}

	public function unlockObject(UnlockRequest $request): void {
		$this->calls[] = ['unlockObject', [$request]];
	}
}//end class

/**
 * @covers \OCA\Dossiq\Service\Zgw\MappedObjectCalls
 */
final class MappedObjectCallsTest extends TestCase {
	private const MAPPING = ['sourceRegister' => 'documenten', 'sourceSchema' => 'eio'];

	/**
	 * A find names the register and schema the mapping holds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testAFindSearchesTheMappedRegisterAndSchema(): void {
		$service = new RecordingMappedObjectService();

		$row = (new MappedObjectCalls())->find(objectService: $service, uuid: 'u-1', mapping: self::MAPPING);

		self::assertSame(['id' => 'u-1'], $row);
		[$method, [$id, $options]] = $service->calls[0];
		self::assertSame('find', $method);
		self::assertSame('u-1', $id);
		self::assertSame('documenten', $options->register);
		self::assertSame('eio', $options->schema);
	}//end testAFindSearchesTheMappedRegisterAndSchema()

	/**
	 * A save targets the mapped register and schema, over the uuid when one is given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testASaveTargetsTheMappingAndTheUuidWhenGiven(): void {
		$service = new RecordingMappedObjectService();
		$calls = new MappedObjectCalls();

		$calls->save(objectService: $service, data: ['title' => 'a'], mapping: self::MAPPING, uuid: 'u-2');
		$calls->save(objectService: $service, data: ['title' => 'b'], mapping: self::MAPPING);

		[, [$data, $over]] = $service->calls[0];
		self::assertSame(['title' => 'a'], $data);
		self::assertSame('documenten', $over->target->register);
		self::assertSame('eio', $over->target->schema);
		self::assertSame('u-2', $over->uuid);

		[, [, $new]] = $service->calls[1];
		self::assertNull($new->uuid);
	}//end testASaveTargetsTheMappingAndTheUuidWhenGiven()

	/**
	 * Delete, lock and unlock pass the uuid on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testDeleteLockAndUnlockNameTheObject(): void {
		$service = new RecordingMappedObjectService();
		$calls = new MappedObjectCalls();

		$calls->delete(objectService: $service, uuid: 'u-3');
		self::assertTrue($calls->lock(objectService: $service, uuid: 'u-3'));
		$calls->unlock(objectService: $service, uuid: 'u-3');

		self::assertSame(['deleteObject', 'lockObject', 'unlockObject'], array_column($service->calls, 0));
		self::assertSame('u-3', $service->calls[0][1][0]->uuid);
		self::assertSame('u-3', $service->calls[1][1][0]->identifier);
		self::assertSame('u-3', $service->calls[2][1][0]->identifier);
	}//end testDeleteLockAndUnlockNameTheObject()

	/**
	 * An object OpenRegister holds locked answers false, and nothing is thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function testALockOnALockedObjectAnswersFalse(): void {
		$service = new RecordingMappedObjectService();
		$service->alreadyLocked = true;

		self::assertFalse((new MappedObjectCalls())->lock(objectService: $service, uuid: 'u-4'));
	}//end testALockOnALockedObjectAnswersFalse()
}//end class
