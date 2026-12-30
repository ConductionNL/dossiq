<?php

/**
 * DrcLockCheck reads a document's lock and refuses an update that does not hold it.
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

use OCA\Dossiq\Controller\EioDocument;
use OCA\Dossiq\Controller\EioUpdateRun;
use OCA\Dossiq\Controller\Support\DrcLockCheck;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DrcLockCheck.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioUpdateRun::class)]
class DrcLockCheckTest extends TestCase {

	/**
	 * The EIO mapping the tests use.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '5', 'sourceSchema' => '7'];

	/**
	 * The fake store.
	 *
	 * @var DrcFakeObjectService
	 */
	private DrcFakeObjectService $store;

	/**
	 * The helper under test.
	 *
	 * @var DrcLockCheck
	 */
	private DrcLockCheck $check;

	/**
	 * Build the helper over an empty store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$this->store = new DrcFakeObjectService();
		$this->check = new DrcLockCheck(l10n: $l10n, objects: new MappedObjectCalls());
	}//end setUp()

	/**
	 * An update run with its mapping and body.
	 *
	 * @param array<string, mixed> $body    The update's body.
	 * @param bool                 $partial Whether it is a PATCH.
	 *
	 * @return EioUpdateRun
	 */
	private function updateRun(array $body, bool $partial): EioUpdateRun {
		$run = new EioUpdateRun(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: $partial);
		$run->mappingConfig = self::MAPPING;
		$run->body = $body;

		return $run;
	}//end updateRun()

	/**
	 * The lockId stored on the object is the document's lock; a locked flag reads as an entity lock.
	 *
	 * @return void
	 */
	public function testStoredLockIdReadsTheObject(): void {
		$document = new EioDocument(objectService: $this->store, mappingConfig: self::MAPPING, uuid: 'doc-1');

		$this->assertNull(actual: $this->check->storedLockId(document: $document), message: 'A missing document is not locked.');

		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => false, 'lockId' => ''];
		$this->assertNull(actual: $this->check->storedLockId(document: $document));

		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'abc'];
		$this->assertSame(expected: 'abc', actual: $this->check->storedLockId(document: $document));

		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => 'true'];
		$this->assertSame(expected: 'entity-lock', actual: $this->check->storedLockId(document: $document));
	}//end testStoredLockIdReadsTheObject()

	/**
	 * The lock system's lock id wins over the object's.
	 *
	 * @return void
	 */
	public function testStoredLockIdPrefersTheLockSystem(): void {
		$store = new class extends DrcFakeObjectService {
			/**
			 * The lock system's answer.
			 *
			 * @param string $uuid The object.
			 *
			 * @return array<string, string>
			 */
			public function getLockInfo(string $uuid): array {
				return ['lock_id' => 'from-lock-system'];
			}//end getLockInfo()
		};
		$store->objects['doc-1'] = ['id' => 'doc-1', 'lockId' => 'from-object'];

		$document = new EioDocument(objectService: $store, mappingConfig: self::MAPPING, uuid: 'doc-1');

		$this->assertSame(expected: 'from-lock-system', actual: $this->check->storedLockId(document: $document));
	}//end testStoredLockIdPrefersTheLockSystem()

	/**
	 * A lock system that fails, or knows no lock, leaves the object's own lock id to answer.
	 *
	 * @return void
	 */
	public function testAFailingOrEmptyLockSystemFallsBackToTheObject(): void {
		$store = new class extends DrcFakeObjectService {
			/**
			 * Whether the lock system throws.
			 *
			 * @var bool
			 */
			public bool $fails = true;

			/**
			 * The lock system's answer.
			 *
			 * @param string $uuid The object.
			 *
			 * @return array<string, string>
			 */
			public function getLockInfo(string $uuid): array {
				if ($this->fails === true) {
					throw new \RuntimeException('lock system down');
				}

				return ['lock_id' => ''];
			}//end getLockInfo()
		};
		$store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'from-object'];
		$document = new EioDocument(objectService: $store, mappingConfig: self::MAPPING, uuid: 'doc-1');

		$this->assertSame(expected: 'from-object', actual: $this->check->storedLockId(document: $document));

		$store->fails = false;
		$this->assertSame(expected: 'from-object', actual: $this->check->storedLockId(document: $document));
	}//end testAFailingOrEmptyLockSystemFallsBackToTheObject()

	/**
	 * An update of an unlocked document is refused (drc-009a/b).
	 *
	 * @return void
	 */
	public function testUpdateOfAnUnlockedDocumentIsRefused(): void {
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => false];

		$refusal = $this->check->updateRefusal(objectService: $this->store, run: $this->updateRun(body: ['lock' => 'x'], partial: false));

		$this->assertNotNull(actual: $refusal);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus());
		$this->assertSame(expected: 'unlocked', actual: $refusal->getData()['invalidParams'][0]['code']);
	}//end testUpdateOfAnUnlockedDocumentIsRefused()

	/**
	 * A missing lock is a required field on PUT and a missing-lock-id on PATCH (drc-009d/e).
	 *
	 * @return void
	 */
	public function testMissingLockIdIsRefusedPerMethod(): void {
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'abc'];

		$put = $this->check->updateRefusal(objectService: $this->store, run: $this->updateRun(body: [], partial: false));
		$invalid = $put->getData()['invalidParams'][0];
		$this->assertSame(expected: ['lock', 'required'], actual: [$invalid['name'], $invalid['code']]);

		$patch = $this->check->updateRefusal(objectService: $this->store, run: $this->updateRun(body: [], partial: true));
		$this->assertSame(expected: 'missing-lock-id', actual: $patch->getData()['invalidParams'][0]['code']);
	}//end testMissingLockIdIsRefusedPerMethod()

	/**
	 * A wrong lock is refused; the right one lets the update through (drc-009h/i).
	 *
	 * @return void
	 */
	public function testLockIdMustMatch(): void {
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'locked' => true, 'lockId' => 'abc'];

		$wrong = $this->check->updateRefusal(objectService: $this->store, run: $this->updateRun(body: ['lock' => 'nope'], partial: true));
		$this->assertSame(expected: 'incorrect-lock-id', actual: $wrong->getData()['invalidParams'][0]['code']);

		$this->assertNull(actual: $this->check->updateRefusal(objectService: $this->store, run: $this->updateRun(body: ['lock' => 'abc'], partial: true)));
	}//end testLockIdMustMatch()

}//end class
