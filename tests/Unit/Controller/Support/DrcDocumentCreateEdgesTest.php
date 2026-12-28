<?php

/**
 * DrcDocumentCreate validates the body, saves the document, stores inhoud or opens an upload in parts, and notifies.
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
use OCA\Dossiq\Controller\Support\DrcDocumentCreate;
use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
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
 * Tests for DrcDocumentCreate.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
class DrcDocumentCreateEdgesTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The EIO mapping.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '5', 'sourceSchema' => '7', 'zgwResource' => 'enkelvoudiginformatieobject'];

	/**
	 * The resource the create runs for.
	 *
	 * @var string
	 */
	private const RESOURCE = 'enkelvoudiginformatieobjecten';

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
	 * The field mapping the service answers.
	 *
	 * @var ZgwFieldMapping&MockObject
	 */
	private ZgwFieldMapping $fieldMapping;

	/**
	 * The create rules.
	 *
	 * @var ZgwBusinessRulesServiceInterface&MockObject
	 */
	private ZgwBusinessRulesServiceInterface $rules;

	/**
	 * The document file store.
	 *
	 * @var ZgwDocumentServiceInterface&MockObject
	 */
	private ZgwDocumentServiceInterface $documents;

	/**
	 * Where failures are written.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The incoming request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The helper under test.
	 *
	 * @var DrcDocumentCreate
	 */
	private DrcDocumentCreate $create;

	/**
	 * Build the helper over the fake store; mapping in and out is the identity.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->store      = new DrcFakeObjectService();
		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->documents  = $this->createMock(originalClassName: ZgwDocumentServiceInterface::class);
		$this->logger     = $this->createMock(originalClassName: LoggerInterface::class);
		$this->request    = $this->createMock(originalClassName: IRequest::class);

		$this->fieldMapping = $this->createMock(originalClassName: ZgwFieldMapping::class);
		$this->fieldMapping->method('inboundFor')->willReturnCallback(
			static fn (array $body, array $mappingConfig): array => $body
		);
		$this->fieldMapping->method('outboundFor')->willReturnCallback(
			static fn (array $objectData, array $mappingConfig, string $baseUrl): array => $objectData + ['url' => $baseUrl . '/' . ($objectData['id'] ?? '')]
		);
		$this->zgwService->method('fieldMapping')->willReturn(value: $this->fieldMapping);

		$this->rules = $this->createMock(originalClassName: ZgwBusinessRulesServiceInterface::class);
		$this->resourcesOf($this->zgwService)->method('rules')->willReturn(value: $this->rules);

		$this->partsOf($this->zgwService)->method('baseUrl')->willReturnCallback(
			static fn (IRequest $request, string $api, string $resource): string => 'https://nc/apps/dossiq/api/' . $api . '/v1/' . $resource
		);

		$openRegister = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$openRegister->method('objectService')->willReturn(value: $this->store);

		$objects = new MappedObjectCalls();
		$chunked = new DrcChunkedUpload(
			zgwService: $this->zgwService,
			documents: $this->documents,
			request: $this->request,
			l10n: $this->createMock(originalClassName: IL10N::class),
			objects: $objects,
			logger: $this->logger,
			openRegister: $openRegister
		);

		$this->create = new DrcDocumentCreate(
			zgwService: $this->zgwService,
			documents: $this->documents,
			request: $this->request,
			objects: $objects,
			chunkedUpload: $chunked,
			logger: $this->logger,
			openRegister: $openRegister
		);
	}//end setUp()

	/**
	 * Let the rules accept the body as it was sent, recording the write check they were given.
	 *
	 * @param array<string, mixed> $body The request body.
	 *
	 * @return \ArrayObject<string, ZgwWriteCheck> Holds the check under 'write' once validate ran.
	 */
	private function acceptBody(array $body): \ArrayObject {
		$this->partsOf($this->zgwService)->method('body')->with($this->request)->willReturn(value: $body);
		$seen = new \ArrayObject();
		$this->rules->method('validate')->willReturnCallback(
			static function (ZgwWriteCheck $write) use ($seen): array {
				$seen['write'] = $write;
				return ['valid' => true, 'enrichedBody' => $write->body];
			}
		);

		return $seen;
	}//end acceptBody()

	/**
	 * A body the rules refuse is answered with the validation error and its status; nothing is saved or published.
	 *
	 * @return void
	 */
	public function testRefusedBodyAnswersTheValidationError(): void {
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['titel' => '']);
		$ruleResult = ['valid' => false, 'status' => Http::STATUS_BAD_REQUEST, 'detail' => 'titel is required'];
		$this->rules->expects($this->once())->method('validate')->willReturn(value: $ruleResult);
		$this->answersOf($this->zgwService)->expects($this->once())->method('validationError')
			->with($ruleResult)
			->willReturn(value: ['code' => 'invalid', 'invalidParams' => [['name' => 'titel']]]);
		$this->notificationsOf($this->zgwService)->expects($this->never())->method('publish');

		$response = $this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['code' => 'invalid', 'invalidParams' => [['name' => 'titel']]], actual: $response->getData());
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testRefusedBodyAnswersTheValidationError()

	/**
	 * The rules get a create check for the resource, with the body, the object service and the mapping.
	 *
	 * @return void
	 */
	public function testRulesReceiveTheCreateCheck(): void {
		$seen = $this->acceptBody(body: ['titel' => 'Besluit']);

		$this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$write = $seen['write'];
		$this->assertSame(expected: 'documenten', actual: $write->zgwApi);
		$this->assertSame(expected: self::RESOURCE, actual: $write->resource);
		$this->assertSame(expected: 'create', actual: $write->action);
		$this->assertSame(expected: ['titel' => 'Besluit'], actual: $write->body);
		$this->assertSame(expected: $this->store, actual: $write->objectService);
		$this->assertSame(expected: self::MAPPING, actual: $write->mappingConfig);
	}//end testRulesReceiveTheCreateCheck()

	/**
	 * A declared bestandsomvang without inhoud opens an upload in parts before the first save and answers its bestandsdelen.
	 *
	 * @return void
	 */
	public function testDeclaredSizeOpensAnUploadInParts(): void {
		$this->acceptBody(body: ['titel' => 'Groot', 'bestandsomvang' => 15728640]);
		$this->documents->expects($this->never())->method('storeBase64');
		$this->notificationsOf($this->zgwService)->expects($this->once())->method('publish')
			->with('documenten', self::RESOURCE, 'https://nc/apps/dossiq/api/documenten/v1/' . self::RESOURCE . '/new-uuid', 'create');

		$response = $this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $this->store->saves);
		$saved = $this->store->saves[0]['object'];
		$this->assertSame(
			expected: ['pending' => true, 'totalParts' => 2, 'chunkSize' => 10485760, 'fileSize' => 15728640],
			actual: json_decode(json: $saved['fileParts'], associative: true)
		);
		$this->assertNull(actual: $this->store->saves[0]['options']->uuid);

		$data = $response->getData();
		$this->assertSame(expected: 'Groot', actual: $data['titel']);
		$bestandsdelen = 'https://nc/apps/dossiq/api/documenten/v1/bestandsdelen/new-uuid?volgnummer=';
		$this->assertSame(
			expected: [
				['url' => $bestandsdelen . '1', 'sequenceNumber' => 1, 'size' => 10485760, 'lock' => ''],
				['url' => $bestandsdelen . '2', 'sequenceNumber' => 2, 'size' => 5242880, 'lock' => ''],
			],
			actual: $data['bestandsdelen']
		);
	}//end testDeclaredSizeOpensAnUploadInParts()

	/**
	 * Without inhoud or a declared size, no upload in parts is opened and no bestandsdelen are answered.
	 *
	 * @return void
	 */
	public function testNoContentAndNoSizeSavesThePlainDocument(): void {
		$this->acceptBody(body: ['titel' => 'Leeg', 'bestandsomvang' => 0]);
		$this->documents->expects($this->never())->method('storeBase64');

		$response = $this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: ['titel' => 'Leeg', 'bestandsomvang' => 0], actual: $this->store->saves[0]['object']);
		$this->assertSame(expected: [], actual: $response->getData()['bestandsdelen']);
	}//end testNoContentAndNoSizeSavesThePlainDocument()

	/**
	 * Inhoud is stored as a file, never in the object, and the stored size and file id are saved back on the whole document.
	 *
	 * @return void
	 */
	public function testInhoudIsStoredAndStampedOnTheDocument(): void {
		$this->acceptBody(body: ['titel' => 'Brief', 'fileName' => 'brief.pdf', 'inhoud' => 'aGFsbG8=', 'content' => 'aGFsbG8=', 'bestandsomvang' => 99]);
		$this->documents->expects($this->once())->method('storeBase64')
			->with('new-uuid', 'brief.pdf', 'aGFsbG8=')
			->willReturn(value: 5);
		$this->documents->expects($this->once())->method('getFileId')->with('new-uuid', 'brief.pdf')->willReturn(value: 321);

		$response = $this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertCount(expectedCount: 2, haystack: $this->store->saves);
		$first = $this->store->saves[0]['object'];
		$this->assertArrayNotHasKey(key: 'content', array: $first);
		$this->assertArrayNotHasKey(key: 'fileParts', array: $first, message: 'Inhoud never opens an upload in parts.');
		$second = $this->store->saves[1]['object'];
		$this->assertSame(expected: 5, actual: $second['fileSize']);
		$this->assertSame(expected: 321, actual: $second['fileId']);
		$this->assertSame(expected: 'new-uuid', actual: $second['uuid']);
		$this->assertSame(expected: 321, actual: $response->getData()['fileId']);
		$this->assertSame(expected: [], actual: $response->getData()['bestandsdelen']);
	}//end testInhoudIsStoredAndStampedOnTheDocument()

	/**
	 * A file id that cannot be resolved is logged as a warning and the document is still created with its size.
	 *
	 * @return void
	 */
	public function testUnresolvedFileIdOnlyWarns(): void {
		$this->acceptBody(body: ['titel' => 'Brief', 'inhoud' => 'aGFsbG8=']);
		$this->documents->method('storeBase64')->with('new-uuid', 'document', 'aGFsbG8=')->willReturn(value: 5);
		$failure = new RuntimeException(message: 'no node');
		$this->documents->method('getFileId')->willThrowException(exception: $failure);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC could not resolve the file id for new-uuid: no node', ['exception' => $failure]);

		$response = $this->create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: 5, actual: $response->getData()['fileSize']);
		$this->assertArrayNotHasKey(key: 'fileId', array: $response->getData());
	}//end testUnresolvedFileIdOnlyWarns()

	/**
	 * A saved document without an id has nowhere to store inhoud: nothing is stored and it is published under the bare collection.
	 *
	 * @return void
	 */
	public function testSavedDocumentWithoutIdStoresNoContent(): void {
		$store = new class extends DrcFakeObjectService {

			/**
			 * Save an object and answer it without an id.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options Where and under which uuid.
			 *
			 * @return array<string, mixed> The data, without an id.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions()): array {
				$this->saves[] = ['object' => $object, 'options' => $options];
				return $object;
			}//end saveObject()
		};
		$openRegister = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$openRegister->method('objectService')->willReturn(value: $store);
		$objects = new MappedObjectCalls();
		$create  = new DrcDocumentCreate(
			zgwService: $this->zgwService,
			documents: $this->documents,
			request: $this->request,
			objects: $objects,
			chunkedUpload: new DrcChunkedUpload(zgwService: $this->zgwService, documents: $this->documents, request: $this->request, l10n: $this->createMock(originalClassName: IL10N::class), objects: $objects, logger: $this->logger, openRegister: $openRegister),
			logger: $this->logger,
			openRegister: $openRegister
		);

		$this->acceptBody(body: ['titel' => 'Brief', 'inhoud' => 'aGFsbG8=']);
		$this->documents->expects($this->never())->method('storeBase64');
		$this->notificationsOf($this->zgwService)->expects($this->once())->method('publish')
			->with('documenten', self::RESOURCE, 'https://nc/apps/dossiq/api/documenten/v1/' . self::RESOURCE . '/', 'create');

		$response = $create->create(resource: self::RESOURCE, mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $store->saves);
	}//end testSavedDocumentWithoutIdStoresNoContent()
}//end class
