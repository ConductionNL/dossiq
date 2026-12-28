<?php

/**
 * DrcChunkedUpload: receiving a chunk from the request body, and showing the parts a document waits for.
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

use OCA\Dossiq\Controller\Support\DrcChunkedUpload;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DrcChunkedUpload::receive() and the bestandsdelen it shows.
 *
 * The request body is read from php://input; the tests swap the php:// stream wrapper for one
 * that answers a body they choose, and restore the built-in wrapper afterwards.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
class DrcChunkedUploadReceiveTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The EIO mapping.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '5', 'sourceSchema' => '7'];

	/**
	 * The document uuid.
	 *
	 * @var string
	 */
	private const UUID = 'doc-1';

	/**
	 * The fake object store.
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
	 * Stores and reads the document files.
	 *
	 * @var ZgwDocumentServiceInterface&MockObject
	 */
	private ZgwDocumentServiceInterface $documents;

	/**
	 * The incoming request.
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
	 * @var DrcChunkedUpload
	 */
	private DrcChunkedUpload $upload;

	/**
	 * Build the helper over the fake store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store      = new DrcFakeObjectService();
		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->documents  = $this->createMock(originalClassName: ZgwDocumentServiceInterface::class);
		$this->request    = $this->createMock(originalClassName: IRequest::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);

		$this->partsOf($this->zgwService)->method('baseUrl')->willReturnCallback(
			static fn (IRequest $request, string $api, string $resource): string => 'https://nc/api/' . $api . '/v1/' . $resource
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params=[]): string => vsprintf($text, $params)
		);

		$openRegister = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$openRegister->method('objectService')->willReturn(value: $this->store);

		$this->upload = new DrcChunkedUpload(
			zgwService: $this->zgwService,
			documents: $this->documents,
			request: $this->request,
			l10n: $l10n,
			objects: new MappedObjectCalls(),
			logger: $this->logger,
			openRegister: $openRegister
		);
	}//end setUp()

	/**
	 * Put the built-in php:// wrapper back, whatever a test did.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (in_array('php', stream_get_wrappers(), true) === true && FakePhpInputStream::$active === true) {
			stream_wrapper_restore('php');
			FakePhpInputStream::$active = false;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Answer $body for php://input during the receive() call.
	 *
	 * @param string $body The request body.
	 *
	 * @return void
	 */
	private function bodyIs(string $body): void {
		FakePhpInputStream::$body = $body;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', FakePhpInputStream::class);
		FakePhpInputStream::$active = true;
	}//end bodyIs()

	/**
	 * Run receive() with $body as the request body, restoring the wrapper before asserting.
	 *
	 * @param string $body The request body.
	 *
	 * @return JSONResponse
	 */
	private function receiveWith(string $body): JSONResponse {
		$this->bodyIs(body: $body);
		try {
			return $this->upload->receive(uuid: self::UUID, objectService: $this->store, mappingConfig: self::MAPPING);
		} finally {
			stream_wrapper_restore('php');
			FakePhpInputStream::$active = false;
		}
	}//end receiveWith()

	/**
	 * Store a document with the given fileParts marker.
	 *
	 * @param mixed $fileParts The marker.
	 * @param array<string, mixed> $extra More fields.
	 *
	 * @return void
	 */
	private function documentWith(mixed $fileParts, array $extra=[]): void {
		$this->store->objects[self::UUID] = [
			'id' => self::UUID,
			'@self' => ['id' => self::UUID],
			'organisation' => 'org-1',
			'titel' => 'Plan',
			'fileParts' => $fileParts,
		] + $extra;
	}//end documentWith()

	/**
	 * The volgnummer the request sends.
	 *
	 * @param mixed $sequenceNumber The value.
	 *
	 * @return void
	 */
	private function sequenceIs(mixed $sequenceNumber): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key) => $key === 'sequenceNumber' ? $sequenceNumber : null
		);
	}//end sequenceIs()

	/**
	 * A chunk that is not the last one is stored and the progress answered.
	 *
	 * @return void
	 */
	public function testAChunkIsStoredAndProgressAnswered(): void {
		$this->documentWith(fileParts: json_encode(['pending' => true, 'totalParts' => 3]));
		$this->sequenceIs(sequenceNumber: '2');

		$this->documents->expects($this->once())->method('storeChunk')
			->with(self::UUID, 2, 'chunk-bytes')->willReturn(11);
		$this->documents->expects($this->once())->method('getUploadedChunks')
			->with(self::UUID, 3)->willReturn([1, 2]);
		$this->documents->expects($this->never())->method('mergeChunks');

		$response = $this->receiveWith(body: 'chunk-bytes');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			['sequenceNumber' => 2, 'size' => 11, 'uploadComplete' => false, 'uploadedParts' => 2, 'totalParts' => 3],
			$response->getData()
		);
		self::assertSame([], $this->store->saves);
	}//end testAChunkIsStoredAndProgressAnswered()

	/**
	 * The last chunk merges the parts, closes the upload on the document and stamps size and file id.
	 *
	 * @return void
	 */
	public function testTheLastChunkMergesAndClosesTheUpload(): void {
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 2], extra: ['fileName' => 'plan.pdf']);
		$this->sequenceIs(sequenceNumber: 2);

		$this->documents->method('storeChunk')->willReturn(5);
		$this->documents->method('getUploadedChunks')->willReturn([1, 2]);
		$this->documents->expects($this->once())->method('mergeChunks')
			->with(self::UUID, 'plan.pdf', 2)->willReturn(1234);
		$this->documents->expects($this->once())->method('getFileId')
			->with(self::UUID, 'plan.pdf')->willReturn(77);

		$response = $this->receiveWith(body: 'tail');

		self::assertSame(
			['sequenceNumber' => 2, 'size' => 5, 'uploadComplete' => true, 'bestandsomvang' => 1234, 'uploadedParts' => 2, 'totalParts' => 2],
			$response->getData()
		);
		self::assertCount(1, $this->store->saves);
		$saved = $this->store->saves[0]['object'];
		self::assertSame('', $saved['fileParts']);
		self::assertSame(1234, $saved['fileSize']);
		self::assertSame(77, $saved['fileId']);
		self::assertSame('Plan', $saved['titel']);
		self::assertArrayNotHasKey('@self', $saved);
		self::assertArrayNotHasKey('id', $saved);
		self::assertArrayNotHasKey('organisation', $saved);
		self::assertSame(self::UUID, $this->store->saves[0]['options']->uuid);
	}//end testTheLastChunkMergesAndClosesTheUpload()

	/**
	 * A merged file whose id cannot be resolved is saved without a fileId, under the default file name.
	 *
	 * @return void
	 */
	public function testMergeWithoutAFileIdStampsNoFileId(): void {
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 1], extra: ['fileName' => '']);
		$this->sequenceIs(sequenceNumber: 1);

		$this->documents->method('storeChunk')->willReturn(3);
		$this->documents->method('getUploadedChunks')->willReturn([1]);
		$this->documents->expects($this->once())->method('mergeChunks')
			->with(self::UUID, 'document', 1)->willReturn(3);
		$this->documents->method('getFileId')->willReturn(0);

		$response = $this->receiveWith(body: 'abc');

		self::assertTrue($response->getData()['uploadComplete']);
		self::assertArrayNotHasKey('fileId', $this->store->saves[0]['object']);
	}//end testMergeWithoutAFileIdStampsNoFileId()

	/**
	 * An empty body is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyIsRefused(): void {
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 2]);
		$this->sequenceIs(sequenceNumber: 1);
		$this->documents->expects($this->never())->method('storeChunk');

		$response = $this->receiveWith(body: '');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['detail' => 'No file content received.'], $response->getData());
	}//end testAnEmptyBodyIsRefused()

	/**
	 * Chunks that do not fit the pending upload are refused with the reason.
	 *
	 * @param mixed  $fileParts      The document's marker.
	 * @param mixed  $sequenceNumber The volgnummer sent.
	 * @param string $detail         The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusedChunks')]
	public function testAChunkThatDoesNotFitIsRefused(mixed $fileParts, mixed $sequenceNumber, string $detail): void {
		$this->documentWith(fileParts: $fileParts);
		$this->sequenceIs(sequenceNumber: $sequenceNumber);
		$this->documents->expects($this->never())->method('storeChunk');

		$response = $this->receiveWith(body: 'bytes');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['detail' => $detail], $response->getData());
	}//end testAChunkThatDoesNotFitIsRefused()

	/**
	 * Markers and volgnummers that are refused.
	 *
	 * @return array<string, array{0: mixed, 1: mixed, 2: string}>
	 */
	public static function refusedChunks(): array {
		return [
			'no marker'           => ['', 1, 'This document has no pending chunked upload.'],
			'marker not json'     => ['{oops', 1, 'This document has no pending chunked upload.'],
			'marker not an array' => [42, 1, 'This document has no pending chunked upload.'],
			'upload closed'       => [['pending' => false, 'totalParts' => 2], 1, 'This document has no pending chunked upload.'],
			'zero parts'          => [['pending' => true, 'totalParts' => 0], 1, 'Invalid chunk configuration.'],
			'volgnummer zero'     => [['pending' => true, 'totalParts' => 2], 0, 'Invalid sequence number. Expected 1-2.'],
			'volgnummer absent'   => [['pending' => true, 'totalParts' => 2], null, 'Invalid sequence number. Expected 1-2.'],
			'volgnummer too high' => [['pending' => true, 'totalParts' => 2], 3, 'Invalid sequence number. Expected 1-2.'],
		];
	}//end refusedChunks()

	/**
	 * The last volgnummer in range is accepted.
	 *
	 * @return void
	 */
	public function testTheLastVolgnummerInRangeIsAccepted(): void {
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 2]);
		$this->sequenceIs(sequenceNumber: 2);
		$this->documents->expects($this->once())->method('storeChunk')->willReturn(1);
		$this->documents->method('getUploadedChunks')->willReturn([2]);

		$response = $this->receiveWith(body: 'x');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertFalse($response->getData()['uploadComplete']);
	}//end testTheLastVolgnummerInRangeIsAccepted()

	/**
	 * A show response of a document with a pending upload lists its parts, the last one shorter.
	 *
	 * @return void
	 */
	public function testShowListsThePendingParts(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 2, 'fileSize' => 10485760 + 7]);

		$response = new JSONResponse(data: ['titel' => 'Plan']);
		$this->upload->enrichWithBestandsdelen(response: $response, uuid: self::UUID);

		$data = $response->getData();
		self::assertSame('Plan', $data['titel']);
		self::assertSame(
			[
				['url' => 'https://nc/api/documenten/v1/bestandsdelen/doc-1?volgnummer=1', 'sequenceNumber' => 1, 'size' => 10485760, 'lock' => ''],
				['url' => 'https://nc/api/documenten/v1/bestandsdelen/doc-1?volgnummer=2', 'sequenceNumber' => 2, 'size' => 7, 'lock' => ''],
			],
			$data['bestandsdelen']
		);
	}//end testShowListsThePendingParts()

	/**
	 * A document without a pending upload shows an empty bestandsdelen list.
	 *
	 * @return void
	 */
	public function testShowWithoutAPendingUploadListsNoParts(): void {
		$this->zgwService->method('loadMappingConfig')->willReturn(value: self::MAPPING);
		$this->documentWith(fileParts: '');

		$response = new JSONResponse(data: ['titel' => 'Plan']);
		$this->upload->enrichWithBestandsdelen(response: $response, uuid: self::UUID);

		self::assertSame(['titel' => 'Plan', 'bestandsdelen' => []], $response->getData());
	}//end testShowWithoutAPendingUploadListsNoParts()

	/**
	 * Without a mapping, with a non-array body, or with a missing document the response stays as it was.
	 *
	 * @return void
	 */
	public function testShowIsLeftAloneWhenItCannotBeEnriched(): void {
		$response = new JSONResponse(data: ['titel' => 'Plan']);
		$this->zgwService->method('loadMappingConfig')->willReturnOnConsecutiveCalls(null, self::MAPPING, self::MAPPING);

		$this->upload->enrichWithBestandsdelen(response: $response, uuid: self::UUID);
		self::assertSame(['titel' => 'Plan'], $response->getData());

		$this->upload->enrichWithBestandsdelen(response: $response, uuid: 'missing');
		self::assertSame(['titel' => 'Plan'], $response->getData());

		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 1, 'fileSize' => 3]);
		$plain = new JSONResponse(data: 'text');
		$this->upload->enrichWithBestandsdelen(response: $plain, uuid: self::UUID);
		self::assertSame('text', $plain->getData());
	}//end testShowIsLeftAloneWhenItCannotBeEnriched()

	/**
	 * The pending marker and the bestandsdelen of a saved document follow its declared size.
	 *
	 * @return void
	 */
	public function testPendingMarkerAndPartsFollowTheDeclaredSize(): void {
		self::assertSame(
			['pending' => true, 'totalParts' => 3, 'chunkSize' => 10485760, 'fileSize' => 2 * 10485760 + 1],
			json_decode($this->upload->pendingFileParts(fileSize: 2 * 10485760 + 1), true)
		);

		$parts = $this->upload->pendingBestandsdelen(
			objectData: ['fileParts' => ['pending' => true]],
			uuid: self::UUID,
			fileSize: 4
		);
		self::assertSame([['url' => 'https://nc/api/documenten/v1/bestandsdelen/doc-1?volgnummer=1', 'sequenceNumber' => 1, 'size' => 4, 'lock' => '']], $parts);

		self::assertSame([], $this->upload->pendingBestandsdelen(objectData: ['fileParts' => ''], uuid: self::UUID, fileSize: 4));
	}//end testPendingMarkerAndPartsFollowTheDeclaredSize()

	/**
	 * A failure storing the chunk reaches the caller.
	 *
	 * @return void
	 */
	public function testAStoreFailureIsRaised(): void {
		$this->documentWith(fileParts: ['pending' => true, 'totalParts' => 2]);
		$this->sequenceIs(sequenceNumber: 1);
		$this->documents->method('storeChunk')->willThrowException(new RuntimeException('disk full'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('disk full');
		$this->receiveWith(body: 'x');
	}//end testAStoreFailureIsRaised()
}//end class

/**
 * A php:// stream wrapper that answers a chosen body for php://input.
 */
class FakePhpInputStream {

	/**
	 * The body php://input answers.
	 *
	 * @var string
	 */
	public static string $body = '';

	/**
	 * Whether this wrapper is registered in place of the built-in one.
	 *
	 * @var bool
	 */
	public static bool $active = false;

	/**
	 * The stream context PHP sets.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * The read position.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * Open php://input only.
	 *
	 * @param string      $path       The URL.
	 * @param string      $mode       The mode.
	 * @param int         $options    The options.
	 * @param string|null $openedPath The opened path.
	 *
	 * @return bool
	 */
	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->position = 0;
		return $path === 'php://input';
	}//end stream_open()

	/**
	 * Read from the body.
	 *
	 * @param int $count The number of bytes.
	 *
	 * @return string
	 */
	public function stream_read(int $count): string {
		$chunk = substr(self::$body, $this->position, $count);
		$this->position += strlen($chunk);
		return $chunk;
	}//end stream_read()

	/**
	 * Whether the body is read.
	 *
	 * @return bool
	 */
	public function stream_eof(): bool {
		return $this->position >= strlen(self::$body);
	}//end stream_eof()

	/**
	 * The stream's facts.
	 *
	 * @return array<string, int>
	 */
	public function stream_stat(): array {
		return ['size' => strlen(self::$body)];
	}//end stream_stat()
}//end class
