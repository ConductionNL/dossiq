<?php

/**
 * DrcDocumentUpdate mapping, failure and content tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DrcDocumentUpdate;
use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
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
use RuntimeException;

/**
 * A resource without a mapping, a failing update, and an update that carries content.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioUpdateRun::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
class DrcDocumentUpdateCoverageTest extends TestCase {

	use StubsObjectStoreBridge;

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
	 * The document file store.
	 *
	 * @var ZgwDocumentServiceInterface&MockObject
	 */
	private ZgwDocumentServiceInterface $documents;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire a store holding one locked document.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store = new DrcFakeObjectService();
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'title' => 'old', 'locked' => true, 'lockId' => 'abc'];

		$this->documents  = $this->createMock(originalClassName: ZgwDocumentServiceInterface::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);
		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf(zgw: $this->zgwService)->method('objectService')->willReturn(value: $this->store);
	}//end setUp()

	/**
	 * The helper under test.
	 *
	 * @return DrcDocumentUpdate The helper.
	 */
	private function update(): DrcDocumentUpdate {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		return new DrcDocumentUpdate(
			zgwService: $this->zgwService,
			documents: $this->documents,
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $l10n,
			objects: new MappedObjectCalls(),
			logger: $this->logger,
			openRegister: $this->bridgeOf(zgw: $this->zgwService)
		);
	}//end update()

	/**
	 * A resource without a mapping answers the service's mapping-not-found response.
	 *
	 * @return void
	 */
	public function testAResourceWithoutAMappingIsNotFound(): void {
		$this->zgwService->method('loadMappingConfig')->with('documenten', 'gebruiksrechten')->willReturn(value: null);
		$notFound = new JSONResponse(data: ['detail' => 'no mapping'], statusCode: Http::STATUS_NOT_FOUND);
		$this->answersOf(zgw: $this->zgwService)->expects($this->once())->method('mappingNotFound')
			->with('documenten', 'gebruiksrechten')->willReturn(value: $notFound);

		self::assertSame(expected: $notFound, actual: $this->update()->update(resource: 'gebruiksrechten', uuid: 'doc-1', partial: false));
	}//end testAResourceWithoutAMappingIsNotFound()

	/**
	 * An update that throws is logged and answered 400 with its message.
	 *
	 * @return void
	 */
	public function testAFailingUpdateIsLoggedAndAnswered400(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: ['sourceRegister' => '5', 'sourceSchema' => '7']);
		$this->partsOf(zgw: $this->zgwService)->method('body')->willThrowException(new RuntimeException('body unreadable'));
		$this->logger->expects($this->once())->method('error')->with('DRC update error: body unreadable', $this->arrayHasKey(key: 'exception'));

		$response = $this->update()->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: false);

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'body unreadable'], actual: $response->getData());
		self::assertSame(expected: [], actual: $this->store->saves);
	}//end testAFailingUpdateIsLoggedAndAnswered400()

	/**
	 * An update carrying `inhoud` stores the content and stamps the size and file id on the document.
	 *
	 * @return void
	 */
	public function testContentInTheUpdateIsStoredAndStamped(): void {
		$body = ['titel' => 'new', 'lock' => 'abc', 'inhoud' => 'aGVsbG8='];
		$this->zgwService->method('loadMappingConfig')->willReturn(value: ['sourceRegister' => '5', 'sourceSchema' => '7']);
		$this->partsOf(zgw: $this->zgwService)->method('body')->willReturn(value: $body);
		$rules = $this->createMock(originalClassName: ZgwBusinessRulesServiceInterface::class);
		$rules->method('validate')->willReturn(value: ['valid' => true, 'enrichedBody' => $body]);
		$this->resourcesOf(zgw: $this->zgwService)->method('rules')->willReturn(value: $rules);
		$this->mappingOf(zgw: $this->zgwService)->method('inboundEntity')->willReturn(value: new \stdClass());
		$this->mappingOf(zgw: $this->zgwService)->method('outboundEntity')->willReturn(value: new \stdClass());
		$this->mappingOf(zgw: $this->zgwService)->method('inbound')->willReturnCallback(
			callback: static fn (array $body): array => ['title' => $body['titel'] ?? null]
		);
		$this->mappingOf(zgw: $this->zgwService)->method('outbound')->willReturnCallback(
			callback: static fn (array $objectData, ZgwOutboundMapping $outbound): array => [
				'url' => $outbound->baseUrl.'/'.$objectData['id'],
				'bestandsomvang' => $objectData['fileSize'] ?? null,
			]
		);
		$this->partsOf(zgw: $this->zgwService)->method('baseUrl')->willReturn(value: 'https://x/documenten/api/v1/enkelvoudiginformatieobjecten');

		$this->documents->expects($this->once())->method('storeBase64')->with('doc-1', 'document', 'aGVsbG8=')->willReturn(5);
		$this->documents->method('getFileId')->with('doc-1', 'document')->willReturn(42);

		$response = $this->update()->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: false);

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 5, actual: $response->getData()['bestandsomvang']);
		self::assertSame(expected: 42, actual: $this->store->objects['doc-1']['fileId']);
		self::assertSame(expected: 5, actual: $this->store->objects['doc-1']['fileSize']);
	}//end testContentInTheUpdateIsStoredAndStamped()
}//end class
