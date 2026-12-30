<?php

/**
 * DoorverbindingService coverage tests for the not-found and addressee-write paths.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DoorverbindingService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * A transfer that cannot be read stays not found, and a failing addressee write
 * surfaces as a fixed, logged message.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DoorverbindingService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CastArray::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class DoorverbindingServiceCoverageTest extends TestCase {

	/**
	 * A store refusing every RBAC read, answering unscoped reads from a queue.
	 *
	 * @param array<int, array<string, mixed>|\Throwable> $unscoped Answers to successive unscoped reads.
	 * @param \Throwable|null                             $saveFail Thrown by a save.
	 *
	 * @return object The fake.
	 */
	private function store(array $unscoped, ?\Throwable $saveFail = null): object {
		return new class($unscoped, $saveFail) {
			public array $saves = [];

			public function __construct(private array $unscoped, private ?\Throwable $saveFail) {
			}

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($_rbac === true) {
					throw new RuntimeException('Object not found');
				}

				$next = array_shift($this->unscoped);
				if ($next instanceof \Throwable || $next === null) {
					throw ($next ?? new RuntimeException('exhausted'));
				}

				return $next;
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saves[] = [$object, $options->uuid, $_rbac];
				if ($this->saveFail !== null) {
					throw $this->saveFail;
				}

				return array_merge($object, ['id' => $options->uuid]);
			}
		};
	}//end store()

	/**
	 * The service under test.
	 *
	 * @param object          $objectService The object service.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return DoorverbindingService The service.
	 */
	private function service(object $objectService, LoggerInterface $logger): DoorverbindingService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', 'dossiq'],
				['doorverbinding_schema', '', 'doorverbinding'],
			]
		);

		return new DoorverbindingService(settingsService: $settings, logger: $logger);
	}//end service()

	/**
	 * When the unscoped read fails too, the caller's own refusal is rethrown.
	 *
	 * @return void
	 */
	public function testAnUnreadableTransferStaysNotFoundForANamedCaller(): void {
		$store = $this->store(unscoped: [new RuntimeException('database gone')]);

		try {
			$this->service(objectService: $store, logger: $this->createMock(LoggerInterface::class))
				->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'bob');
			$this->fail('Expected the transfer to stay not found');
		} catch (RuntimeException $e) {
			$this->assertSame('Doorverbinding not found', $e->getMessage());
		}

		$this->assertSame([], $store->saves);
	}//end testAnUnreadableTransferStaysNotFoundForANamedCaller()

	/**
	 * An empty read counts as not found.
	 *
	 * @return void
	 */
	public function testAnEmptyRecordIsNotFound(): void {
		$store = new class {
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return [];
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Doorverbinding not found');

		$this->service(objectService: $store, logger: $this->createMock(LoggerInterface::class))
			->appendContextNotes(doorverbindingId: 'dv-1', notes: 'note', specialistUid: 'bob');
	}//end testAnEmptyRecordIsNotFound()

	/**
	 * A transfer gone between the addressee check and the write is not saved.
	 *
	 * @return void
	 */
	public function testATransferVanishingBeforeTheAddresseeWriteIsReported(): void {
		$store  = $this->store(unscoped: [['id' => 'dv-1', 'toEmployeeId' => 'bob'], new DoesNotExistException('gone')]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to update doorverbinding: Doorverbinding not found',
			['app' => 'dossiq']
		);

		try {
			$this->service(objectService: $store, logger: $logger)
				->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'bob');
			$this->fail('Expected the update to fail');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not update doorverbinding', $e->getMessage());
		}

		$this->assertSame([], $store->saves);
	}//end testATransferVanishingBeforeTheAddresseeWriteIsReported()

	/**
	 * A failing addressee save is logged with its cause and surfaces as a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingAddresseeSaveIsReported(): void {
		$record = ['id' => 'dv-1', 'uuid' => 'dv-1', 'toEmployeeId' => 'bob', 'geaccepteerd' => null];
		$store  = $this->store(unscoped: [$record, $record], saveFail: new RuntimeException('disk full'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to update doorverbinding: disk full',
			['app' => 'dossiq']
		);

		try {
			$this->service(objectService: $store, logger: $logger)
				->rejectTransfer(doorverbindingId: 'dv-1', reason: 'Busy', callerUid: 'bob');
			$this->fail('Expected the update to fail');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not update doorverbinding', $e->getMessage());
		}

		$this->assertCount(1, $store->saves);
		[$object, $uuid, $rbac] = $store->saves[0];
		$this->assertSame('dv-1', $uuid);
		$this->assertFalse($rbac);
		$this->assertArrayNotHasKey('id', $object);
		$this->assertFalse($object['geaccepteerd']);
		$this->assertSame('Busy', $object['rejectedReason']);
	}//end testAFailingAddresseeSaveIsReported()
}//end class
