<?php

/**
 * Tests for the gates on ZrcController::update(), ::patch() and ::destroy().
 *
 * The contract test pins the nested zaakeigenschappen writes; these pin the same two
 * gates on the controller's own resources: the JWT first, then the scope (`zaken.bijwerken`
 * for an update or patch, `zaken.verwijderen` for a delete), before anything is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseDecisions::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcPermissionDenied::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
class ZrcControllerWriteGateTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	use MakesCaseDateNormaliser;

	/**
	 * The IRequest mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The ZgwService mock.
	 *
	 * @var ZgwService&MockObject
	 */
	private ZgwService $zgwService;

	/**
	 * The controller under test.
	 *
	 * @var ZrcController
	 */
	private ZrcController $controller;

	/**
	 * Build the controller with its collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request    = $this->createMock(IRequest::class);
		$this->zgwService = $this->createMock(ZgwService::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = ZrcControllerOver::build(
			request: $this->request,
			zgwService: $this->zgwService,
			l10n: $l10n,
			caseRelationService: $this->createMock(CaseRelationService::class),
			statusEffects: $this->createMock(ZrcStatusEffects::class),
			joinHoming: $this->createMock(DocumentJoinHoming::class),
			mappings: $this->createMock(ZgwMappingServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
	}//end setUp()

	/**
	 * The three writes and the scope each needs.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function writes(): array {
		return [
			'update'  => ['update', 'zaken.bijwerken'],
			'patch'   => ['patch', 'zaken.bijwerken'],
			'destroy' => ['destroy', 'zaken.verwijderen'],
		];
	}//end writes()

	/**
	 * A write without a valid JWT is answered with the gate's refusal and touches nothing.
	 *
	 * @param string $write The write.
	 * @param string $scope The scope it needs, unused: the JWT gate comes first.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAWriteWithoutAValidJwtIsRefused(string $write, string $scope): void {
		$this->assertNotSame('', $scope);
		$refusal = new JSONResponse(data: ['detail' => 'JWT missing'], statusCode: Http::STATUS_UNAUTHORIZED);
		$this->authOf($this->zgwService)->method('refusal')->willReturn($refusal);
		$this->authOf($this->zgwService)->expects($this->never())->method('hasScope');
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('update');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('destroy');

		$response = $this->controller->$write(resource: 'statussen', uuid: 'st-1');

		$this->assertSame($refusal, $response);
	}//end testAWriteWithoutAValidJwtIsRefused()

	/**
	 * A consumer without the write's scope on the zrc API is refused with a 403 and nothing is written.
	 *
	 * @param string $write The write.
	 * @param string $scope The scope it needs.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAWriteNeedsItsScope(string $write, string $scope): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'zrc', $scope)
			->willReturn(false);
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('update');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('destroy');

		$response = $this->controller->$write(resource: 'statussen', uuid: 'st-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAWriteNeedsItsScope()
}//end class
