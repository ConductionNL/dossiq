<?php

/**
 * Own coverage of DrcDocumentRemoval: the refusal, the cleanup and the file read that decides it
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DocumentReferenceRules;
use OCA\Dossiq\Controller\Support\DrcDocumentRemoval;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A document delete: refused while relations point at it, and cleaned up after it went.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
final class DrcDocumentRemovalCoverageTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * A mapping in a searchable register and schema.
	 *
	 * @var array<string, mixed>
	 */
	private const MAPPING = ['sourceRegister' => '4', 'sourceSchema' => '7'];

	/**
	 * The ZGW service mock.
	 *
	 * @var ZgwService&MockObject
	 */
	private ZgwService&MockObject $zgw;

	/**
	 * The document file store mock.
	 *
	 * @var ZgwDocumentService&MockObject
	 */
	private ZgwDocumentService&MockObject $documents;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->zgw = $this->createMock(ZgwService::class);
		$this->documents = $this->createMock(ZgwDocumentService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A document an ObjectInformatieObject still points at is refused with 400, and nothing is deleted.
	 *
	 * @return void
	 */
	public function testADocumentWithRelationsIsRefusedAndNotDeleted(): void {
		$this->mappings(eioMapped: false, oioMapped: true);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($this->store(relations: [['id' => 'oio-1']]));
		$this->resourcesOf($this->zgw)->expects($this->never())->method('destroy');
		$this->documents->expects($this->never())->method('deleteFiles');

		$response = $this->removal()->destroyEio(uuid: 'doc-1');

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: 'pending-relations', actual: $response->getData()['invalidParams'][0]['code']);
	}//end testADocumentWithRelationsIsRefusedAndNotDeleted()

	/**
	 * A readable document that was deleted has its stored files deleted.
	 *
	 * @return void
	 */
	public function testADeletedReadableDocumentLosesItsFiles(): void {
		$this->mappings(eioMapped: true, oioMapped: false);
		$store = $this->store(relations: []);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($store);
		$this->resourcesOf($this->zgw)->expects($this->once())->method('destroy')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'enkelvoudiginformatieobjecten' && $r->uuid === 'doc-1'), null, null, true)
			->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->documents->expects($this->once())->method('deleteFiles')->with('doc-1');
		$this->logger->expects($this->never())->method('warning');

		$response = $this->removal()->destroyEio(uuid: 'doc-1');

		self::assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		self::assertSame(expected: ['doc-1'], actual: $store->found);
	}//end testADeletedReadableDocumentLosesItsFiles()

	/**
	 * A file cleanup that fails is logged as a warning, and the delete still answers 204.
	 *
	 * @return void
	 */
	public function testAFailedFileCleanupIsLoggedNotRaised(): void {
		$this->mappings(eioMapped: true, oioMapped: false);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($this->store(relations: []));
		$this->resourcesOf($this->zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$failure = new \RuntimeException('disk gone');
		$this->documents->method('deleteFiles')->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC file cleanup failed: disk gone', ['exception' => $failure]);

		self::assertSame(expected: Http::STATUS_NO_CONTENT, actual: $this->removal()->destroyEio(uuid: 'doc-1')->getStatus());
	}//end testAFailedFileCleanupIsLoggedNotRaised()

	/**
	 * A document that could not be read before the delete has no files cleaned up.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentHasNoFilesCleanedUp(): void {
		$this->mappings(eioMapped: true, oioMapped: false);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($this->store(relations: [], findFails: true));
		$this->resourcesOf($this->zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->documents->expects($this->never())->method('deleteFiles');

		self::assertSame(expected: Http::STATUS_NO_CONTENT, actual: $this->removal()->destroyEio(uuid: 'doc-1')->getStatus());
	}//end testAnUnreadableDocumentHasNoFilesCleanedUp()

	/**
	 * Without a document mapping the document counts as unreadable and no files are cleaned up.
	 *
	 * @return void
	 */
	public function testAnUnmappedDocumentHasNoFilesCleanedUp(): void {
		$this->mappings(eioMapped: false, oioMapped: false);
		$store = $this->store(relations: []);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($store);
		$this->resourcesOf($this->zgw)->method('destroy')->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));
		$this->documents->expects($this->never())->method('deleteFiles');

		self::assertSame(expected: Http::STATUS_NO_CONTENT, actual: $this->removal()->destroyEio(uuid: 'doc-1')->getStatus());
		self::assertSame(expected: [], actual: $store->found);
	}//end testAnUnmappedDocumentHasNoFilesCleanedUp()

	/**
	 * Deleting a document's last usage right clears the document's usage rights indication.
	 *
	 * @return void
	 */
	public function testDeletingTheLastUsageRightClearsTheIndication(): void {
		$docUuid = '11111111-2222-3333-4444-555555555555';
		$this->mappings(eioMapped: true, oioMapped: false, grMapped: true);
		$store = $this->store(relations: [], row: ['id' => 'gr-1', 'informatieobject' => 'https://x.test/documenten/' . $docUuid]);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($store);
		$this->resourcesOf($this->zgw)->expects($this->once())->method('destroy')
			->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'documenten' && $r->resource === 'gebruiksrechten' && $r->uuid === 'gr-1'), null, null, true)
			->willReturn(new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT));

		$response = $this->removal()->destroyGebruiksrecht(uuid: 'gr-1');

		self::assertSame(expected: Http::STATUS_NO_CONTENT, actual: $response->getStatus());
		self::assertSame(expected: ['document' => $docUuid, '_limit' => 1], actual: $store->queries[0]);
		self::assertCount(expectedCount: 1, haystack: $store->saved);
		self::assertNull(actual: $store->saved[0]['usageRightsIndication']);
	}//end testDeletingTheLastUsageRightClearsTheIndication()

	/**
	 * Answer the mappings: the document's and the OIO relation's as asked, none for the rest.
	 *
	 * @param bool $eioMapped Whether the document schema is mapped.
	 * @param bool $oioMapped Whether the OIO schema is mapped.
	 * @param bool $grMapped  Whether the gebruiksrechten schema is mapped.
	 *
	 * @return void
	 */
	private function mappings(bool $eioMapped, bool $oioMapped, bool $grMapped=false): void {
		$this->zgw->method('loadMappingConfig')->willReturnCallback(
			static function (string $api, string $resource) use ($eioMapped, $oioMapped, $grMapped): ?array {
				if ($resource === 'enkelvoudiginformatieobjecten') {
					return $eioMapped === true ? self::MAPPING : null;
				}

				if ($resource === 'gebruiksrechten') {
					return $grMapped === true ? self::MAPPING : null;
				}

				if ($resource === 'objectinformatieobjecten') {
					return $oioMapped === true ? self::MAPPING : null;
				}

				return null;
			}
		);
	}//end mappings()

	/**
	 * A fake object service answering the relation search and the document read.
	 *
	 * @param array $relations The rows every relation search answers.
	 * @param bool  $findFails Whether reading the document throws.
	 * @param array $row       The row a read answers, else one with the uuid as id.
	 *
	 * @return object
	 */
	private function store(array $relations, bool $findFails=false, array $row=[]): object {
		return new class($relations, $findFails, $row) {
			/**
			 * The uuids read.
			 *
			 * @var array<int, string>
			 */
			public array $found = [];

			/**
			 * The search queries built.
			 *
			 * @var array<int, array>
			 */
			public array $queries = [];

			/**
			 * The objects saved.
			 *
			 * @var array<int, array>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param array $relations The rows every search answers.
			 * @param bool  $findFails Whether a read throws.
			 * @param array $row       The row a read answers.
			 */
			public function __construct(private array $relations, private bool $findFails, private array $row) {
			}

			/**
			 * Read one object.
			 *
			 * @param string $uuid    The uuid.
			 * @param mixed  $options The find options.
			 *
			 * @return array
			 */
			public function find(string $uuid, mixed $options=null): array {
				if ($this->findFails === true) {
					throw new \RuntimeException('not found');
				}

				$this->found[] = $uuid;
				return $this->row === [] ? ['id' => $uuid] : $this->row;
			}

			/**
			 * Build a query.
			 *
			 * @param array $requestParams The params.
			 * @param mixed $register      The register.
			 * @param mixed $schema        The schema.
			 *
			 * @return array
			 */
			public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array {
				$this->queries[] = $requestParams;
				return $requestParams;
			}

			/**
			 * Save an object.
			 *
			 * @param array $object  The data.
			 * @param mixed $options The save options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, mixed $options=null): array {
				$this->saved[] = $object;
				return $object;
			}

			/**
			 * Search.
			 *
			 * @param array $query The query.
			 *
			 * @return array
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => $this->relations, 'total' => count($this->relations)];
			}
		};
	}//end store()

	/**
	 * The removal over the mocks, with real reference rules.
	 *
	 * @return DrcDocumentRemoval
	 */
	private function removal(): DrcDocumentRemoval {
		$objects = new MappedObjectCalls();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new DrcDocumentRemoval(
			zgwService: $this->zgw,
			documents: $this->documents,
			request: $this->createMock(IRequest::class),
			referenceRules: new DocumentReferenceRules(
				zgwService: $this->zgw,
				l10n: $l10n,
				objects: $objects,
				logger: $this->logger,
				openRegister: $this->bridgeOf($this->zgw)
			),
			objects: $objects,
			logger: $this->logger,
			openRegister: $this->bridgeOf($this->zgw)
		);
	}//end removal()
}//end class
