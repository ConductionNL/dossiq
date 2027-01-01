<?php

/**
 * Tests for ZtcController::show() and ::update().
 *
 * The coverage test pins index, create and the audit trail; these pin the JWT gate
 * on a read, the pass-through of a resource that is not enriched, and the scope and
 * delegation of a full update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ZtcController;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\ZtcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class ZtcControllerShowUpdateTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The IRequest mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The ZGW service mock.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgw;

	/**
	 * The OpenRegister bridge mock, without an object service so no parent draft is looked up.
	 *
	 * @var OpenRegisterBridge&MockObject
	 */
	private OpenRegisterBridge $bridge;

	/**
	 * The controller under test.
	 *
	 * @var ZtcController
	 */
	private ZtcController $controller;

	/**
	 * Build the controller with its collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->zgw     = $this->createMock(ZgwServiceInterface::class);
		$this->bridge  = $this->createMock(OpenRegisterBridge::class);
		$this->bridge->method('objectService')->willReturn(null);

		$this->controller = new ZtcController(
			appName: 'dossiq',
			request: $this->request,
			zgwService: $this->zgw,
			parentState: $this->createMock(ZgwParentStateResolver::class),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->bridge
		);
	}//end setUp()

	/**
	 * A show without a valid JWT is answered with the gate's refusal and nothing is read.
	 *
	 * @return void
	 */
	public function testShowAnswersTheJwtRefusal(): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: Http::STATUS_FORBIDDEN);
		$this->authOf($this->zgw)->method('refusal')->with($this->request)->willReturn($refusal);
		$this->resourcesOf($this->zgw)->expects($this->never())->method('show');

		$this->assertSame($refusal, $this->controller->show(resource: 'statustypen', uuid: 'st-1'));
	}//end testShowAnswersTheJwtRefusal()

	/**
	 * A resource that is not enriched is answered exactly as the shared operations gave it.
	 *
	 * @return void
	 */
	public function testShowOfAPlainResourceIsThePassThroughAnswer(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$answer = new JSONResponse(data: ['url' => 'https://nc.example/catalogi/statustypen/st-1'], statusCode: Http::STATUS_OK);
		$this->resourcesOf($this->zgw)->expects($this->once())
			->method('show')
			->with($this->request, 'catalogi', 'statustypen', 'st-1')
			->willReturn($answer);

		$this->assertSame($answer, $this->controller->show(resource: 'statustypen', uuid: 'st-1'));
	}//end testShowOfAPlainResourceIsThePassThroughAnswer()

	/**
	 * A failed show of an enriched resource is passed on as it is, not enriched.
	 *
	 * @return void
	 */
	public function testAFailedShowOfAZaaktypeIsPassedOn(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$missing = new JSONResponse(data: ['detail' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		$this->resourcesOf($this->zgw)->method('show')->willReturn($missing);

		$this->assertSame($missing, $this->controller->show(resource: 'zaaktypen', uuid: 'zt-1'));
	}//end testAFailedShowOfAZaaktypeIsPassedOn()

	/**
	 * An update without a valid JWT is refused before any scope check or write.
	 *
	 * @return void
	 */
	public function testUpdateAnswersTheJwtRefusal(): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: Http::STATUS_UNAUTHORIZED);
		$this->authOf($this->zgw)->method('refusal')->willReturn($refusal);
		$this->authOf($this->zgw)->expects($this->never())->method('hasScope');
		$this->resourcesOf($this->zgw)->expects($this->never())->method('update');

		$this->assertSame($refusal, $this->controller->update(resource: 'statustypen', uuid: 'st-1'));
	}//end testUpdateAnswersTheJwtRefusal()

	/**
	 * An update needs the `catalogi.schrijven` scope on the ztc API.
	 *
	 * @return void
	 */
	public function testUpdateNeedsTheCatalogiSchrijvenScope(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'ztc', 'catalogi.schrijven')
			->willReturn(false);
		$this->resourcesOf($this->zgw)->expects($this->never())->method('update');

		$response = $this->controller->update(resource: 'statustypen', uuid: 'st-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testUpdateNeedsTheCatalogiSchrijvenScope()

	/**
	 * An allowed update is a full replace of the addressed object, forced past the publication lock.
	 *
	 * @return void
	 */
	public function testUpdateDelegatesAsAFullReplace(): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->method('hasScope')->willReturn(true);
		$answer = new JSONResponse(data: ['omschrijving' => 'Ontvangen'], statusCode: Http::STATUS_OK);
		$this->resourcesOf($this->zgw)->expects($this->once())
			->method('update')
			->with(
				$this->callback(static fn (ResourceRoute $route): bool => $route->api === 'catalogi' && $route->resource === 'statustypen' && $route->uuid === 'st-1'),
				false,
				null,
				null,
				true
			)
			->willReturn($answer);

		$this->assertSame($answer, $this->controller->update(resource: 'statustypen', uuid: 'st-1'));
	}//end testUpdateDelegatesAsAFullReplace()
}//end class
