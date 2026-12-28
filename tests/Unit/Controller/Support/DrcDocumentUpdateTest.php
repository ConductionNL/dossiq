<?php

/**
 * DrcDocumentUpdate runs a PUT or PATCH of a document: lock, rules, save, answer.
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

use OCA\Dossiq\Controller\Support\DrcDocumentUpdate;
use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Tests for DrcDocumentUpdate.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Support\MapsZgwRows::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioUpdateRun::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
class DrcDocumentUpdateTest extends TestCase {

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
	 * The business rules.
	 *
	 * @var ZgwBusinessRulesServiceInterface&MockObject
	 */
	private ZgwBusinessRulesServiceInterface $rules;

	/**
	 * The helper under test.
	 *
	 * @var DrcDocumentUpdate
	 */
	private DrcDocumentUpdate $update;

	/**
	 * Build the helper over a store holding one locked document.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$this->store = new DrcFakeObjectService();
		$this->store->objects['doc-1'] = ['id' => 'doc-1', 'title' => 'old', 'locked' => true, 'lockId' => 'abc'];

		$this->rules = $this->createMock(originalClassName: ZgwBusinessRulesServiceInterface::class);

		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(value: $this->store);
		$this->zgwService->method('loadMappingConfig')->willReturn(value: ['sourceRegister' => '5', 'sourceSchema' => '7']);
		$this->resourcesOf($this->zgwService)->method('rules')->willReturn(value: $this->rules);
		$this->mappingOf($this->zgwService)->method('inboundEntity')->willReturn(value: new \stdClass());
		$this->mappingOf($this->zgwService)->method('outboundEntity')->willReturn(value: new \stdClass());
		$this->mappingOf($this->zgwService)->method('inbound')->willReturnCallback(
			callback: static fn (array $body): array => ['title' => $body['titel'] ?? null]
		);
		$this->mappingOf($this->zgwService)->method('outbound')->willReturnCallback(
			callback: static fn (array $objectData, ZgwOutboundMapping $outbound): array => [
				'url' => $outbound->baseUrl . '/' . $objectData['id'],
				'titel' => $objectData['title'],
			]
		);
		$this->partsOf($this->zgwService)->method('baseUrl')->willReturn(value: 'https://x/documenten/api/v1/enkelvoudiginformatieobjecten');

		$this->update = new DrcDocumentUpdate(
			zgwService: $this->zgwService,
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $l10n,
			objects: new MappedObjectCalls(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
	}//end setUp()

	/**
	 * An update that names the wrong lock is refused before the rules run and nothing is saved.
	 *
	 * @return void
	 */
	public function testAWrongLockIsRefusedBeforeTheRules(): void {
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['titel' => 'new', 'lock' => 'nope']);
		$this->rules->expects($this->never())->method('validate');

		$response = $this->update->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: true);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'incorrect-lock-id', actual: $response->getData()['invalidParams'][0]['code']);
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testAWrongLockIsRefusedBeforeTheRules()

	/**
	 * The rules' refusal is answered with its status.
	 *
	 * @return void
	 */
	public function testTheRulesRefusalIsAnswered(): void {
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: ['titel' => 'new', 'lock' => 'abc']);
		$this->answersOf($this->zgwService)->method('validationError')->willReturn(value: ['detail' => 'refused']);
		$this->rules->method('validate')->willReturn(value: ['valid' => false, 'status' => 400]);

		$response = $this->update->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: false);

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'refused'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testTheRulesRefusalIsAnswered()

	/**
	 * An accepted PATCH is validated as a partial update, saved keeping the lock, announced and answered.
	 *
	 * @return void
	 */
	public function testAnAcceptedUpdateIsSavedAnnouncedAndAnswered(): void {
		$body = ['titel' => 'new', 'lock' => 'abc'];
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: $body);
		$this->rules->expects($this->once())->method('validate')
			->with(ZgwWriteCheckArguments::startsWith('documenten', 'enkelvoudiginformatieobjecten', 'partial_update', $body))
			->willReturn(value: ['valid' => true, 'enrichedBody' => $body]);
		$this->notificationsOf($this->zgwService)->expects($this->once())->method('publish')
			->with('documenten', 'enkelvoudiginformatieobjecten', 'https://x/documenten/api/v1/enkelvoudiginformatieobjecten/doc-1', 'update');

		$response = $this->update->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: true);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'new', actual: $response->getData()['titel']);
		$this->assertSame(expected: 'abc', actual: $this->store->objects['doc-1']['lockId']);
		$this->assertTrue(condition: $this->store->objects['doc-1']['locked']);
	}//end testAnAcceptedUpdateIsSavedAnnouncedAndAnswered()

	/**
	 * Drc-007b/c: an update whose body names no status keeps the document's lifecycle state.
	 *
	 * OpenRegister refuses an empty lifecycle value, so an absent ZGW `status` is written back as the stored one.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutAStatusKeepsTheStoredOne(): void {
		$this->store->objects['doc-1']['status'] = 'in_bewerking';
		$body = ['titel' => 'new', 'lock' => 'abc'];
		$this->partsOf($this->zgwService)->method('body')->willReturn(value: $body);
		$this->rules->method('validate')->willReturn(value: ['valid' => true, 'enrichedBody' => $body]);

		$response = $this->update->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: false);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'in_bewerking', actual: $this->store->saves[0]['object']['status']);
	}//end testAnUpdateWithoutAStatusKeepsTheStoredOne()

	/**
	 * Without OpenRegister the update answers the service's unavailable response.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceTheUpdateIsUnavailable(): void {
		$zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($zgwService)->method('objectService')->willReturn(value: null);
		$this->answersOf($zgwService)->method('unavailable')->willReturn(value: new JSONResponse(data: [], statusCode: Http::STATUS_SERVICE_UNAVAILABLE));

		$update = new DrcDocumentUpdate(
			zgwService: $zgwService,
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			objects: new MappedObjectCalls(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgwService)
		);

		$response = $update->update(resource: 'enkelvoudiginformatieobjecten', uuid: 'doc-1', partial: false);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
	}//end testWithoutAnObjectServiceTheUpdateIsUnavailable()
}//end class
