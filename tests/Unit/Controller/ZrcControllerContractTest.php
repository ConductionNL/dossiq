<?php

/**
 * ZrcController Wire-Contract Tests
 *
 * Contract coverage for the eight publicly-reachable ZRC endpoints that had no
 * automated proof of their wire behaviour (gate-25). Every endpoint in this
 * controller is annotated `@PublicPage`, i.e. it is reachable WITHOUT a
 * Nextcloud session, and its only gatekeeper is the ZGW JWT that
 * `ZgwService::validateJwtAuth()` inspects plus a per-operation OAuth-style
 * scope. Those two facts are the contract these tests pin:
 *
 *  - an unauthenticated caller gets the JWT error verbatim, never the payload;
 *  - a caller WITHOUT the operation's scope gets 403, and the scope demanded is
 *    the specific one the ZGW standard assigns to that operation
 *    (`zaken.bijwerken` for writes to a sub-resource, `zaken.verwijderen` for a
 *    delete) — a copy-paste of the wrong scope name is the realistic defect in
 *    six near-identical delegators;
 *  - the delegating endpoints address the `zaakeigenschappen` resource of the
 *    `zaken` API, not some neighbouring resource;
 *  - `zoek` answers 201 rather than the 200 its own delegate returns, as the
 *    ZGW specification requires for the search operation.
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

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Controller\ZrcNestedController;
use OCA\Dossiq\Service\Archival\ArchivalNominationDeriver;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

/**
 * Wire-contract tests for ZrcController.
 *
 *
 * The ZGW controllers inherit from ZgwController, which in turn composes the
 * NormalisesObjectRows trait, so exercising this controller necessarily runs
 * code declared on both. CI runs phpunit.xml with
 * beStrictAboutCoverageMetadata="true" and failOnRisky="true", which marks
 * executed-but-unlisted code risky and fails the run — so both are declared as
 * used rather than covered.
 */
#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\ZrcNestedController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseDecisions::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcPermissionDenied::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
class ZrcControllerContractTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;
	use MakesCaseDateNormaliser;


	/**
	 * The IRequest mock handed to the controller.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The ZgwService mock — the controller's only gatekeeper and delegate.
	 *
	 * @var ZgwService|MockObject
	 */
	private ZgwService $zgwService;

	/**
	 * The IL10N mock used by the permission-denied response.
	 *
	 * @var IL10N|MockObject
	 */
	private IL10N $l10n;

	/**
	 * The CaseRelationService mock.
	 *
	 * @var CaseRelationService|MockObject
	 */
	private CaseRelationService $caseRelationService;

	/**
	 * The controller under test.
	 *
	 * @var ZrcController
	 */
	private ZrcController $controller;

	/**
	 * The nested routes controller over the controller under test (slice 8zr4).
	 *
	 * @var ZrcNestedController
	 */
	private ZrcNestedController $nested;

	/**
	 * Build the controller with all collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->zgwService = $this->createMock(ZgwService::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->caseRelationService = $this->createMock(CaseRelationService::class);

		$this->l10n->method('t')->willReturnArgument(0);

		$this->controller = ZrcControllerOver::build(
			request: $this->request,
			zgwService: $this->zgwService,
			l10n: $this->l10n,
			caseRelationService: $this->caseRelationService,
			statusEffects: $this->createMock(ZrcStatusEffects::class),
			joinHoming: $this->createMock(originalClassName: DocumentJoinHoming::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
		$this->nested = new ZrcNestedController(
			request: $this->request,
			zgwService: $this->zgwService,
			zaken: $this->controller,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
	}//end setUp()

	/**
	 * Configure the JWT gate to REFUSE with the supplied status.
	 *
	 * @param int $status The HTTP status the JWT gate answers with.
	 *
	 * @return void
	 */
	private function refuseJwt(int $status = Http::STATUS_UNAUTHORIZED): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(
			new JSONResponse(data: ['detail' => 'JWT missing'], statusCode: $status)
		);
	}//end refuseJwt()

	/**
	 * Configure the JWT gate to ACCEPT (validateJwtAuth returns null).
	 *
	 * @return void
	 */
	private function acceptJwt(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
	}//end acceptJwt()

	/**
	 * The Zaken path shows zaakeigenschap `e-1` as one of zaak `zaak-1`, as the nested write routes read it first.
	 *
	 * @return void
	 */
	private function showZaakeigenschapOfZaak1(): void {
		$this->resourcesOf($this->zgwService)->method('show')
			->with($this->request, 'zaken', 'zaakeigenschappen', 'e-1')
			->willReturn(new JSONResponse(data: ['url' => 'https://example.test/e-1', 'zaak' => 'https://example.test/zaken/v1/zaken/zaak-1']));
	}//end showZaakeigenschapOfZaak1()

	/**
	 * Every anonymous-reachable endpoint must return the JWT gate's refusal.
	 *
	 * This is the single most important property of the controller: all eight
	 * routes are `@PublicPage`, so if any of them ran its body before consulting
	 * `validateJwtAuth()` it would serve zaak data to an unauthenticated caller.
	 *
	 * @return void
	 */
	public function testAllZaakSubResourceEndpointsRefuseAnUnauthenticatedCaller(): void {
		$this->refuseJwt();

		$responses = [
			'zaakeigenschappenIndex' => $this->nested->zaakeigenschappenIndex(zaakUuid: 'zaak-1'),
			'zaakeigenschappenCreate' => $this->nested->zaakeigenschappenCreate(zaakUuid: 'zaak-1'),
			'zaakeigenschappenShow' => $this->nested->zaakeigenschappenShow(zaakUuid: 'zaak-1', uuid: 'e-1'),
			'zaakeigenschappenUpdate' => $this->nested->zaakeigenschappenUpdate(zaakUuid: 'zaak-1', uuid: 'e-1'),
			'zaakeigenschappenPatch' => $this->nested->zaakeigenschappenPatch(zaakUuid: 'zaak-1', uuid: 'e-1'),
			'zaakeigenschappenDestroy' => $this->nested->zaakeigenschappenDestroy(zaakUuid: 'zaak-1', uuid: 'e-1'),
			'zaakbesluitenIndex' => $this->nested->zaakbesluitenIndex(zaakUuid: 'zaak-1'),
			'zoek' => $this->controller->zoek(),
		];

		foreach ($responses as $endpoint => $response) {
			// `zoek` re-wraps its delegate's payload and is documented to answer
			// 201 — but it must not turn a REFUSAL into a success payload, so
			// its refusal carries the delegate's error body through.
			if ($endpoint === 'zoek') {
				$this->assertSame(
					['detail' => 'JWT missing'],
					$response->getData(),
					'zoek must carry the JWT refusal body through, not an empty result set'
				);
				continue;
			}

			$this->assertSame(
				Http::STATUS_UNAUTHORIZED,
				$response->getStatus(),
				$endpoint . ' must return the JWT gate refusal, not its payload'
			);
		}
	}//end testAllZaakSubResourceEndpointsRefuseAnUnauthenticatedCaller()

	/**
	 * zaakeigenschappenIndex delegates to the zaken API's zaakeigenschappen
	 * resource and returns the handler's response untouched.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenIndexDelegatesToTheZaakeigenschappenResource(): void {
		$this->acceptJwt();
		$expected = new JSONResponse(data: [['url' => 'https://example.test/e-1']]);

		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('index')
			->with($this->request, 'zaken', 'zaakeigenschappen')
			->willReturn($expected);

		$response = $this->nested->zaakeigenschappenIndex(zaakUuid: 'zaak-1');

		$this->assertSame($expected, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testZaakeigenschappenIndexDelegatesToTheZaakeigenschappenResource()

	/**
	 * zaakeigenschappenShow delegates with the sub-resource uuid, NOT the zaak
	 * uuid — transposing the two is the realistic defect on a two-uuid route.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenShowDelegatesWithTheSubResourceUuid(): void {
		$this->acceptJwt();
		$expected = new JSONResponse(data: ['url' => 'https://example.test/e-1', 'zaak' => 'https://example.test/zaken/v1/zaken/zaak-1']);

		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('show')
			->with($this->request, 'zaken', 'zaakeigenschappen', 'eigenschap-9')
			->willReturn($expected);

		$response = $this->nested->zaakeigenschappenShow(zaakUuid: 'zaak-1', uuid: 'eigenschap-9');

		$this->assertSame($expected, $response);
	}//end testZaakeigenschappenShowDelegatesWithTheSubResourceUuid()

	/**
	 * Creating a zaakeigenschap demands `zaken.bijwerken`, not
	 * `zaken.aanmaken` — the latter is reserved for creating a zaak itself.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenCreateDemandsTheBijwerkenScopeAndRefusesWithout(): void {
		$this->acceptJwt();

		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'zrc', 'zaken.bijwerken')
			->willReturn(false);

		$response = $this->nested->zaakeigenschappenCreate(zaakUuid: 'zaak-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('permission_denied', $response->getData()['code']);
	}//end testZaakeigenschappenCreateDemandsTheBijwerkenScopeAndRefusesWithout()

	/**
	 * Updating a zaakeigenschap demands `zaken.bijwerken`.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenUpdateDemandsTheBijwerkenScopeAndRefusesWithout(): void {
		$this->acceptJwt();

		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'zrc', 'zaken.bijwerken')
			->willReturn(false);

		$this->showZaakeigenschapOfZaak1();

		$response = $this->nested->zaakeigenschappenUpdate(zaakUuid: 'zaak-1', uuid: 'e-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('permission_denied', $response->getData()['code']);
	}//end testZaakeigenschappenUpdateDemandsTheBijwerkenScopeAndRefusesWithout()

	/**
	 * Patching a zaakeigenschap demands `zaken.bijwerken`.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenPatchDemandsTheBijwerkenScopeAndRefusesWithout(): void {
		$this->acceptJwt();

		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'zrc', 'zaken.bijwerken')
			->willReturn(false);

		$this->showZaakeigenschapOfZaak1();

		$response = $this->nested->zaakeigenschappenPatch(zaakUuid: 'zaak-1', uuid: 'e-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('permission_denied', $response->getData()['code']);
	}//end testZaakeigenschappenPatchDemandsTheBijwerkenScopeAndRefusesWithout()

	/**
	 * Deleting a zaakeigenschap demands `zaken.verwijderen` — a DIFFERENT scope
	 * from the write operations above. A delete accepted on a write scope is a
	 * privilege escalation, so the scope name is asserted, not just the 403.
	 *
	 * @return void
	 */
	public function testZaakeigenschappenDestroyDemandsTheVerwijderenScopeAndRefusesWithout(): void {
		$this->acceptJwt();

		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'zrc', 'zaken.verwijderen')
			->willReturn(false);

		$this->showZaakeigenschapOfZaak1();

		$response = $this->nested->zaakeigenschappenDestroy(zaakUuid: 'zaak-1', uuid: 'e-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('permission_denied', $response->getData()['code']);
	}//end testZaakeigenschappenDestroyDemandsTheVerwijderenScopeAndRefusesWithout()

	/**
	 * zaakbesluitenIndex answers 503 when OpenRegister is not wired up, rather
	 * than throwing or serving an empty list that a client cannot distinguish
	 * from "this zaak has no besluiten".
	 *
	 * @return void
	 */
	public function testZaakbesluitenIndexReturns503WhenTheObjectStoreIsUnavailable(): void {
		$this->acceptJwt();
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(null);
		$this->answersOf($this->zgwService)->method('unavailable')->willReturn(
			new JSONResponse(
				data: ['detail' => 'OpenRegister is not available'],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			)
		);

		$response = $this->nested->zaakbesluitenIndex(zaakUuid: 'zaak-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}//end testZaakbesluitenIndexReturns503WhenTheObjectStoreIsUnavailable()

	/**
	 * zaakbesluitenIndex answers 404 when the besluiten mapping is absent —
	 * distinct from the 503 above, because an unconfigured mapping is a
	 * deployment fact a client can act on.
	 *
	 * @return void
	 */
	public function testZaakbesluitenIndexReturns404WhenTheBesluitMappingIsMissing(): void {
		$this->acceptJwt();
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(new \stdClass());
		$this->zgwService->method('loadMappingConfig')->willReturn(null);

		$response = $this->nested->zaakbesluitenIndex(zaakUuid: 'zaak-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['detail' => 'Besluit mapping not configured'], $response->getData());
	}//end testZaakbesluitenIndexReturns404WhenTheBesluitMappingIsMissing()

	/**
	 * `POST /zaken/_zoek` returns 201 Created, not the 200 its own delegate
	 * answers with, and carries the delegate's result set unchanged.
	 *
	 * @return void
	 */
	public function testZoekReturns201WithTheSearchResultsOfTheZakenResource(): void {
		$this->acceptJwt();
		$results = [['identificatie' => 'ZAAK-2026-0001']];

		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('index')
			->with($this->request, 'zaken', 'zaken')
			->willReturn(new JSONResponse(data: $results));

		$response = $this->controller->zoek();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame($results, $response->getData());
	}//end testZoekReturns201WithTheSearchResultsOfTheZakenResource()
}//end class
