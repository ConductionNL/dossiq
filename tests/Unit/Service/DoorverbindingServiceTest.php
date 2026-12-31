<?php

/**
 * DoorverbindingService Unit Tests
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A warm transfer is created open, answered once, only by the employee it was
 * sent to, and every failure surfaces as a fixed message.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DoorverbindingService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CastArray::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
class DoorverbindingServiceTest extends TestCase {

	/**
	 * The mocked settings service.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A fake object service holding at most one transfer.
	 *
	 * @param array<string,mixed>|null $stored The stored transfer, null when absent.
	 * @param \Throwable|null          $fail   Thrown by every write.
	 *
	 * @return object The fake.
	 */
	private function objectService(?array $stored = null, ?\Throwable $fail = null): object {
		return new class($stored, $fail) {
			/**
			 * Calls made.
			 *
			 * @var array<int,array<int,mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string,mixed>|null $stored The stored transfer.
			 * @param \Throwable|null          $fail   The write failure.
			 */
			public function __construct(private ?array $stored, private ?\Throwable $fail) {
			}

			/**
			 * Find an object.
			 *
			 * @param string $id       The id.
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 *
			 * @return array<string,mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->calls[] = ['find', $id, $register, $schema];
				if ($this->stored === null) {
					throw new RuntimeException('no such object');
				}

				return $this->stored;
			}

			/**
			 * Save an object.
			 *
			 * @param array<string,mixed> $object   The object.
			 * @param string              $register The register.
			 * @param string              $schema   The schema.
			 *
			 * @return object
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->calls[] = ['saveObject', $object, $register, $schema];
				if ($this->fail !== null) {
					throw $this->fail;
				}

				return (object) ($object + ['id' => 'dv-new']);
			}

			/**
			 * Patch an object.
			 *
			 * @param string              $objectId The id.
			 * @param array<string,mixed> $data     The changes.
			 * @param string              $register The register.
			 * @param string              $schema   The schema.
			 *
			 * @return array<string,mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				$this->calls[] = ['patchObject', $objectId, $data, $register, $schema];
				if ($this->fail !== null) {
					throw $this->fail;
				}

				return array_merge((array) $this->stored, $data);
			}
		};
	}//end objectService()

	/**
	 * The service under test.
	 *
	 * @param object|null $objectService The object service.
	 * @param string      $schema        The configured doorverbinding schema.
	 *
	 * @return DoorverbindingService The service.
	 */
	private function service(?object $objectService, string $schema = 'doorverbinding'): DoorverbindingService {
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturnMap(
			[
				['register', '', 'dossiq'],
				['doorverbinding_schema', '', $schema],
			]
		);

		return new DoorverbindingService(settingsService: $this->settings, logger: $this->logger);
	}//end service()

	/**
	 * A new transfer is saved open with trimmed ids, defaults and a start time.
	 *
	 * @return void
	 */
	public function testInitiateWarmTransferSavesAnOpenTransfer(): void {
		$objects = $this->objectService();

		$result = $this->service(objectService: $objects)->initiateWarmTransfer(
			data: ['interactionId' => ' cm-1 ', 'fromEmployeeId' => ' alice ', 'toEmployeeId' => 'bob', 'transferReason' => 'Specialist']
		);

		$this->assertSame('dv-new', $result['id']);
		[$call, $record, $register, $schema] = $objects->calls[0];
		$this->assertSame(['saveObject', 'dossiq', 'doorverbinding'], [$call, $register, $schema]);
		$this->assertSame('cm-1', $record['interactionId']);
		$this->assertSame('alice', $record['fromEmployeeId']);
		$this->assertSame('bob', $record['toEmployeeId']);
		$this->assertNull($record['toQueue']);
		$this->assertSame('Specialist', $record['transferReason']);
		$this->assertSame('', $record['contextTransfer']);
		$this->assertSame('{}', $record['contextSnapshot']);
		$this->assertNull($record['geaccepteerd']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $record['warmTransferStarted']);
	}//end testInitiateWarmTransferSavesAnOpenTransfer()

	/**
	 * A transfer needs an interaction and a sending employee.
	 *
	 * @return void
	 */
	public function testInitiateWarmTransferRequiresTheIds(): void {
		$objects = $this->objectService();

		try {
			$this->service(objectService: $objects)->initiateWarmTransfer(data: ['interactionId' => 'cm-1', 'fromEmployeeId' => '  ']);
			$this->fail('Expected the missing employee to be refused');
		} catch (RuntimeException $e) {
			$this->assertSame('contactmomentId and vanMedewerkerId are required', $e->getMessage());
		}

		$this->assertSame([], $objects->calls);
	}//end testInitiateWarmTransferRequiresTheIds()

	/**
	 * A failing save is logged and surfaces as a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingSaveSurfacesAFixedMessage(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to initiate doorverbinding: quota',
			['app' => 'dossiq']
		);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not initiate doorverbinding');

		$this->service(objectService: $this->objectService(fail: new RuntimeException('quota')))
			->initiateWarmTransfer(data: ['interactionId' => 'cm-1', 'fromEmployeeId' => 'alice']);
	}//end testAFailingSaveSurfacesAFixedMessage()

	/**
	 * The addressed employee accepts an open transfer.
	 *
	 * @return void
	 */
	public function testAcceptTransferMarksItAccepted(): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1', 'geaccepteerd' => null, 'toEmployeeId' => 'bob']);

		$result = $this->service(objectService: $objects)->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'bob');

		$this->assertTrue($result['geaccepteerd']);
		$this->assertSame(['find', 'dv-1', 'dossiq', 'doorverbinding'], $objects->calls[0]);
		$this->assertSame('patchObject', $objects->calls[1][0]);
		$this->assertSame(['geaccepteerd', 'acceptanceTime', 'contextSnapshot'], array_keys($objects->calls[1][2]));
		$this->assertSame('{}', $objects->calls[1][2]['contextSnapshot']);
	}//end testAcceptTransferMarksItAccepted()

	/**
	 * Snapshots as OpenRegister may read them back, and what the answer writes.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function snapshots(): array {
		return [
			'decoded object' => [['caseId' => 'c-1', 'note' => 'Bel terug'], '{"caseId":"c-1","note":"Bel terug"}'],
			'still a string' => ['{"caseId":"c-2"}', '{"caseId":"c-2"}'],
			'decoded empty object' => [[], '{}'],
		];
	}//end snapshots()

	/**
	 * An answer writes back the context snapshot it read, so the patch cannot re-encode it.
	 *
	 * @param mixed  $stored   The snapshot as read.
	 * @param string $expected The snapshot the answer writes.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('snapshots')]
	public function testAnAnswerKeepsTheContextSnapshot(mixed $stored, string $expected): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1', 'toEmployeeId' => 'bob', 'contextSnapshot' => $stored]);

		$this->service(objectService: $objects)->rejectTransfer(doorverbindingId: 'dv-1', reason: 'Busy', callerUid: 'bob');

		$this->assertSame($expected, $objects->calls[1][2]['contextSnapshot']);
	}//end testAnAnswerKeepsTheContextSnapshot()

	/**
	 * A store where only the owner reads a transfer with RBAC on, as OpenRegister
	 * answers for a doorverbinding the agent created.
	 *
	 * @param array<string, mixed> $stored The stored transfer.
	 *
	 * @return object
	 */
	private function ownerOnlyStore(array $stored): object {
		return new class($stored) {
			public array $calls = [];

			public function __construct(private array $stored) {
			}

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['find', $_rbac, $_multitenancy];
				if ($_rbac === true) {
					throw new RuntimeException('Object not found');
				}

				return $this->stored;
			}

			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				// OpenRegister looks a patch target up under the caller's read
				// rules whatever the flags, so the addressee's patch finds nothing.
				$this->calls[] = ['patchObject', $_rbac, $_multitenancy, $patch->data];
				throw new RuntimeException('Object not found in magic table');
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['saveObject', $_rbac, $_multitenancy, $object, $options->uuid];
				if ($_rbac === true) {
					throw new RuntimeException('Not authorized');
				}

				return array_merge($object, ['id' => $options->uuid]);
			}
		};
	}//end ownerOnlyStore()

	/**
	 * The named specialist answers a transfer they may not read: read and written past their RBAC.
	 *
	 * @return void
	 */
	public function testTheAddresseeAnswersATransferTheyMayNotRead(): void {
		$objects = $this->ownerOnlyStore(stored: ['id' => 'dv-1', 'toEmployeeId' => 'bob', 'fromEmployeeId' => 'agent']);

		$result = $this->service(objectService: $objects)->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'bob');

		$this->assertTrue($result['geaccepteerd']);
		$this->assertSame('dv-1', $result['id']);
		$this->assertSame(['find', true, true], $objects->calls[0]);
		$this->assertSame(['find', false, true], $objects->calls[1]);
		// The answer is read again and saved whole past RBAC, the stored fields kept.
		$this->assertSame(['find', false, false], $objects->calls[2]);
		$this->assertSame(['saveObject', false, true], array_slice($objects->calls[3], 0, 3));
		$this->assertSame('dv-1', $objects->calls[3][4]);
		$this->assertSame('agent', $objects->calls[3][3]['fromEmployeeId']);
		$this->assertTrue($objects->calls[3][3]['geaccepteerd']);
		$this->assertArrayNotHasKey('id', $objects->calls[3][3]);
		$this->assertSame([], array_filter($objects->calls, static fn (array $c): bool => $c[0] === 'patchObject'));

		$this->settings = $this->createMock(SettingsService::class);
		$rejected = $this->service(objectService: $this->ownerOnlyStore(stored: ['id' => 'dv-2', 'toEmployeeId' => 'bob']))
			->rejectTransfer(doorverbindingId: 'dv-2', reason: 'Bezet', callerUid: 'bob');
		$this->assertFalse($rejected['geaccepteerd']);
	}//end testTheAddresseeAnswersATransferTheyMayNotRead()

	/**
	 * Anyone but the addressee keeps "not found" for a transfer they may not read, and nothing is written.
	 *
	 * @return void
	 */
	public function testAnotherEmployeeStillFindsNoTransferTheyMayNotRead(): void {
		foreach ([['carol', ['toEmployeeId' => 'bob']], ['carol', ['toQueue' => 'kcc']], ['', ['toEmployeeId' => 'bob']]] as [$caller, $stored]) {
			$objects = $this->ownerOnlyStore(stored: $stored + ['id' => 'dv-1']);
			$this->settings = $this->createMock(SettingsService::class);
			try {
				$this->service(objectService: $objects)->acceptTransfer(doorverbindingId: 'dv-1', callerUid: $caller);
				$this->fail('Expected not found for '.$caller);
			} catch (RuntimeException $e) {
				$this->assertSame('Doorverbinding not found', $e->getMessage());
			}

			$this->assertSame([], array_filter($objects->calls, static fn (array $c): bool => in_array($c[0], ['patchObject', 'saveObject'], true)));
		}
	}//end testAnotherEmployeeStillFindsNoTransferTheyMayNotRead()

	/**
	 * An unaddressed transfer, or one answered without a caller, can be accepted by anyone.
	 *
	 * @return void
	 */
	public function testAnUnaddressedTransferCanBeAcceptedByAnyone(): void {
		$result = $this->service(objectService: $this->objectService(stored: ['id' => 'dv-1', 'toQueue' => 'kcc']))
			->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'carol');

		$this->assertTrue($result['geaccepteerd']);
	}//end testAnUnaddressedTransferCanBeAcceptedByAnyone()

	/**
	 * Another employee may not answer a transfer addressed to someone else.
	 *
	 * @return void
	 */
	public function testAnotherEmployeeCannotAccept(): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1', 'geaccepteerd' => null, 'toEmployeeId' => 'bob']);

		try {
			$this->service(objectService: $objects)->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'mallory');
			$this->fail('Expected another employee to be refused');
		} catch (RuntimeException $e) {
			$this->assertSame('Not authorized to answer this doorverbinding', $e->getMessage());
		}

		$this->assertCount(1, $objects->calls);
	}//end testAnotherEmployeeCannotAccept()

	/**
	 * An answered transfer cannot be accepted or rejected again.
	 *
	 * @return void
	 */
	public function testAnAnsweredTransferCannotBeAnsweredAgain(): void {
		$service = $this->service(objectService: $this->objectService(stored: ['id' => 'dv-1', 'geaccepteerd' => false]));

		foreach ([fn () => $service->acceptTransfer(doorverbindingId: 'dv-1'), fn () => $service->rejectTransfer(doorverbindingId: 'dv-1', reason: 'busy')] as $answer) {
			try {
				$answer();
				$this->fail('Expected an answered transfer to be refused');
			} catch (RuntimeException $e) {
				$this->assertSame('Doorverbinding already answered', $e->getMessage());
			}
		}
	}//end testAnAnsweredTransferCannotBeAnsweredAgain()

	/**
	 * A rejection stores the trimmed reason.
	 *
	 * @return void
	 */
	public function testRejectTransferStoresTheReason(): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1', 'toEmployeeId' => 'bob']);

		$result = $this->service(objectService: $objects)->rejectTransfer(doorverbindingId: 'dv-1', reason: '  In a meeting ', callerUid: 'bob');

		$this->assertFalse($result['geaccepteerd']);
		$this->assertSame(['geaccepteerd' => false, 'rejectedReason' => 'In a meeting', 'contextSnapshot' => '{}'], $objects->calls[1][2]);
	}//end testRejectTransferStoresTheReason()

	/**
	 * A rejection needs a reason and is refused before anything is read.
	 *
	 * @return void
	 */
	public function testRejectTransferRequiresAReason(): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1']);

		try {
			$this->service(objectService: $objects)->rejectTransfer(doorverbindingId: 'dv-1', reason: '   ');
			$this->fail('Expected a blank reason to be refused');
		} catch (RuntimeException $e) {
			$this->assertSame('Rejection reason is required', $e->getMessage());
		}

		$this->assertSame([], $objects->calls);
	}//end testRejectTransferRequiresAReason()

	/**
	 * Another employee may not reject a transfer addressed to someone else.
	 *
	 * @return void
	 */
	public function testAnotherEmployeeCannotReject(): void {
		$this->expectExceptionMessage('Not authorized to answer this doorverbinding');

		$this->service(objectService: $this->objectService(stored: ['id' => 'dv-1', 'toEmployeeId' => 'bob']))
			->rejectTransfer(doorverbindingId: 'dv-1', reason: 'busy', callerUid: 'mallory');
	}//end testAnotherEmployeeCannotReject()

	/**
	 * Context notes are appended on a new line, stamped with time and specialist.
	 *
	 * @return void
	 */
	public function testAppendContextNotesAppendsAStampedLine(): void {
		$objects = $this->objectService(stored: ['id' => 'dv-1', 'contextTransfer' => 'Caller asked about permit']);

		$result = $this->service(objectService: $objects)->appendContextNotes(doorverbindingId: 'dv-1', notes: '  Needs a callback ', specialistUid: 'bob');

		$this->assertMatchesRegularExpression(
			'/^Caller asked about permit\n\[\d{4}-\d{2}-\d{2}T[^ ]+ bob\] Needs a callback$/',
			$result['contextTransfer']
		);
	}//end testAppendContextNotesAppendsAStampedLine()

	/**
	 * The first context note is the whole context.
	 *
	 * @return void
	 */
	public function testTheFirstContextNoteStandsAlone(): void {
		$result = $this->service(objectService: $this->objectService(stored: ['id' => 'dv-1']))
			->appendContextNotes(doorverbindingId: 'dv-1', notes: 'First', specialistUid: 'bob');

		$this->assertMatchesRegularExpression('/^\[[^ ]+ bob\] First$/', $result['contextTransfer']);
	}//end testTheFirstContextNoteStandsAlone()

	/**
	 * A transfer the store does not hold is reported as not found.
	 *
	 * @return void
	 */
	public function testAMissingTransferIsNotFound(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Doorverbinding not found');

		$this->service(objectService: $this->objectService())->acceptTransfer(doorverbindingId: 'dv-9');
	}//end testAMissingTransferIsNotFound()

	/**
	 * A failing update is logged and surfaces as a fixed message.
	 *
	 * @return void
	 */
	public function testAFailingUpdateSurfacesAFixedMessage(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to update doorverbinding: conflict',
			['app' => 'dossiq']
		);
		$this->expectExceptionMessage('Could not update doorverbinding');

		$this->service(objectService: $this->objectService(stored: ['id' => 'dv-1'], fail: new RuntimeException('conflict')))
			->appendContextNotes(doorverbindingId: 'dv-1', notes: 'x', specialistUid: 'bob');
	}//end testAFailingUpdateSurfacesAFixedMessage()

	/**
	 * Without OpenRegister, or without a configured schema, nothing is attempted.
	 *
	 * @return void
	 */
	public function testAnUnavailableStoreIsReported(): void {
		try {
			$this->service(objectService: null)->acceptTransfer(doorverbindingId: 'dv-1');
			$this->fail('Expected a missing OpenRegister to be reported');
		} catch (RuntimeException $e) {
			$this->assertSame('OpenRegister is not available', $e->getMessage());
		}
	}//end testAnUnavailableStoreIsReported()

	/**
	 * Without a configured schema the transfer cannot be stored.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaIsReported(): void {
		$this->expectExceptionMessage('Doorverbinding schema is not configured');

		$this->service(objectService: $this->objectService(), schema: '')
			->initiateWarmTransfer(data: ['interactionId' => 'cm-1', 'fromEmployeeId' => 'alice']);
	}//end testAnUnconfiguredSchemaIsReported()
	/**
	 * A transfer answered before the field was named `geaccepteerd` still counts as answered.
	 *
	 * @return void
	 */
	public function testARowAnsweredUnderTheOldFieldCannotBeAnsweredAgain(): void {
		$service = $this->service(objectService: $this->objectService(stored: ['id' => 'dv-1', 'accepted' => true]));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Doorverbinding already answered');
		$service->acceptTransfer(doorverbindingId: 'dv-1', callerUid: 'bob');
	}//end testARowAnsweredUnderTheOldFieldCannotBeAnsweredAgain()
}//end class
