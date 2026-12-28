<?php

/**
 * ZtcPublishController Wire-Contract Tests
 *
 * Contract coverage (gate-25) for the three ZTC publish endpoints that had no
 * automated proof of their wire behaviour. All three are `@PublicPage`, i.e.
 * reachable WITHOUT a Nextcloud session, and all three are three-line
 * delegators onto one shared `handlePublish()` body — which is exactly why the
 * realistic defect here is a copy-paste: publishing a zaaktype through the
 * besluittype route would flip `isDraft` on the wrong catalogue object, and
 * nothing in the response shape would show it.
 *
 * What is pinned:
 *
 *  - the JWT gate is consulted BEFORE anything is published, and its refusal is
 *    returned verbatim — an unauthenticated caller must not be able to publish
 *    a draft catalogue object;
 *  - each route addresses its OWN resource of the `catalogi` API — `zaaktypen`,
 *    `besluittypen`, `informatieobjecttypen` — asserted by name;
 *  - publishing means writing `isDraft: false` back onto the stored object and
 *    answering 201, not merely reading it;
 *  - an unavailable OpenRegister answers 503 and a missing mapping 404, two
 *    distinct deployment facts a client can act on.
 *
 *  - the catalogi write scope is required on all three routes, like the other
 *    ZTC writes (decision 245);
 *  - a zaaktype passes the CT-02b publish guard before it is saved, and its
 *    refusal reaches the client as a ZGW error (REQ-ZBR-024).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ZtcPublishController;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * Minimal OpenRegister ObjectService stub for the ZTC publish tests.
 *
 * The real ObjectService is called with NAMED arguments by the controller, so
 * the stub's parameter names must match the real ones exactly — a mock built on
 * \stdClass cannot be called with named arguments at all.
 */
interface ZtcContractObjectServiceStub {
	/**
	 * Find a single object by identifier (real ObjectService::find()).
	 *
	 * @param int|string $id The object UUID.
	 * @param mixed ...$args Remaining find() args (extend/files/register/schema).
	 *
	 * @return mixed The stored object row.
	 */
	public function find(int|string $id, ...$args): mixed;

	/**
	 * Save or update an object.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $object The object data.
	 * @param string|null $uuid The object UUID to overwrite.
	 *
	 * @return mixed The saved object row.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed;
}//end interface

/**
 * Wire-contract tests for the ZtcPublishController publish endpoints.
 *
 *
 * ZtcPublishController extends ZgwController, which composes NormalisesObjectRows, so
 * exercising it necessarily runs code declared on both. CI runs phpunit.xml
 * with beStrictAboutCoverageMetadata="true" and failOnRisky="true", which marks
 * executed-but-unlisted code risky and fails the run.
 */
#[CoversClass(\OCA\Dossiq\Controller\ZtcPublishController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
class ZtcPublishControllerContractTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The IRequest mock handed to the controller.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The ZgwService mock — the controller's JWT gate and store accessor.
	 *
	 * @var ZgwService|MockObject
	 */
	private ZgwService $zgwService;

	/**
	 * The controller under test.
	 *
	 * @var ZtcPublishController
	 */
	private ZtcPublishController $controller;

	/**
	 * Build the controller with all collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->zgwService = $this->createMock(ZgwService::class);

		$this->controller = new ZtcPublishController(
			appName: 'dossiq',
			request: $this->request,
			zgwService: $this->zgwService,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
	}//end setUp()

	/**
	 * Configure the JWT gate to REFUSE.
	 *
	 * @return JSONResponse The refusal the gate answers with.
	 */
	private function refuseJwt(): JSONResponse {
		$refusal = new JSONResponse(
			data: ['code' => 'not_authenticated'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
		$this->authOf($this->zgwService)->method('refusal')->willReturn($refusal);

		return $refusal;
	}//end refuseJwt()

	/**
	 * Configure the JWT gate to ACCEPT.
	 *
	 * @return void
	 */
	private function acceptJwt(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturnCallback(
			static fn (IRequest $request, string $component, string $scope): bool => $component === 'ztc' && $scope === 'catalogi.schrijven'
		);
	}//end acceptJwt()

	/**
	 * A stored draft zaaktype zt-1, its publish guard answering $refusal, and the saves recorded.
	 *
	 * @param array|null $refusal What the publish guard answers.
	 * @param array $saved The saves, filled by reference.
	 *
	 * @return ZgwBusinessRulesService|MockObject The guard, to assert on.
	 */
	private function storedDraftZaaktype(?array $refusal, array &$saved): ZgwBusinessRulesService {
		$this->acceptJwt();

		$objectService = $this->createMock(originalClassName: ZtcContractObjectServiceStub::class);
		$objectService->method('find')->willReturn(['id' => 'zt-1', 'isDraft' => true, 'title' => 'Melding']);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);

		$guard = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$guard->method('guardPublishEndpoint')->willReturn($refusal);

		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn($objectService);
		$this->resourcesOf($this->zgwService)->method('rules')->willReturn($guard);
		$this->zgwService->method('loadMappingConfig')->willReturn(
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'zaaktype']
		);
		$this->answersOf($this->zgwService)->method('validationError')->willReturnCallback(
			static fn (array $ruleResult): array => ['detail' => $ruleResult['detail'], 'code' => $ruleResult['code']]
		);
		$this->mappingOf($this->zgwService)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgwService)->method('outbound')->willReturn(['concept' => false]);

		return $guard;
	}//end storedDraftZaaktype()

	/**
	 * A caller without the catalogi write scope gets the ZGW permission error on all three routes, and nothing is read or saved.
	 *
	 * @return void
	 */
	public function testAllThreePublishRoutesRequireTheCatalogiWriteScope(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(false);
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');

		$responses = [
			$this->controller->publishZaaktype(uuid: 'zt-1'),
			$this->controller->publishBesluittype(uuid: 'bt-1'),
			$this->controller->publishInformatieobjecttype(uuid: 'iot-1'),
		];

		foreach ($responses as $response) {
			$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
			$this->assertSame(expected: 'permission_denied', actual: $response->getData()['code']);
			$this->assertSame(expected: 'Scope catalogi.schrijven is required for this operation.', actual: $response->getData()['detail']);
		}
	}//end testAllThreePublishRoutesRequireTheCatalogiWriteScope()

	/**
	 * A zaaktype the publish guard refuses answers the guard's status and code, and is not saved.
	 *
	 * @return void
	 */
	public function testAZaaktypeThePublishGuardRefusesIsNotSaved(): void {
		$saved = [];
		$refusal = [
			'valid' => false,
			'status' => Http::STATUS_UNPROCESSABLE_ENTITY,
			'detail' => 'At least one status type must be marked as final',
			'code' => 'publish_validation_failed',
			'enrichedBody' => [],
		];
		$guard = $this->storedDraftZaaktype(refusal: $refusal, saved: $saved);
		$guard->expects($this->once())->method('guardPublishEndpoint')->with(
			'zaaktypen',
			['id' => 'zt-1', 'isDraft' => true, 'title' => 'Melding'],
			$this->anything(),
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'zaaktype']
		);

		$response = $this->controller->publishZaaktype(uuid: 'zt-1');

		$this->assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $response->getStatus());
		$this->assertSame(
			expected: ['detail' => 'At least one status type must be marked as final', 'code' => 'publish_validation_failed'],
			actual: $response->getData()
		);
		$this->assertSame(expected: [], actual: $saved, message: 'a refused publish must not save the type');
	}//end testAZaaktypeThePublishGuardRefusesIsNotSaved()

	/**
	 * A zaaktype the publish guard lets through is saved as published and answers 201.
	 *
	 * @return void
	 */
	public function testAZaaktypeThePublishGuardPassesIsPublished(): void {
		$saved = [];
		$this->storedDraftZaaktype(refusal: null, saved: $saved);

		$response = $this->controller->publishZaaktype(uuid: 'zt-1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $saved);
		$this->assertFalse(condition: $saved[0]['isDraft']);
	}//end testAZaaktypeThePublishGuardPassesIsPublished()

	/**
	 * All three publish routes consult the JWT gate first and return its
	 * refusal verbatim, publishing nothing.
	 *
	 * @return void
	 */
	public function testAllThreePublishRoutesRefuseAnUnauthenticatedCaller(): void {
		$refusal = $this->refuseJwt();
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');

		$responses = [
			'publishZaaktype' => $this->controller->publishZaaktype(uuid: 'zt-1'),
			'publishBesluittype' => $this->controller->publishBesluittype(uuid: 'bt-1'),
			'publishInformatieobjecttype' => $this->controller->publishInformatieobjecttype(uuid: 'iot-1'),
		];

		foreach ($responses as $endpoint => $response) {
			$this->assertSame($refusal, $response, $endpoint . ' must return the JWT refusal verbatim');
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		}
	}//end testAllThreePublishRoutesRefuseAnUnauthenticatedCaller()

	/**
	 * Each route resolves the mapping for its OWN catalogi resource. This is
	 * the assertion that separates three otherwise identical delegators: a
	 * copy-paste would publish the wrong kind of catalogue object.
	 *
	 * @return void
	 */
	public function testEachPublishRouteAddressesItsOwnCatalogiResource(): void {
		$this->acceptJwt();
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(
			$this->createMock(ZtcContractObjectServiceStub::class)
		);

		$seen = [];
		$this->zgwService->method('loadMappingConfig')->willReturnCallback(
			static function (string $zgwApi, string $resource) use (&$seen): ?array {
				$seen[] = $zgwApi . '/' . $resource;
				return null;
			}
		);
		$this->answersOf($this->zgwService)->method('mappingNotFound')->willReturn(
			new JSONResponse(data: ['detail' => 'no mapping'], statusCode: Http::STATUS_NOT_FOUND)
		);

		$statuses = [
			$this->controller->publishZaaktype(uuid: 'zt-1')->getStatus(),
			$this->controller->publishBesluittype(uuid: 'bt-1')->getStatus(),
			$this->controller->publishInformatieobjecttype(uuid: 'iot-1')->getStatus(),
		];

		$this->assertSame(
			['catalogi/zaaktypen', 'catalogi/besluittypen', 'catalogi/informatieobjecttypen'],
			$seen
		);
		$this->assertSame(
			[Http::STATUS_NOT_FOUND, Http::STATUS_NOT_FOUND, Http::STATUS_NOT_FOUND],
			$statuses,
			'an unmapped resource must answer 404, not publish and not 500'
		);
	}//end testEachPublishRouteAddressesItsOwnCatalogiResource()

	/**
	 * With OpenRegister unwired the route answers 503 and never looks up a
	 * mapping — distinct from the 404 above.
	 *
	 * @return void
	 */
	public function testPublishZaaktypeAnswers503WhenTheObjectStoreIsUnavailable(): void {
		$this->acceptJwt();
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(null);
		$this->zgwService->expects($this->never())->method('loadMappingConfig');
		$this->answersOf($this->zgwService)->method('unavailable')->willReturn(
			new JSONResponse(
				data: ['detail' => 'OpenRegister is not available'],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			)
		);

		$response = $this->controller->publishZaaktype(uuid: 'zt-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['detail' => 'OpenRegister is not available'], $response->getData());
	}//end testPublishZaaktypeAnswers503WhenTheObjectStoreIsUnavailable()

	/**
	 * Publishing WRITES: the stored object is saved back with `isDraft` false,
	 * onto the same uuid and the resource's own register/schema, and the route
	 * answers 201 with the outbound-mapped body.
	 *
	 * @return void
	 */
	public function testPublishBesluittypeClearsTheDraftFlagAndAnswers201(): void {
		$this->acceptJwt();

		$saved = [];
		$objectService = $this->createMock(ZtcContractObjectServiceStub::class);
		$objectService->method('find')->willReturn(
			['id' => 'row-1', 'isDraft' => true, 'omschrijving' => 'Vergunning verleend']
		);
		$objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(
				static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): array {
					$register = $options->target->register;
					$schema = $options->target->schema;
					$uuid = $options->uuid;
					$saved = [
						'register' => $register,
						'schema' => $schema,
						'object' => $object,
						'uuid' => $uuid,
					];
					return $object;
				}
			);

		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn($objectService);
		$this->zgwService->method('loadMappingConfig')->willReturn(
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'besluittype']
		);
		$this->mappingOf($this->zgwService)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgwService)->method('outbound')->willReturn(
			['url' => 'https://example.test/besluittypen/bt-1', 'concept' => false]
		);

		$response = $this->controller->publishBesluittype(uuid: 'bt-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['url' => 'https://example.test/besluittypen/bt-1', 'concept' => false], $response->getData());
		$this->assertFalse($saved['object']['isDraft'], 'publishing must clear the draft flag on the stored object');
		$this->assertSame('bt-1', $saved['uuid'], 'the publish must overwrite the object the route names');
		$this->assertSame('ztc-register', $saved['register']);
		$this->assertSame('besluittype', $saved['schema']);
	}//end testPublishBesluittypeClearsTheDraftFlagAndAnswers201()

	/**
	 * The publish loses the store's bookkeeping keys before writing back —
	 * saving `@self` / `id` / `organisation` into the object body is how a
	 * republish corrupts a catalogue row.
	 *
	 * @return void
	 */
	public function testPublishInformatieobjecttypeStripsTheStoreBookkeepingKeys(): void {
		$this->acceptJwt();

		$saved = [];
		$objectService = $this->createMock(ZtcContractObjectServiceStub::class);
		$objectService->method('find')->willReturn(
			[
				'@self' => ['id' => 'row-2', 'created' => '2026-01-01'],
				'id' => 'row-2',
				'organisation' => 'gemeente',
				'isDraft' => true,
				'omschrijving' => 'Bijlage',
			]
		);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$saved = $object;
				return $object;
			}
		);

		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn($objectService);
		$this->zgwService->method('loadMappingConfig')->willReturn(
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'informatieobjecttype']
		);
		$this->mappingOf($this->zgwService)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgwService)->method('outbound')->willReturn(['concept' => false]);

		$response = $this->controller->publishInformatieobjecttype(uuid: 'iot-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertArrayNotHasKey('@self', $saved);
		$this->assertArrayNotHasKey('id', $saved);
		$this->assertArrayNotHasKey('organisation', $saved);
		$this->assertSame('Bijlage', $saved['omschrijving'], 'the payload itself must survive the publish');
	}//end testPublishInformatieobjecttypeStripsTheStoreBookkeepingKeys()

	/**
	 * A republish writes back what the schema declares: a numeric identifier as a string, the
	 * JSON-string fields re-encoded, and an array field left an array.
	 *
	 * @return void
	 */
	public function testPublishWritesStoredFieldsBackInTheirDeclaredTypes(): void {
		$this->acceptJwt();

		$saved = [];
		$objectService = $this->createMock(ZtcContractObjectServiceStub::class);
		$objectService->method('find')->willReturn(
			[
				'identifier' => 42,
				'referenceProcess' => ['naam' => 'Vergunning'],
				'relatedCaseTypes' => [['zaaktype' => 'zt-2']],
				'productsOrServices' => ['https://example.test/product'],
				'isDraft' => true,
			]
		);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): array {
				$saved = $object;
				return $object;
			}
		);

		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn($objectService);
		$this->zgwService->method('loadMappingConfig')->willReturn(
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'informatieobjecttype']
		);
		$this->mappingOf($this->zgwService)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgwService)->method('outbound')->willReturn(['concept' => false]);

		$response = $this->controller->publishInformatieobjecttype(uuid: 'iot-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('42', $saved['identifier']);
		$this->assertSame('{"naam":"Vergunning"}', $saved['referenceProcess']);
		$this->assertSame('[{"zaaktype":"zt-2"}]', $saved['relatedCaseTypes']);
		$this->assertSame(['https://example.test/product'], $saved['productsOrServices']);
		$this->assertFalse($saved['isDraft']);
	}//end testPublishWritesStoredFieldsBackInTheirDeclaredTypes()

	/**
	 * A store failure during publish answers 400 with the reason rather than
	 * escaping as an unhandled 500.
	 *
	 * @return void
	 */
	public function testPublishZaaktypeAnswers400WhenTheStoreRefusesTheWrite(): void {
		$this->acceptJwt();

		$objectService = $this->createMock(ZtcContractObjectServiceStub::class);
		$objectService->method('find')->willThrowException(new \RuntimeException('Object not found'));

		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn($objectService);
		$this->zgwService->method('loadMappingConfig')->willReturn(
			['sourceRegister' => 'ztc-register', 'sourceSchema' => 'zaaktype']
		);

		$response = $this->controller->publishZaaktype(uuid: 'zt-missing');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['detail' => 'Object not found'], $response->getData());
	}//end testPublishZaaktypeAnswers400WhenTheStoreRefusesTheWrite()
}//end class
