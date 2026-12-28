<?php

/**
 * DrcDocumentDownload answers a document's stored file, or the 404 that says what is missing.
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

use OCA\Dossiq\Controller\Support\DrcDocumentDownload;
use OCA\Dossiq\Http\RangeStreamResponse;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DrcDocumentDownload.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentDownload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Http\RangeStreamResponse::class)]
class DrcDocumentDownloadEdgesTest extends TestCase {

	/**
	 * The EIO mapping.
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
	 * The document file store.
	 *
	 * @var ZgwDocumentServiceInterface&MockObject
	 */
	private ZgwDocumentServiceInterface $documents;

	/**
	 * The mapping lookup.
	 *
	 * @var ZgwMappingServiceInterface&MockObject
	 */
	private ZgwMappingServiceInterface $mappings;

	/**
	 * Where failures are written.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The helper under test.
	 *
	 * @var DrcDocumentDownload
	 */
	private DrcDocumentDownload $download;

	/**
	 * Build the helper over the fake store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store     = new DrcFakeObjectService();
		$this->documents = $this->createMock(originalClassName: ZgwDocumentServiceInterface::class);
		$this->mappings  = $this->createMock(originalClassName: ZgwMappingServiceInterface::class);
		$this->logger    = $this->createMock(originalClassName: LoggerInterface::class);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$openRegister = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$openRegister->method('objectService')->willReturn(value: $this->store);

		$this->download = new DrcDocumentDownload(
			zgwService: $this->createMock(originalClassName: ZgwServiceInterface::class),
			documents: $this->documents,
			l10n: $l10n,
			objects: new MappedObjectCalls(),
			mappings: $this->mappings,
			logger: $this->logger,
			openRegister: $openRegister
		);
	}//end setUp()

	/**
	 * Without a document mapping the download is a 404 that says so, and no file is touched.
	 *
	 * @return void
	 */
	public function testMissingMappingIsNotFound(): void {
		$this->mappings->expects($this->once())->method('getMapping')->with('enkelvoudiginformatieobject')->willReturn(value: null);
		$this->documents->expects($this->never())->method('fileExists');

		$response = $this->download->download(uuid: 'doc-1');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Document mapping not configured'], actual: $response->getData());
	}//end testMissingMappingIsNotFound()

	/**
	 * The stored file is answered under the document's file name and format.
	 *
	 * @return void
	 */
	public function testStoredFileIsAnsweredWithItsNameAndFormat(): void {
		$this->mappings->method('getMapping')->willReturn(value: self::MAPPING);
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'fileName' => 'besluit.pdf', 'format' => 'application/pdf'];
		$this->documents->expects($this->once())->method('fileExists')->with('doc-1', 'besluit.pdf')->willReturn(value: true);
		$this->documents->expects($this->once())->method('getContent')->with('doc-1', 'besluit.pdf')->willReturn(value: '%PDF-1.7');

		$response = $this->download->download(uuid: 'doc-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '%PDF-1.7', actual: $response->render());
		$this->assertSame(expected: 'application/pdf', actual: $response->getHeaders()['Content-Type']);
		$this->assertSame(expected: 'attachment; filename=besluit.pdf', actual: $response->getHeaders()['Content-Disposition']);
	}//end testStoredFileIsAnsweredWithItsNameAndFormat()

	/**
	 * A ZGW client's Range request gets the requested slice as 206 (REQ-ZAK-009a).
	 *
	 * @return void
	 */
	public function testRangeRequestIsAnsweredWithTheSlice(): void {
		$this->mappings->method('getMapping')->willReturn(value: self::MAPPING);
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'fileName' => 'besluit.pdf', 'format' => 'application/pdf'];
		$this->documents->method('fileExists')->willReturn(value: true);
		$this->documents->method('getContent')->willReturn(value: '0123456789');

		$response = $this->download->download(uuid: 'doc-1', rangeHeader: 'bytes=2-5');

		$this->assertInstanceOf(expected: RangeStreamResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_PARTIAL_CONTENT, actual: $response->getStatus());
		$this->assertSame(expected: '2345', actual: $response->render());
		$this->assertSame(expected: 'bytes 2-5/10', actual: $response->getHeaders()['Content-Range']);
	}//end testRangeRequestIsAnsweredWithTheSlice()

	/**
	 * A document without a file name or format is answered as 'document', an octet stream.
	 *
	 * @return void
	 */
	public function testDefaultsForNameAndFormat(): void {
		$this->mappings->method('getMapping')->willReturn(value: self::MAPPING);
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'fileName' => ''];
		$this->documents->method('fileExists')->with('doc-1', 'document')->willReturn(value: true);
		$this->documents->method('getContent')->with('doc-1', 'document')->willReturn(value: 'bytes');

		$response = $this->download->download(uuid: 'doc-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'application/octet-stream', actual: $response->getHeaders()['Content-Type']);
		$this->assertSame(expected: 'attachment; filename=document', actual: $response->getHeaders()['Content-Disposition']);
	}//end testDefaultsForNameAndFormat()

	/**
	 * A document whose file is missing is a 404 saying the file was not found; its content is never read.
	 *
	 * @return void
	 */
	public function testMissingFileIsNotFound(): void {
		$this->mappings->method('getMapping')->willReturn(value: self::MAPPING);
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'fileName' => 'besluit.pdf'];
		$this->documents->method('fileExists')->willReturn(value: false);
		$this->documents->expects($this->never())->method('getContent');

		$response = $this->download->download(uuid: 'doc-1');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'File not found.'], actual: $response->getData());
	}//end testMissingFileIsNotFound()

	/**
	 * A document that cannot be read is logged as an error and answered as a plain 404.
	 *
	 * @return void
	 */
	public function testUnreadableDocumentIsLoggedAndNotFound(): void {
		$this->mappings->method('getMapping')->willReturn(value: self::MAPPING);
		$this->logger->expects($this->once())->method('error')
			->with('DRC download error: Not found: doc-9', $this->callback(static fn (array $context): bool => $context['exception'] instanceof RuntimeException));
		$this->documents->expects($this->never())->method('fileExists');

		$response = $this->download->download(uuid: 'doc-9');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Not found'], actual: $response->getData());
	}//end testUnreadableDocumentIsLoggedAndNotFound()
}//end class
