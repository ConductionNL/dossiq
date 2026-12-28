<?php

/**
 * DrcDocumentLocks locks and unlocks a document, with the fallback through the object.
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
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Tests for DrcDocumentLocks.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
class DrcDocumentLocksTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The fake store.
	 *
	 * @var DrcFakeObjectService
	 */
	private DrcFakeObjectService $store;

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
	 * The helper under test.
	 *
	 * @var DrcDocumentLocks
	 */
	private DrcDocumentLocks $locks;

	/**
	 * Build the helper over a store holding one unlocked document.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->zgwService->method('loadMappingConfig')->willReturn(value: ['sourceRegister' => '5', 'sourceSchema' => '7']);

		$this->request = $this->createMock(originalClassName: IRequest::class);

		$this->store = new DrcFakeObjectService();
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'title' => 'Besluit', 'locked' => false, 'lockId' => ''];

		$this->locks = new DrcDocumentLocks(zgwService: $this->zgwService, request: $this->request, l10n: $l10n, objects: new MappedObjectCalls(), logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end setUp()

	/**
	 * A lock goes through the lock system and its generated lockId is stored on the object.
	 *
	 * @return void
	 */
	public function testLockStoresTheGeneratedLockId(): void {
		$response = $this->locks->lock(objectService: $this->store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$lockId = $response->getData()['lock'];
		$this->assertSame(expected: 32, actual: strlen(string: $lockId));
		$this->assertSame(expected: ['doc-1'], actual: $this->store->locked);
		$this->assertTrue(condition: $this->store->objects['doc-1']['locked']);
		$this->assertSame(expected: $lockId, actual: $this->store->objects['doc-1']['lockId']);
	}//end testLockStoresTheGeneratedLockId()

	/**
	 * A locked document is not locked again.
	 *
	 * @return void
	 */
	public function testLockingALockedDocumentIsRefused(): void {
		$this->store->objects['doc-1']['locked'] = true;
		$this->store->objects['doc-1']['lockId'] = 'abc';

		$response = $this->locks->lock(objectService: $this->store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Document is already locked.', actual: $response->getData()['detail']);
		$this->assertSame(expected: [], actual: $this->store->locked);
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testLockingALockedDocumentIsRefused()

	/**
	 * When the lock system fails, the lock is written into the object instead.
	 *
	 * @return void
	 */
	public function testLockFallsBackToTheObject(): void {
		$this->store->lockFailure = new RuntimeException(message: 'No user session');

		$response = $this->locks->lock(objectService: $this->store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $response->getData()['lock'], actual: $this->store->objects['doc-1']['lockId']);
		$this->assertSame(expected: 'Besluit', actual: $this->store->objects['doc-1']['title'], message: 'The fallback writes the whole object back.');
	}//end testLockFallsBackToTheObject()

	/**
	 * An unlocked document cannot be unlocked.
	 *
	 * @return void
	 */
	public function testUnlockingAnUnlockedDocumentIsRefused(): void {
		$response = $this->locks->unlock(objectService: $this->store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Document is not locked.', actual: $response->getData()['detail']);
	}//end testUnlockingAnUnlockedDocumentIsRefused()

	/**
	 * The wrong lock without the forcing scope is refused; the right one unlocks and clears the object.
	 *
	 * @return void
	 */
	public function testUnlockNeedsTheLockOrTheForcingScope(): void {
		$this->store->objects['doc-1']['locked'] = true;
		$this->store->objects['doc-1']['lockId'] = 'abc';
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(value: false);
		$this->partsOf($this->zgwService)->method('body')->willReturnOnConsecutiveCalls(['lock' => 'nope'], ['lock' => 'abc']);

		$refused = $this->locks->unlock(objectService: $this->store, uuid: 'doc-1');
		$this->assertSame(expected: 'incorrect-lock-id', actual: $refused->getData()['invalidParams'][0]['code']);
		$this->assertSame(expected: [], actual: $this->store->unlocked);

		$unlocked = $this->locks->unlock(objectService: $this->store, uuid: 'doc-1');
		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $unlocked->getStatus());
		$this->assertSame(expected: ['doc-1'], actual: $this->store->unlocked);
		$this->assertFalse(condition: $this->store->objects['doc-1']['locked']);
		$this->assertSame(expected: '', actual: $this->store->objects['doc-1']['lockId']);
	}//end testUnlockNeedsTheLockOrTheForcingScope()

	/**
	 * A consumer with geforceerd-bijwerken unlocks without the lock.
	 *
	 * @return void
	 */
	public function testForcedUnlockWithTheScope(): void {
		$this->store->objects['doc-1']['locked'] = true;
		$this->store->objects['doc-1']['lockId'] = 'abc';
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: []);
		$this->authOf($this->zgwService)->expects($this->once())->method('hasScope')
			->with($this->request, 'documenten', 'geforceerd-bijwerken')
			->willReturn(value: true);

		$response = $this->locks->unlock(objectService: $this->store, uuid: 'doc-1');

		$this->assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
	}//end testForcedUnlockWithTheScope()
}//end class
