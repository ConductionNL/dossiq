<?php

/**
 * Characterisation tests for the enkelvoudiginformatieobject paths of DrcController.
 *
 * Pins the delete (relation refusal, cascade, file cleanup), the update (lock kept) and the
 * chunked create (fileParts marker and bestandsdelen) through the public controller methods,
 * so their decomposition (method-decomposition) can be proven to change no outcome.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\Dossiq\Tests\Support\DrcControllers;

/**
 * The ObjectService shape the EIO paths call.
 */
interface DrcLifecycleObjectServiceStub {
	public function find(mixed $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed;

	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array;

	public function searchObjectsPaginated(array $query): array;

	public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): mixed;

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed;
}//end interface

/**
 * Characterisation tests for the EIO delete, update and chunked create.
 */
#[CoversClass(\OCA\Dossiq\Controller\DrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesTrait(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioUpdateRun::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class DrcEioLifecycleTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	private const UUID = 'd0000000-1111-2222-3333-444455556666';

	/**
	 * Schema id per resource; register is always '1'.
	 */
	private const SCHEMAS = [
		'enkelvoudiginformatieobjecten' => '11',
		'zaakinformatieobjecten'        => '12',
		'objectinformatieobjecten'      => '13',
		'besluitinformatieobjecten'     => '14',
		'gebruiksrechten'               => '15',
	];

	/**
	 * Calls observed: deleted objects, saved objects, deleteFiles, handleDestroy.
	 *
	 * @var array<string, array>
	 */
	private array $seen = ['deleted' => [], 'saved' => [], 'files' => [], 'destroyed' => []];

	/**
	 * Build the controller over a ZgwService mock and an ObjectService stub.
	 *
	 * @param mixed $stored   The stored EIO find() returns, or a Throwable to throw
	 * @param array $searches Results by schema id
	 * @param array $body     The request body
	 * @param int   $destroyStatus The status handleDestroy answers
	 *
	 * @return DrcController
	 */
	private function controller(mixed $stored, array $searches=[], array $body=[], int $destroyStatus=Http::STATUS_NO_CONTENT): DrcController {
		$objects = $this->createMock(DrcLifecycleObjectServiceStub::class);
		$objects->method('find')->willReturnCallback(
			static function (mixed $id, ?ObjectFindOptions $options = null) use ($stored): mixed {
				$register = $options?->register;
				$schema = $options?->schema;
				if ($stored instanceof \Throwable) {
					throw $stored;
				}

				return $stored;
			}
		);
		$objects->method('buildSearchQuery')->willReturnCallback(
			static fn (array $requestParams, mixed $register, mixed $schema): array => ['schema' => (string)$schema, 'params' => $requestParams]
		);
		$objects->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $query) use ($searches): array {
				$answer = ($searches[$query['schema']] ?? []);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return ['results' => $answer];
			}
		);
		$objects->method('deleteObject')->willReturnCallback(function (ObjectDeletion $deletion): bool {
			$uuid = $deletion->uuid;
			$this->seen['deleted'][] = $uuid;
			return true;
		});
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->seen['saved'][] = $object;
				return array_merge(['id' => self::UUID], $object);
			}
		);

		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->authOf($zgw)->method('hasScope')->willReturn(true);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($objects);
		$zgw->method('loadMappingConfig')->willReturnCallback(
			static fn (string $api, string $resource): ?array => isset(self::SCHEMAS[$resource]) === true
				? ['sourceRegister' => '1', 'sourceSchema' => self::SCHEMAS[$resource]]
				: null
		);
		$this->resourcesOf($zgw)->method('destroy')->willReturnCallback(
			function (ResourceRoute $route) use ($destroyStatus): JSONResponse {
				$this->seen['destroyed'][] = $route->resource.':'.$route->uuid;
				return new JSONResponse(data: [], statusCode: $destroyStatus);
			}
		);
		$this->answersOf($zgw)->method('validationError')->willReturnCallback(
			static fn (array $ruleResult): array => ['detail' => $ruleResult['detail'], 'code' => ($ruleResult['code'] ?? '')]
		);
		$this->partsOf($zgw)->method('body')->willReturn($body);
		$rules = $this->createMock(ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturn(['valid' => true, 'enrichedBody' => $body]);
		$this->resourcesOf($zgw)->method('rules')->willReturn($rules);
		$this->mappingOf($zgw)->method('inboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('inbound')->willReturn(['title' => 'Brief', 'content' => 'raw']);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('http://localhost/drc/enkelvoudiginformatieobjecten');
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('outbound')->willReturnCallback(
			static fn (array $objectData, ZgwOutboundMapping $outbound): array => ['titel' => $objectData['title'] ?? '']
		);
		$documents = $this->createMock(ZgwDocumentService::class);
		$documents->method('deleteFiles')->willReturnCallback(function (string $uuid): void {
			$this->seen['files'][] = $uuid;
		});

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return DrcControllers::documents(appName: 'dossiq', request: $this->createMock(IRequest::class), zgwService: $zgw, l10n: $l10n, documents: $documents, mappings: $this->createMock(ZgwMappingServiceInterface::class), logger: $this->createMock(LoggerInterface::class), openRegister: $this->bridgeOf($zgw));

	}//end controller()

	/**
	 * A document a zaak still points at is not deleted.
	 *
	 * @return void
	 */
	public function testDocumentWithARelationIsNotDeleted(): void {
		$response = $this->controller(stored: ['id' => self::UUID], searches: ['12' => [['id' => 'zio-1']]])
			->destroy('enkelvoudiginformatieobjecten', self::UUID);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('pending-relations', $response->getData()['invalidParams'][0]['code']);
		$this->assertSame([], $this->seen['destroyed']);
		$this->assertSame([], $this->seen['files']);

	}//end testDocumentWithARelationIsNotDeleted()

	/**
	 * A document whose relations could not be looked up is not deleted either: 503, nothing cascades.
	 *
	 * The besluit side fails here while the other two answer none. Control: testDeletedDocumentCascades,
	 * where every search answers and the delete goes through.
	 *
	 * @return void
	 */
	public function testDocumentWhoseRelationsCannotBeReadIsNotDeleted(): void {
		$response = $this->controller(stored: ['id' => self::UUID], searches: ['14' => new \RuntimeException('down'), '15' => [['id' => 'gr-1']]])
			->destroy('enkelvoudiginformatieobjecten', self::UUID);

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame('check-not-completed', $response->getData()['code']);
		$this->assertStringContainsString('drc-008a', $response->getData()['detail']);
		$this->assertSame([], $this->seen['destroyed']);
		$this->assertSame([], $this->seen['deleted']);
		$this->assertSame([], $this->seen['files']);

	}//end testDocumentWhoseRelationsCannotBeReadIsNotDeleted()

	/**
	 * A deleted document takes its gebruiksrechten and its stored files with it.
	 *
	 * @return void
	 */
	public function testDeletedDocumentCascades(): void {
		$response = $this->controller(stored: ['id' => self::UUID], searches: ['15' => [['id' => 'gr-1'], ['@self' => ['id' => 'gr-2']]]])
			->destroy('enkelvoudiginformatieobjecten', self::UUID);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
		$this->assertSame(['enkelvoudiginformatieobjecten:'.self::UUID], $this->seen['destroyed']);
		$this->assertSame(['gr-1', 'gr-2'], $this->seen['deleted']);
		$this->assertSame([self::UUID], $this->seen['files']);

	}//end testDeletedDocumentCascades()

	/**
	 * A document that could not be read before the delete keeps its files; a refused delete cascades nothing.
	 *
	 * @return void
	 */
	public function testUnreadableOrRefusedDeleteCleansNothing(): void {
		$this->controller(stored: new \RuntimeException('gone'), searches: ['15' => [['id' => 'gr-1']]])
			->destroy('enkelvoudiginformatieobjecten', self::UUID);
		$this->assertSame([], $this->seen['files']);
		$this->assertSame(['gr-1'], $this->seen['deleted'], 'the gebruiksrechten still go');

		$this->seen = ['deleted' => [], 'saved' => [], 'files' => [], 'destroyed' => []];
		$this->controller(stored: ['id' => self::UUID], searches: ['15' => [['id' => 'gr-1']]], destroyStatus: Http::STATUS_NOT_FOUND)
			->destroy('enkelvoudiginformatieobjecten', self::UUID);
		$this->assertSame([], $this->seen['deleted']);
		$this->assertSame([], $this->seen['files']);

	}//end testUnreadableOrRefusedDeleteCleansNothing()

	/**
	 * Another DRC resource goes straight to the generic delete.
	 *
	 * @return void
	 */
	public function testOtherResourceUsesTheGenericDelete(): void {
		$this->controller(stored: ['id' => self::UUID])->destroy('verzendingen', self::UUID);

		$this->assertSame(['verzendingen:'.self::UUID], $this->seen['destroyed']);

	}//end testOtherResourceUsesTheGenericDelete()

	/**
	 * An update with the right lock id keeps the stored lock on the saved document.
	 *
	 * @return void
	 */
	public function testUpdateKeepsTheLock(): void {
		$response = $this->controller(
			stored: ['id' => self::UUID, 'lockId' => 'L1', 'locked' => true],
			body: ['lock' => 'L1', 'titel' => 'Brief']
		)->update('enkelvoudiginformatieobjecten', self::UUID);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['titel' => 'Brief'], $response->getData());
		$this->assertTrue($this->seen['saved'][0]['locked']);
		$this->assertSame('L1', $this->seen['saved'][0]['lockId']);
		$this->assertSame('raw', $this->seen['saved'][0]['content'], 'without inhoud the content travels in the object');

	}//end testUpdateKeepsTheLock()

	/**
	 * An update of an unlocked document, or with the wrong lock id, is refused.
	 *
	 * @return void
	 */
	public function testUpdateNeedsTheLock(): void {
		$unlocked = $this->controller(stored: ['id' => self::UUID], body: ['lock' => 'L1'])
			->update('enkelvoudiginformatieobjecten', self::UUID);
		$wrong = $this->controller(stored: ['id' => self::UUID, 'lockId' => 'L1'], body: ['lock' => 'L2'])
			->update('enkelvoudiginformatieobjecten', self::UUID);
		$flag = $this->controller(stored: ['id' => self::UUID, 'locked' => 'true'], body: ['lock' => 'entity-lock'])
			->update('enkelvoudiginformatieobjecten', self::UUID);

		$this->assertSame('unlocked', $unlocked->getData()['invalidParams'][0]['code']);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $wrong->getStatus());
		$this->assertSame(Http::STATUS_OK, $flag->getStatus(), 'a locked flag reads as the entity-lock id');
		$this->assertSame([], array_filter($this->seen['saved'], static fn (array $o): bool => ($o['lockId'] ?? '') === 'L2'));

	}//end testUpdateNeedsTheLock()

	/**
	 * A create with bestandsomvang and no inhoud opens a chunked upload and answers its parts.
	 *
	 * @return void
	 */
	public function testChunkedCreateOpensTheUpload(): void {
		$response = $this->controller(stored: [], body: ['bestandsomvang' => (2 * 10485760) + 1])
			->create('enkelvoudiginformatieobjecten');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$marker = json_decode($this->seen['saved'][0]['fileParts'], true);
		$this->assertSame(['pending' => true, 'totalParts' => 3, 'chunkSize' => 10485760, 'fileSize' => 20971521], $marker);
		$this->assertCount(3, $response->getData()['bestandsdelen']);
		$this->assertSame('raw', $this->seen['saved'][0]['content']);

	}//end testChunkedCreateOpensTheUpload()

	/**
	 * A plain create without a size opens no upload and answers no parts.
	 *
	 * @return void
	 */
	public function testPlainCreateHasNoParts(): void {
		$response = $this->controller(stored: [], body: [])->create('enkelvoudiginformatieobjecten');

		$this->assertArrayNotHasKey('fileParts', $this->seen['saved'][0]);
		$this->assertSame([], $response->getData()['bestandsdelen']);

	}//end testPlainCreateHasNoParts()
}//end class
