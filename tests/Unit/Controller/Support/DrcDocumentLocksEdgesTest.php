<?php

/**
 * DrcDocumentLocks at its edges: no mapping, a lock system that refuses or fails, and fallbacks that fail.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DrcDocumentLocks;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge tests for DrcDocumentLocks.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
class DrcDocumentLocksEdgesTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The EIO mapping the service answers.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '5', 'sourceSchema' => '7'];

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgwService;

	/**
	 * The request the unlock reads.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Where failures are written.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The helper under test.
	 *
	 * @var DrcDocumentLocks
	 */
	private DrcDocumentLocks $locks;

	/**
	 * Build the helper; each test decides what the mapping lookup answers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->request    = $this->createMock(originalClassName: IRequest::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);

		$this->locks = new DrcDocumentLocks(zgwService: $this->zgwService, request: $this->request, l10n: $l10n, objects: new MappedObjectCalls(), logger: $this->logger);
	}//end setUp()

	/**
	 * A store whose saves and finds can be made to fail, and that may carry a lock system.
	 *
	 * @return DrcFakeObjectService
	 */
	private function failingStore(): DrcFakeObjectService {
		return new class extends DrcFakeObjectService {

			/**
			 * What saveObject() throws, if anything.
			 *
			 * @var \Throwable|null
			 */
			public ?\Throwable $saveFailure = null;

			/**
			 * What find() throws, if anything.
			 *
			 * @var \Throwable|null
			 */
			public ?\Throwable $findFailure = null;

			/**
			 * Find an object, or throw the configured failure.
			 *
			 * @param int|string             $id      The uuid.
			 * @param ObjectFindOptions|null $options Where to look.
			 *
			 * @return array<string, mixed> The stored object.
			 */
			public function find(int|string $id='', ?ObjectFindOptions $options=null): array {
				if ($this->findFailure !== null) {
					throw $this->findFailure;
				}

				return parent::find(id: $id, options: $options);
			}//end find()

			/**
			 * Save an object, or throw the configured failure.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options Where and under which uuid.
			 *
			 * @return array<string, mixed> The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): array {
				if ($this->saveFailure !== null) {
					throw $this->saveFailure;
				}

				return parent::saveObject(object: $object, options: $options);
			}//end saveObject()
		};
	}//end failingStore()

	/**
	 * A store with OpenRegister's lock system answering the given lock id.
	 *
	 * @param string $lockId The lock id getLockInfo() reports.
	 *
	 * @return DrcFakeObjectService
	 */
	private function lockSystemStore(string $lockId): DrcFakeObjectService {
		$store = new class extends DrcFakeObjectService {

			/**
			 * The lock id the lock system reports.
			 *
			 * @var string
			 */
			public string $lockInfoId = '';

			/**
			 * The lock system's view of an object.
			 *
			 * @param string $uuid The object.
			 *
			 * @return array<string, string> The lock info.
			 */
			public function getLockInfo(string $uuid): array {
				return ['lock_id' => $this->lockInfoId];
			}//end getLockInfo()
		};
		$store->lockInfoId = $lockId;

		return $store;
	}//end lockSystemStore()

	/**
	 * Without a mapping there is no stored lock to check; a failing lock system then answers its own message.
	 *
	 * @return void
	 */
	public function testLockWithoutMappingAnswersTheLockSystemFailure(): void {
		$this->zgwService->expects($this->exactly(2))->method('loadMappingConfig')
			->with('documenten', 'enkelvoudiginformatieobjecten')
			->willReturn(value: null);
		$store = new DrcFakeObjectService();
		$store->lockFailure = new RuntimeException(message: 'No user session');

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'No user session'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testLockWithoutMappingAnswersTheLockSystemFailure()

	/**
	 * Without a mapping a successful lock answers its lockId and writes nothing to the object.
	 *
	 * @return void
	 */
	public function testLockWithoutMappingLocksButStoresNothing(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: null);
		$store = new DrcFakeObjectService();

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{32}$/', string: $response->getData()['lock']);
		$this->assertSame(expected: ['doc-1'], actual: $store->locked);
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testLockWithoutMappingLocksButStoresNothing()

	/**
	 * When OpenRegister answers that the object is already locked, the lock is refused and nothing is written.
	 *
	 * @return void
	 */
	public function testLockRefusedByTheLockSystem(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = new DrcFakeObjectService();
		$store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => false, 'lockId' => ''];
		$store->lockFailure      = new LockedException('locked');

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Document is already locked.'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testLockRefusedByTheLockSystem()

	/**
	 * The lock system's own lock id counts as a lock: a second lock is refused.
	 *
	 * @return void
	 */
	public function testLockRefusedWhenTheLockSystemHoldsALock(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->lockSystemStore(lockId: 'held');

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $store->locked);
	}//end testLockRefusedWhenTheLockSystemHoldsALock()

	/**
	 * A lock that succeeds but cannot write its lockId to the object still answers the lock, with a warning.
	 *
	 * @return void
	 */
	public function testLockWarnsWhenTheLockIdCannotBeStored(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = new DrcFakeObjectService();

		$this->logger->expects($this->once())->method('warning')
			->with('DRC: Failed to store lockId in data blob: Not found: doc-1');
		$this->logger->expects($this->never())->method('error');

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 32, actual: strlen(string: $response->getData()['lock']));
		$this->assertSame(expected: ['doc-1'], actual: $store->locked);
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testLockWarnsWhenTheLockIdCannotBeStored()

	/**
	 * The lock written after the lock system's lock drops the keys a save must not carry.
	 *
	 * @return void
	 */
	public function testLockStoresTheLockIdWithoutTheReadOnlyKeys(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = new DrcFakeObjectService();
		$store->objects['doc-1'] = ['id' => 'doc-1', '@self' => ['id' => 'doc-1'], 'organisation' => 'org', 'title' => 'Besluit', 'locked' => false, 'lockId' => ''];

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(
			expected: ['title' => 'Besluit', 'locked' => true, 'lockId' => $response->getData()['lock']],
			actual: $store->saves[0]['object']
		);
		$this->assertSame(expected: 'doc-1', actual: $store->saves[0]['options']->uuid);
	}//end testLockStoresTheLockIdWithoutTheReadOnlyKeys()

	/**
	 * The fallback lock writes the lock into the object without its read-only keys.
	 *
	 * @return void
	 */
	public function testLockFallbackWritesTheWholeObjectWithoutReadOnlyKeys(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = new DrcFakeObjectService();
		$store->objects['doc-1'] = ['id' => 'doc-1', '@self' => ['id' => 'doc-1'], 'organisation' => 'org', 'title' => 'Besluit'];
		$store->lockFailure      = new RuntimeException(message: 'No user session');

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(
			expected: ['title' => 'Besluit', 'locked' => true, 'lockId' => $response->getData()['lock']],
			actual: $store->saves[0]['object']
		);
		$this->assertSame(expected: 'doc-1', actual: $store->saves[0]['options']->uuid);
	}//end testLockFallbackWritesTheWholeObjectWithoutReadOnlyKeys()

	/**
	 * A fallback lock whose save fails is logged and answered as a 400 with the save's message.
	 *
	 * @return void
	 */
	public function testLockFallbackFailureIsLoggedAndRefused(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->failingStore();
		$store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => false, 'lockId' => ''];
		$store->lockFailure      = new RuntimeException(message: 'No user session');
		$saveFailure             = new RuntimeException(message: 'Disk full');
		$store->saveFailure      = $saveFailure;

		$this->logger->expects($this->once())->method('error')
			->with('DRC lock fallback error: Disk full', ['exception' => $saveFailure]);

		$response = $this->locks->lock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Disk full'], actual: $response->getData());
	}//end testLockFallbackFailureIsLoggedAndRefused()

	/**
	 * Without a mapping nothing is known to be locked, so an unlock is refused without asking the lock system.
	 *
	 * @return void
	 */
	public function testUnlockWithoutMappingIsRefused(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: null);
		$store = $this->lockSystemStore(lockId: 'held');

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Document is not locked.'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $store->unlocked);
	}//end testUnlockWithoutMappingIsRefused()

	/**
	 * An empty lock without the forcing scope gets the scope refusal, not the mismatch refusal.
	 *
	 * @return void
	 */
	public function testUnlockWithoutALockOrScopeIsRefused(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->lockSystemStore(lockId: 'held');
		$this->partsOf($this->zgwService)->expects($this->once())->method('body')->with($this->request)->willReturn(value: []);
		$this->authOf($this->zgwService)->expects($this->once())->method('hasScope')
			->with($this->request, 'documenten', 'geforceerd-bijwerken')
			->willReturn(value: false);

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$detail = 'Forced unlocking is not allowed without the correct scope.';
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'detail' => $detail,
				'invalidParams' => [['name' => 'nonFieldErrors', 'code' => 'incorrect-lock-id', 'reason' => $detail]],
			],
			actual: $response->getData()
		);
		$this->assertSame(expected: [], actual: $store->unlocked);
	}//end testUnlockWithoutALockOrScopeIsRefused()

	/**
	 * A wrong lock without the forcing scope gets the mismatch refusal.
	 *
	 * @return void
	 */
	public function testUnlockWithTheWrongLockIsRefused(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->lockSystemStore(lockId: 'held');
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'other']);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(value: false);

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: 'Lock ID does not match and forced unlocking is not allowed.', actual: $response->getData()['detail']);
		$this->assertSame(expected: 'Lock ID does not match and forced unlocking is not allowed.', actual: $response->getData()['invalidParams'][0]['reason']);
	}//end testUnlockWithTheWrongLockIsRefused()

	/**
	 * The matching lock unlocks without asking for the forcing scope.
	 *
	 * @return void
	 */
	public function testUnlockWithTheMatchingLockSkipsTheScopeCheck(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->lockSystemStore(lockId: 'held');
		$store->objects['doc-1'] = ['id' => 'doc-1', 'organisation' => 'org', 'title' => 'Besluit', 'locked' => true, 'lockId' => 'held'];
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'held']);
		$this->authOf($this->zgwService)->expects($this->never())->method('hasScope');

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $response->getData());
		$this->assertSame(expected: ['doc-1'], actual: $store->unlocked);
		$this->assertSame(expected: ['title' => 'Besluit', 'locked' => false, 'lockId' => ''], actual: $store->saves[0]['object']);
	}//end testUnlockWithTheMatchingLockSkipsTheScopeCheck()

	/**
	 * An unlock whose lockId cannot be cleared from the object still answers 204, with a warning.
	 *
	 * @return void
	 */
	public function testUnlockWarnsWhenTheLockIdCannotBeCleared(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->lockSystemStore(lockId: 'held');
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'held']);

		$this->logger->expects($this->once())->method('warning')
			->with('DRC: Failed to clear lockId in data blob: Not found: doc-1');

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		$this->assertSame(expected: ['doc-1'], actual: $store->unlocked);
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testUnlockWarnsWhenTheLockIdCannotBeCleared()

	/**
	 * When the lock system fails the unlock and the mapping has gone, the original failure is answered.
	 *
	 * @return void
	 */
	public function testUnlockFallbackWithoutMappingAnswersTheOriginalFailure(): void {
		$this->zgwService->expects($this->exactly(2))->method('loadMappingConfig')
			->willReturnOnConsecutiveCalls(self::MAPPING, null);
		$store = new DrcFakeObjectService();
		$store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'abc'];
		$store->lockFailure      = new RuntimeException(message: 'No user session');
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'abc']);

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'No user session'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $store->saves);
	}//end testUnlockFallbackWithoutMappingAnswersTheOriginalFailure()

	/**
	 * The fallback unlock clears the lock in the object and drops read-only keys and null values.
	 *
	 * @return void
	 */
	public function testUnlockFallbackClearsTheLockInTheObject(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = new DrcFakeObjectService();
		$store->objects['doc-1'] = [
			'id' => 'doc-1',
			'@self' => ['id' => 'doc-1'],
			'organisation' => 'org',
			'title' => 'Besluit',
			'description' => null,
			'locked' => true,
			'lockId' => 'abc',
		];
		$store->lockFailure      = new RuntimeException(message: 'No user session');
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'abc']);
		$this->logger->expects($this->never())->method('error');

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $response->getData());
		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(expected: ['title' => 'Besluit', 'locked' => false, 'lockId' => ''], actual: $store->saves[0]['object']);
		$this->assertSame(expected: 'doc-1', actual: $store->saves[0]['options']->uuid);
	}//end testUnlockFallbackClearsTheLockInTheObject()

	/**
	 * A fallback unlock that cannot read the object is logged and answered as a 400.
	 *
	 * @return void
	 */
	public function testUnlockFallbackFailureIsLoggedAndRefused(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$store = $this->failingStore();
		$store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'abc'];
		$store->lockFailure      = new RuntimeException(message: 'No user session');
		$saveFailure             = new RuntimeException(message: 'Disk full');
		$store->saveFailure      = $saveFailure;
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['lock' => 'abc']);

		$this->logger->expects($this->once())->method('error')
			->with('DRC unlock fallback error: Disk full', ['exception' => $saveFailure]);

		$response = $this->locks->unlock(objectService: $store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Disk full'], actual: $response->getData());
	}//end testUnlockFallbackFailureIsLoggedAndRefused()
}//end class
