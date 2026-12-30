<?php

/**
 * The catalogue list, create, parent-draft and audit-trail paths of ZtcController.
 *
 * Covers what the write-gate golden leaves out: a list answer passed through
 * when it is not a page, a page filtered by datumGeldigheid and stripped of
 * references to unpublished types, a zaaktype-informatieobjecttype created by
 * omschrijving, a created zaaktype re-answered with its cross-references,
 * the parent zaaktype's draft state read from the stored object on update,
 * and the audit-trail endpoints behind the JWT check.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ZtcController;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * The catalogue endpoints' list, create, parent-draft and audit-trail answers.
 *
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\ZtcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ValidityDateFilter::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcTypeNameResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcCrossReferenceEnricher::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcRelatedTypeLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcUrlValidityFilter::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcStoredUuidUrls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class ZtcControllerCoverageTest extends TestCase {

	use StubsZgwServiceParts;
	/**
	 * A besluittype uuid the object store holds as a concept.
	 *
	 * @var string
	 */
	private const DRAFT_BT = '11111111-2222-3333-4444-555555555555';

	/**
	 * The request every call carries.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The ZGW service double.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgw;

	/**
	 * The parent zaaktype state answers.
	 *
	 * @var ZgwParentStateResolver&MockObject
	 */
	private ZgwParentStateResolver $parentState;

	/**
	 * Reaches the object store.
	 *
	 * @var OpenRegisterBridge&MockObject
	 */
	private OpenRegisterBridge $bridge;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getServerProtocol')->willReturn('https');
		$this->request->method('getServerHost')->willReturn('nc.example');
		$this->zgw = $this->createMock(ZgwServiceInterface::class);
		$this->bridge = $this->createMock(OpenRegisterBridge::class);
		$this->parentState = $this->createMock(ZgwParentStateResolver::class);
	}//end setUp()

	/**
	 * The object store the controller reads through the bridge.
	 *
	 * @param object|null $store The store.
	 *
	 * @return void
	 */
	private function stubStore(?object $store): void {
		$this->bridge->method('objectService')->willReturn($store);
	}//end stubStore()

	/**
	 * A JWT refusal answers the list, before the store is asked.
	 *
	 * @return void
	 */
	public function testIndexAnswersTheJwtRefusal(): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: 403);
		$this->authOf($this->zgw)->method('refusal')->with($this->request)->willReturn($refusal);
		$this->resourcesOf($this->zgw)->expects(self::never())->method('index');

		self::assertSame(expected: $refusal, actual: $this->controller()->index(resource: 'zaaktypen'));
	}//end testIndexAnswersTheJwtRefusal()

	/**
	 * A failed list, and a list answer that is not a page, pass through unchanged.
	 *
	 * @return void
	 */
	public function testIndexPassesAFailureAndANonPageThrough(): void {
		$failed = new JSONResponse(data: ['detail' => 'boom'], statusCode: 500);
		$noResults = new JSONResponse(data: ['count' => 0], statusCode: 200);
		$scalarResults = new JSONResponse(data: ['results' => 'x'], statusCode: 200);
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->resourcesOf($this->zgw)->expects(self::exactly(count: 3))->method('index')
			->with($this->request, 'catalogi', 'statustypen')
			->willReturnOnConsecutiveCalls($failed, $noResults, $scalarResults);

		$controller = $this->controller();
		self::assertSame(expected: $failed, actual: $controller->index(resource: 'statustypen'));
		self::assertSame(expected: $noResults, actual: $controller->index(resource: 'statustypen'));
		self::assertSame(expected: $scalarResults, actual: $controller->index(resource: 'statustypen'));
	}//end testIndexPassesAFailureAndANonPageThrough()

	/**
	 * With datumGeldigheid only the results valid on that date stay, and the count follows.
	 *
	 * @return void
	 */
	public function testIndexFiltersByValidityDate(): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key): ?string => match ($key) {
				'datumGeldigheid' => '2024-06-01',
				default => null,
			}
		);
		$valid = ['url' => 'a', 'startValidity' => '2024-01-01', 'endValidity' => '2024-12-31'];
		$notYet = ['url' => 'b', 'startValidity' => '2024-07-01'];
		$ended = ['url' => 'c', 'startValidity' => '2023-01-01', 'endValidity' => '2024-05-31'];
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->resourcesOf($this->zgw)->method('index')->willReturn(
			new JSONResponse(data: ['count' => 3, 'next' => null, 'results' => [$valid, $notYet, $ended]], statusCode: 200)
		);

		$response = $this->controller()->index(resource: 'statustypen');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['count' => 1, 'next' => null, 'results' => [$valid]], actual: $response->getData());
	}//end testIndexFiltersByValidityDate()

	/**
	 * A zaaktypen page drops references to a besluittype that is still a concept; no date keeps every result.
	 *
	 * @return void
	 */
	public function testIndexDropsReferencesToUnpublishedTypes(): void {
		$this->request->method('getParam')->willReturn('');
		$store = new ZtcCoverageObjectServiceStub(rows: [self::DRAFT_BT => ['isDraft' => true]]);
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->stubStore($store);
		$this->zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => 'r-1', 'sourceSchema' => 's-bt']);
		$item = ['url' => 'zt', 'besluittypen' => ['https://nc.example/besluittypen/' . self::DRAFT_BT, 'not-a-url']];
		$this->resourcesOf($this->zgw)->method('index')->willReturn(
			new JSONResponse(data: ['count' => 2, 'results' => [$item, ['url' => 'zt-2']]], statusCode: 200)
		);

		$response = $this->controller()->index(resource: 'zaaktypen');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(
			expected: ['count' => 2, 'results' => [['url' => 'zt', 'besluittypen' => []], ['url' => 'zt-2']]],
			actual: $response->getData()
		);
		self::assertSame(expected: [[self::DRAFT_BT, 'r-1', 's-bt']], actual: $store->finds);
	}//end testIndexDropsReferencesToUnpublishedTypes()

	/**
	 * A zaaktype-informatieobjecttype names its informatieobjecttype by omschrijving; the uuid is written back
	 * into the body before the create reaches the store with the parent zaaktype's draft state.
	 *
	 * @return void
	 */
	public function testCreatingAZiotResolvesTheInformatieobjecttypeByName(): void {
		$this->allow();
		$body = ['zaaktype' => 'zt-url', 'informatieobjecttype' => 'Bijlage'];
		$store = new ZtcCoverageObjectServiceStub(rows: [], search: ['total' => 1, 'results' => [['id' => 'iot-uuid']]]);
		$this->partsOf($this->zgw)->method('body')->with($this->request)->willReturn($body);
		$this->stubStore($store);
		$this->parentState->expects(self::once())->method('resolveParentZaaktypeDraftFromBody')
			->with($store, 'zaaktype-informatieobjecttypen', $body)->willReturn(true);
		$this->zgw->method('loadMappingConfig')->with('catalogi', 'informatieobjecttypen')
			->willReturn(['sourceRegister' => 'r-1', 'sourceSchema' => 's-iot']);
		$this->partsOf($this->zgw)->expects(self::once())->method('replaceField')->with('informatieobjecttype', 'iot-uuid');
		$answer = new JSONResponse(data: ['url' => 'ziot'], statusCode: 201);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('create')
			->with(new ResourceRoute(request: $this->request, api: 'catalogi', resource: 'zaaktype-informatieobjecttypen'), null, true, true)
			->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->create(resource: 'zaaktype-informatieobjecttypen'));
		self::assertSame(expected: [['name' => 'Bijlage', '_limit' => 1]], actual: $store->searches);
	}//end testCreatingAZiotResolvesTheInformatieobjecttypeByName()

	/**
	 * A created zaaktype is answered anew with 201; a refused one passes through.
	 *
	 * @return void
	 */
	public function testACreatedZaaktypeIsReAnsweredAndARefusalPassesThrough(): void {
		$this->allow();
		$this->partsOf($this->zgw)->method('body')->willReturn(['omschrijving' => 'A']);
		$this->parentState->method('resolveParentZaaktypeDraftFromBody')->willReturn(null);
		$this->partsOf($this->zgw)->expects(self::never())->method('replaceField');
		$created = new JSONResponse(data: ['url' => 'zt', 'omschrijving' => 'A'], statusCode: 201);
		$refused = new JSONResponse(data: ['detail' => 'invalid'], statusCode: 400);
		$this->resourcesOf($this->zgw)->method('create')->willReturnOnConsecutiveCalls($created, $refused);

		$controller = $this->controller();
		$response = $controller->create(resource: 'zaaktypen');

		self::assertNotSame(expected: $created, actual: $response);
		self::assertSame(expected: [201, ['url' => 'zt', 'omschrijving' => 'A']], actual: [$response->getStatus(), $response->getData()]);
		self::assertSame(expected: $refused, actual: $controller->create(resource: 'zaaktypen'));
	}//end testACreatedZaaktypeIsReAnsweredAndARefusalPassesThrough()

	/**
	 * An update reads the stored object and hands the parent zaaktype's draft state to the store.
	 *
	 * @return void
	 */
	public function testAnUpdateReadsTheParentDraftFromTheStoredObject(): void {
		$this->allow();
		$store = new ZtcCoverageObjectServiceStub(rows: ['st-1' => ['caseType' => 'zt-1']]);
		$this->stubStore($store);
		$this->zgw->method('loadMappingConfig')->with('catalogi', 'statustypen')
			->willReturn(['sourceRegister' => 'r-1', 'sourceSchema' => 's-st']);
		$this->parentState->expects(self::once())->method('resolveParentZaaktypeDraft')
			->with($store, 'statustypen', ['caseType' => 'zt-1'])->willReturn(false);
		$answer = new JSONResponse(data: ['url' => 'st'], statusCode: 200);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('update')
			->with(new ResourceRoute(request: $this->request, api: 'catalogi', resource: 'statustypen', uuid: 'st-1'), true, false)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->patch(resource: 'statustypen', uuid: 'st-1'));
		self::assertSame(expected: [['st-1', 'r-1', 's-st']], actual: $store->finds);
	}//end testAnUpdateReadsTheParentDraftFromTheStoredObject()

	/**
	 * A stored object that cannot be read leaves the parent draft state unknown.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoredObjectLeavesTheParentDraftUnknown(): void {
		$this->allow();
		$this->stubStore(new ZtcCoverageObjectServiceStub(rows: []));
		$this->zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => 'r-1', 'sourceSchema' => 's-st']);
		$this->parentState->expects(self::never())->method('resolveParentZaaktypeDraft');
		$answer = new JSONResponse(data: [], statusCode: 204);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('destroy')
			->with(new ResourceRoute(request: $this->request, api: 'catalogi', resource: 'statustypen', uuid: 'gone'), null)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->destroy(resource: 'statustypen', uuid: 'gone'));
	}//end testAnUnreadableStoredObjectLeavesTheParentDraftUnknown()

	/**
	 * The audit-trail endpoints reach the store with the catalogi register behind a valid token.
	 *
	 * @return void
	 */
	public function testTheAuditTrailReachesTheStore(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$list = new JSONResponse(data: [['uuid' => 'a-1']], statusCode: 200);
		$entry = new JSONResponse(data: ['uuid' => 'a-1'], statusCode: 200);
		$this->auditOf($this->zgw)->expects(self::once())->method('listAnswer')
			->with($this->request, 'catalogi', 'zaaktypen', 'zt-1')->willReturn($list);
		$this->auditOf($this->zgw)->expects(self::once())->method('entryAnswer')
			->with($this->request, 'catalogi', 'zaaktypen', 'zt-1', 'a-1')->willReturn($entry);

		$controller = $this->controller();
		self::assertSame(expected: $list, actual: $controller->audittrailIndex(resource: 'zaaktypen', uuid: 'zt-1'));
		self::assertSame(expected: $entry, actual: $controller->audittrailShow(resource: 'zaaktypen', uuid: 'zt-1', auditUuid: 'a-1'));
	}//end testTheAuditTrailReachesTheStore()

	/**
	 * Without a valid token the audit trail answers the refusal and reads nothing.
	 *
	 * @return void
	 */
	public function testTheAuditTrailAnswersTheJwtRefusal(): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: 403);
		$this->authOf($this->zgw)->method('refusal')->willReturn($refusal);
		$this->auditOf($this->zgw)->expects(self::never())->method('listAnswer');
		$this->auditOf($this->zgw)->expects(self::never())->method('entryAnswer');

		$controller = $this->controller();
		self::assertSame(expected: $refusal, actual: $controller->audittrailIndex(resource: 'zaaktypen', uuid: 'zt-1'));
		self::assertSame(expected: $refusal, actual: $controller->audittrailShow(resource: 'zaaktypen', uuid: 'zt-1', auditUuid: 'a-1'));
	}//end testTheAuditTrailAnswersTheJwtRefusal()

	/**
	 * A consumer that passes the JWT and holds the write scope.
	 *
	 * @return void
	 */
	private function allow(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->method('hasScope')->willReturn(true);
	}//end allow()

	/**
	 * The controller over the doubles.
	 *
	 * @return ZtcController The controller.
	 */
	private function controller(): ZtcController {
		return new ZtcController(appName: 'dossiq', request: $this->request, zgwService: $this->zgw, parentState: $this->parentState, logger: $this->createMock(LoggerInterface::class), openRegister: $this->bridge);
	}//end controller()
}//end class

/**
 * An OpenRegister ObjectService boundary double: reads rows by id and answers searches.
 */
class ZtcCoverageObjectServiceStub {
	/**
	 * Every find, as [id, register, schema].
	 *
	 * @var array<int, array{0: string, 1: mixed, 2: mixed}>
	 */
	public array $finds = [];

	/**
	 * Every search's request parameters.
	 *
	 * @var array<int, array>
	 */
	public array $searches = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, array> $rows   The stored rows by id; any other id is not found.
	 * @param array                $search The answer to every search.
	 */
	public function __construct(
		private readonly array $rows,
		private readonly array $search = ['total' => 0, 'results' => []],
	) {
	}//end __construct()

	/**
	 * Read one row.
	 *
	 * @param string $id      The id.
	 * @param object $options The find options.
	 *
	 * @return array The row.
	 *
	 * @throws \RuntimeException When the row does not exist.
	 */
	public function find(string $id, object $options): array {
		$this->finds[] = [$id, $options->register, $options->schema];
		if (isset($this->rows[$id]) === false) {
			throw new \RuntimeException('Not found');
		}

		return $this->rows[$id];
	}//end find()

	/**
	 * Build a search query.
	 *
	 * @param array $requestParams The parameters.
	 * @param mixed $register      The register.
	 * @param mixed $schema        The schema.
	 *
	 * @return array The query.
	 */
	public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array {
		$this->searches[] = $requestParams;
		return $requestParams + ['register' => $register, 'schema' => $schema];
	}//end buildSearchQuery()

	/**
	 * Run a search.
	 *
	 * @param array $query         The query.
	 * @param bool  $_rbac         Whether RBAC applies.
	 * @param bool  $_multitenancy Whether multitenancy applies.
	 *
	 * @return array The page.
	 */
	public function searchObjectsPaginated(array $query, bool $_rbac = true, bool $_multitenancy = true): array {
		return $this->search;
	}//end searchObjectsPaginated()
}//end class
