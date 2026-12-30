<?php

/**
 * DrcController: the flat-array lists, the audit trail guard, show for other
 * resources, and the lock and unlock fallbacks used when OpenRegister's lock
 * system fails without a user session.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Controller\DrcFileController;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\Dossiq\Tests\Support\DrcControllers;

/**
 * The OpenRegister ObjectService surface these paths call, without a lock system.
 */
interface DrcFallbackObjectServiceStub {
	public function find(mixed $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed;

	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array;

	public function searchObjectsPaginated(array $query): array;

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed;

	public function lockObject(LockRequest $request, bool $advisory = false): mixed;

	public function unlockObject(UnlockRequest $request): mixed;
}//end interface

#[CoversClass(\OCA\Dossiq\Controller\DrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\DrcFileController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesTrait(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentDownload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
class DrcFlatListAuditAndLockFallbackTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	private const UUID = 'd0000000-1111-2222-3333-444455556666';

	private const MAPPING = ['sourceRegister' => '1', 'sourceSchema' => '15'];

	/**
	 * The ZGW service.
	 *
	 * @var ZgwService&MockObject
	 */
	private $zgw;

	/**
	 * The object service.
	 *
	 * @var DrcFallbackObjectServiceStub&MockObject
	 */
	private $objects;

	/**
	 * The logger the controller reports to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Objects saved, as [object, uuid].
	 *
	 * @var list<array{0: array, 1: ?string}>
	 */
	private array $saved = [];

	/**
	 * Set up a ZGW service with an authorised caller and the EIO mapping.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(DrcFallbackObjectServiceStub::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saved[] = [$object, $uuid];
				return $object;
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->zgw = $this->createMock(ZgwService::class);
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($this->objects);
		$this->zgw->method('loadMappingConfig')->willReturn(self::MAPPING);
	}//end setUp()

	/**
	 * The controller over the service, with the request parameters given.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DrcController
	 */
	private function controller(array $params=[]): DrcController {
		return DrcControllers::documents(...$this->controllerArgs(params: $params));
	}//end controller()

	/**
	 * The file routes over the service (method-decomposition 8dr1).
	 *
	 * @return DrcFileController
	 */
	private function files(): DrcFileController {
		return DrcControllers::files(...$this->controllerArgs(params: []));
	}//end files()

	/**
	 * The request, ZGW service and l10n a Documenten controller is built over.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{appName: string, request: IRequest, zgwService: mixed, l10n: IL10N, documents: ZgwDocumentService, mappings: ZgwMappingServiceInterface, logger: LoggerInterface, openRegister: OpenRegisterBridge}
	 */
	private function controllerArgs(array $params): array {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return ['appName' => 'dossiq', 'request' => $request, 'zgwService' => $this->zgw, 'l10n' => $l10n, 'documents' => $this->createMock(ZgwDocumentService::class), 'mappings' => $this->createMock(ZgwMappingServiceInterface::class), 'logger' => $this->logger, 'openRegister' => $this->bridgeOf($this->zgw)];
	}//end controllerArgs()

	/**
	 * Gebruiksrechten list as a plain array: translated filters, at most 100, each row mapped outbound.
	 *
	 * @return void
	 */
	public function testGebruiksrechtenListAsAPlainMappedArray(): void {
		$this->resourcesOf($this->zgw)->expects($this->never())->method('index');
		$this->mappingOf($this->zgw)->method('queryFilters')->willReturnCallback(
			static fn (array $params, array $mappingConfig): array => ['informatieobject' => $params['informatieobject']]
		);
		$this->objects->expects($this->once())->method('buildSearchQuery')
			->with(['informatieobject' => 'eio-1', '_limit' => 100], '1', '15')
			->willReturn(['q' => 'built']);
		$this->objects->method('searchObjectsPaginated')->with(['q' => 'built'])->willReturn(
			['results' => [['id' => 'g-1', 'omschrijving' => 'Eén'], ['id' => 'g-2', 'omschrijving' => 'Twee']]]
		);
		$this->partsOf($this->zgw)->method('baseUrl')->willReturn('https://zaken.example/drc/gebruiksrechten');
		$this->mappingOf($this->zgw)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgw)->method('outbound')->willReturnCallback(
			static fn (array $objectData, ZgwOutboundMapping $outbound): array => ['url' => $outbound->baseUrl.'/'.$objectData['id'], 'omschrijving' => $objectData['omschrijving']]
		);

		$response = $this->controller(params: ['informatieobject' => 'eio-1'])->index(resource: 'gebruiksrechten');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				['url' => 'https://zaken.example/drc/gebruiksrechten/g-1', 'omschrijving' => 'Eén'],
				['url' => 'https://zaken.example/drc/gebruiksrechten/g-2', 'omschrijving' => 'Twee'],
			],
			$response->getData()
		);
	}//end testGebruiksrechtenListAsAPlainMappedArray()

	/**
	 * A failing search answers 500 and is logged; other resources go to the generic list.
	 *
	 * @return void
	 */
	public function testAFailingFlatListIs500AndOtherResourcesUseTheGenericList(): void {
		$this->mappingOf($this->zgw)->method('queryFilters')->willReturn([]);
		$this->objects->method('buildSearchQuery')->willThrowException(new RuntimeException('database down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('DRC list objectinformatieobjecten error: database down'));

		$failed = $this->controller()->index(resource: 'objectinformatieobjecten');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		$this->assertSame(['detail' => 'Internal server error'], $failed->getData());

		$generic = new JSONResponse(data: ['count' => 0, 'results' => []]);
		$this->resourcesOf($this->zgw)->expects($this->once())->method('index')->with($this->anything(), 'documenten', 'enkelvoudiginformatieobjecten')->willReturn($generic);
		$this->assertSame($generic, $this->controller()->index(resource: 'enkelvoudiginformatieobjecten'));
	}//end testAFailingFlatListIs500AndOtherResourcesUseTheGenericList()

	/**
	 * Without OpenRegister or a mapping the flat list answers what the ZGW service says.
	 *
	 * @return void
	 */
	public function testTheFlatListWithoutObjectServiceOrMapping(): void {
		$unavailable = new JSONResponse(data: ['detail' => 'unavailable'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		$notMapped = new JSONResponse(data: ['detail' => 'no mapping'], statusCode: Http::STATUS_NOT_FOUND);

		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->bridgeOf($zgw)->method('objectService')->willReturnOnConsecutiveCalls(null, $this->objects);
		$this->answersOf($zgw)->method('unavailable')->willReturn($unavailable);
		$zgw->method('loadMappingConfig')->willReturn(null);
		$this->answersOf($zgw)->method('mappingNotFound')->with('documenten', 'gebruiksrechten')->willReturn($notMapped);
		$this->zgw = $zgw;

		$this->assertSame($unavailable, $this->controller()->index(resource: 'gebruiksrechten'));
		$this->assertSame($notMapped, $this->controller()->index(resource: 'gebruiksrechten'));
	}//end testTheFlatListWithoutObjectServiceOrMapping()

	/**
	 * A refused caller gets the auth answer before anything is read.
	 *
	 * @return void
	 */
	public function testARefusedCallerReadsNothing(): void {
		$refused = new JSONResponse(data: ['detail' => 'no token'], statusCode: Http::STATUS_FORBIDDEN);
		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn($refused);
		$this->bridgeOf($zgw)->expects($this->never())->method('objectService');
		$this->auditOf($zgw)->expects($this->never())->method('entryAnswer');
		$this->zgw = $zgw;

		$this->assertSame($refused, $this->controller()->index(resource: 'gebruiksrechten'));
		$this->assertSame($refused, $this->controller()->show(resource: 'gebruiksrechten', uuid: self::UUID));
		$this->assertSame($refused, $this->controller()->audittrailIndex(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID));
		$this->assertSame($refused, $this->controller()->audittrailShow(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID, auditUuid: 'a-1'));
		$this->assertSame(expected: $refused, actual: $this->files()->lock(uuid: self::UUID));
	}//end testARefusedCallerReadsNothing()

	/**
	 * The audit trail of a document that no longer exists is 404; an existing one goes to the ZGW service.
	 *
	 * @return void
	 */
	public function testTheAuditTrailOfAGoneDocumentIs404(): void {
		$trail = new JSONResponse(data: [['uuid' => 'a-1']]);
		$this->objects->method('find')->willReturnCallback(
			static function (mixed $id): array {
				if ($id === 'gone') {
					throw new RuntimeException('not found');
				}

				return ['id' => $id];
			}
		);
		$this->auditOf($this->zgw)->expects($this->once())->method('listAnswer')->with($this->anything(), 'documenten', 'enkelvoudiginformatieobjecten', self::UUID)->willReturn($trail);
		$this->auditOf($this->zgw)->expects($this->once())->method('entryAnswer')->with($this->anything(), 'documenten', 'enkelvoudiginformatieobjecten', self::UUID, 'a-1')->willReturn($trail);

		$gone = $this->controller()->audittrailIndex(resource: 'enkelvoudiginformatieobjecten', uuid: 'gone');
		$this->assertSame(Http::STATUS_NOT_FOUND, $gone->getStatus());
		$this->assertSame(['detail' => 'Not found.'], $gone->getData());

		$this->assertSame($trail, $this->controller()->audittrailIndex(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID));
		$this->assertSame($trail, $this->controller()->audittrailShow(resource: 'enkelvoudiginformatieobjecten', uuid: self::UUID, auditUuid: 'a-1'));
	}//end testTheAuditTrailOfAGoneDocumentIs404()

	/**
	 * Show of a resource other than the document is the ZGW answer as it is.
	 *
	 * @return void
	 */
	public function testShowOfAnotherResourcePassesThrough(): void {
		$shown = new JSONResponse(data: ['url' => 'x']);
		$this->resourcesOf($this->zgw)->expects($this->once())->method('show')->with($this->anything(), 'documenten', 'gebruiksrechten', self::UUID)->willReturn($shown);
		$this->objects->expects($this->never())->method('find');

		$this->assertSame($shown, $this->controller()->show(resource: 'gebruiksrechten', uuid: self::UUID));
	}//end testShowOfAnotherResourcePassesThrough()

	/**
	 * When OpenRegister's lock fails, the lock is written into the document itself.
	 *
	 * @return void
	 */
	public function testTheLockFallbackWritesTheLockIntoTheDocument(): void {
		$this->objects->method('find')->willReturn(['@self' => ['id' => self::UUID], 'id' => self::UUID, 'organisation' => 'org', 'titel' => 'Brief', 'locked' => false]);
		$this->objects->method('lockObject')->willThrowException(new RuntimeException('no user session'));

		$response = $this->files()->lock(uuid: self::UUID);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$lockId = $response->getData()['lock'];
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $lockId);
		$this->assertSame([[['titel' => 'Brief', 'locked' => true, 'lockId' => $lockId], self::UUID]], $this->saved);
	}//end testTheLockFallbackWritesTheLockIntoTheDocument()

	/**
	 * A fallback that cannot read the document answers 400 with the reason, and logs it.
	 *
	 * @return void
	 */
	public function testALockFallbackThatCannotReadTheDocumentIs400(): void {
		$calls = 0;
		$this->objects->method('find')->willReturnCallback(
			static function () use (&$calls): array {
				$calls++;
				if ($calls > 1) {
					throw new RuntimeException('document vanished');
				}

				return ['titel' => 'Brief'];
			}
		);
		$this->objects->method('lockObject')->willThrowException(new RuntimeException('no user session'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('DRC lock fallback error: document vanished'));

		$response = $this->files()->lock(uuid: self::UUID);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['detail' => 'document vanished'], $response->getData());
		$this->assertSame([], $this->saved);
	}//end testALockFallbackThatCannotReadTheDocumentIs400()

	/**
	 * When OpenRegister's unlock fails, the lock is cleared in the document and empty fields are dropped.
	 *
	 * @return void
	 */
	public function testTheUnlockFallbackClearsTheLockInTheDocument(): void {
		$this->objects->method('find')->willReturn(['@self' => [], 'id' => self::UUID, 'organisation' => 'org', 'titel' => 'Brief', 'locked' => true, 'lockId' => 'abc', 'beschrijving' => null]);
		$this->objects->method('unlockObject')->willThrowException(new RuntimeException('no user session'));
		$this->partsOf($this->zgw)->method('body')->willReturn(['lock' => 'abc']);

		$response = $this->files()->unlock(uuid: self::UUID);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
		$this->assertSame([[['titel' => 'Brief', 'locked' => false, 'lockId' => ''], self::UUID]], $this->saved);
	}//end testTheUnlockFallbackClearsTheLockInTheDocument()

	/**
	 * Unlocking with the wrong lock and no forcing scope is refused; a document that is not locked too.
	 *
	 * @return void
	 */
	public function testAnUnforcedUnlockWithTheWrongLockIsRefused(): void {
		$this->objects->method('find')->willReturnOnConsecutiveCalls(['locked' => true, 'lockId' => 'abc'], ['titel' => 'Brief']);
		$this->objects->expects($this->never())->method('unlockObject');
		$this->partsOf($this->zgw)->method('body')->willReturn(['lock' => 'xyz']);
		$this->authOf($this->zgw)->method('hasScope')->willReturn(false);

		$wrong = $this->files()->unlock(uuid: self::UUID);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $wrong->getStatus());
		$this->assertSame('incorrect-lock-id', $wrong->getData()['invalidParams'][0]['code']);
		$this->assertSame('Lock ID does not match and forced unlocking is not allowed.', $wrong->getData()['detail']);

		$notLocked = $this->files()->unlock(uuid: self::UUID);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $notLocked->getStatus());
		$this->assertSame(['detail' => 'Document is not locked.'], $notLocked->getData());
	}//end testAnUnforcedUnlockWithTheWrongLockIsRefused()
}//end class
