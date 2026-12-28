<?php

/**
 * ZrcController Authentication Guard Tests
 *
 * Verifies that index(), show(), audittrailIndex(), and audittrailShow()
 * return 401 for unauthenticated requests (security fix for issue #634).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Controller\ZrcController;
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
 * Auth guard tests for ZrcController (issue #634 fix).
 *
 * Ensures every read endpoint that was previously @PublicPage without JWT
 * validation now enforces authentication.
 */
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
class ZrcControllerAuthTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;
	use MakesCaseDateNormaliser;


	/**
	 * The mocked request.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The mocked ZGW service.
	 *
	 * @var ZgwService|MockObject
	 */
	private ZgwService $zgwService;

	/**
	 * The mocked l10n service.
	 *
	 * @var IL10N|MockObject
	 */
	private IL10N $l10n;

	/**
	 * The mocked case-relation service.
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
	 * A pre-built 401 JSONResponse returned by validateJwtAuth when no token is present.
	 *
	 * @var JSONResponse
	 */
	private JSONResponse $unauthResponse;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->zgwService = $this->createMock(originalClassName: ZgwService::class);
		$this->l10n = $this->createMock(originalClassName: IL10N::class);
		$this->caseRelationService = $this->createMock(originalClassName: CaseRelationService::class);

		$this->unauthResponse = new JSONResponse(
			data: [
				'type' => 'NotAuthenticated',
				'code' => 'not_authenticated',
				'title' => 'Authenticatiegegevens zijn niet opgegeven.',
				'status' => 401,
				'detail' => 'Authenticatiegegevens zijn niet opgegeven.',
			],
			statusCode: Http::STATUS_UNAUTHORIZED
		);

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
	}//end setUp()

	/**
	 * Test that index() returns 401 when no Authorization header is present.
	 *
	 * @return void
	 */
	public function testIndexReturns401WhenUnauthenticated(): void {
		$this->authOf($this->zgwService)
			->expects($this->once())
			->method('refusal')
			->with($this->request)
			->willReturn($this->unauthResponse);

		// HandleIndex must NOT be called — auth should short-circuit first.
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('index');

		$response = $this->controller->index(resource: 'zaken');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testIndexReturns401WhenUnauthenticated()

	/**
	 * Test that show() returns 401 for all resources when unauthenticated.
	 *
	 * @return void
	 */
	public function testShowReturns401WhenUnauthenticated(): void {
		$this->authOf($this->zgwService)
			->expects($this->once())
			->method('refusal')
			->with($this->request)
			->willReturn($this->unauthResponse);

		$this->resourcesOf($this->zgwService)->expects($this->never())->method('show');

		$response = $this->controller->show(resource: 'zaken', uuid: 'some-uuid');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testShowReturns401WhenUnauthenticated()

	/**
	 * Test that show() for non-zaken resources also returns 401 when unauthenticated.
	 *
	 * Previously the auth check was only applied when $resource === 'zaken', leaving
	 * other resources (statussen, resultaten, rollen, etc.) publicly accessible.
	 *
	 * @return void
	 */
	public function testShowNonZaakResourceReturns401WhenUnauthenticated(): void {
		$this->authOf($this->zgwService)
			->expects($this->once())
			->method('refusal')
			->with($this->request)
			->willReturn($this->unauthResponse);

		$this->resourcesOf($this->zgwService)->expects($this->never())->method('show');

		$response = $this->controller->show(resource: 'statussen', uuid: 'some-uuid');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testShowNonZaakResourceReturns401WhenUnauthenticated()

	/**
	 * Test that audittrailIndex() returns 401 when unauthenticated.
	 *
	 * @return void
	 */
	public function testAudittrailIndexReturns401WhenUnauthenticated(): void {
		$this->authOf($this->zgwService)
			->expects($this->once())
			->method('refusal')
			->with($this->request)
			->willReturn($this->unauthResponse);

		$this->auditOf($this->zgwService)->expects($this->never())->method('listAnswer');

		$response = $this->controller->audittrailIndex(resource: 'zaken', uuid: 'some-uuid');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAudittrailIndexReturns401WhenUnauthenticated()

	/**
	 * Test that audittrailShow() returns 401 when unauthenticated.
	 *
	 * @return void
	 */
	public function testAudittrailShowReturns401WhenUnauthenticated(): void {
		$this->authOf($this->zgwService)
			->expects($this->once())
			->method('refusal')
			->with($this->request)
			->willReturn($this->unauthResponse);

		$this->auditOf($this->zgwService)->expects($this->never())->method('entryAnswer');

		$response = $this->controller->audittrailShow(
			resource: 'zaken',
			uuid: 'some-uuid',
			auditUuid: 'audit-uuid'
		);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testAudittrailShowReturns401WhenUnauthenticated()

	/**
	 * Test that index() proceeds past auth when validateJwtAuth returns null (valid token).
	 *
	 * @return void
	 */
	public function testIndexProceedsWhenAuthenticated(): void {
		$this->authOf($this->zgwService)
			->method('refusal')
			->with($this->request)
			->willReturn(null);

		$expectedResponse = new JSONResponse(
			data: ['count' => 0, 'next' => null, 'previous' => null, 'results' => []],
			statusCode: Http::STATUS_OK
		);

		$this->resourcesOf($this->zgwService)
			->expects($this->once())
			->method('index')
			->willReturn($expectedResponse);

		// GetConsumerAuthorisaties is called by filterZakenByAuthorisation (returns null = superuser).
		$this->authOf($this->zgwService)
			->method('authorisaties')
			->willReturn(null);

		$response = $this->controller->index(resource: 'zaken');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
	}//end testIndexProceedsWhenAuthenticated()

}//end class
