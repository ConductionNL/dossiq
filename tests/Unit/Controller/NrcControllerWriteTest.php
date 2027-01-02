<?php

/**
 * Tests for the writes of NrcController: create, update and destroy.
 *
 * The contract test pins `patch` and `notificatieCreate`; these pin the other three
 * writes, which gate on the same JWT and the same `notificaties.publiceren` scope
 * and delegate to the notificaties API with the flags that make each one what it is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\NrcController;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[CoversClass(\OCA\Dossiq\Controller\NrcController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class NrcControllerWriteTest extends TestCase {

	use StubsZgwServiceParts;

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
	 * @var NrcController
	 */
	private NrcController $controller;

	/**
	 * Build the controller with its collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request    = $this->createMock(IRequest::class);
		$this->zgwService = $this->createMock(ZgwService::class);
		$this->controller = new NrcController(appName: 'dossiq', request: $this->request, zgwService: $this->zgwService);
	}//end setUp()

	/**
	 * The three writes and how each calls the resource operations.
	 *
	 * @return array<string, array{string}>
	 */
	public static function writes(): array {
		return [
			'create'  => ['create'],
			'update'  => ['update'],
			'destroy' => ['destroy'],
		];
	}//end writes()

	/**
	 * Call one write on the abonnement resource.
	 *
	 * @param string $write create, update or destroy.
	 *
	 * @return JSONResponse
	 */
	private function call(string $write): JSONResponse {
		if ($write === 'create') {
			return $this->controller->create(resource: 'abonnement');
		}

		return $this->controller->$write(resource: 'abonnement', uuid: 'ab-1');
	}//end call()

	/**
	 * A write is refused with the JWT gate's answer before any scope check or delegate.
	 *
	 * @param string $write The write.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAWriteWithoutAValidJwtIsRefusedBeforeAnythingElse(string $write): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(
			new JSONResponse(data: ['detail' => 'JWT ontbreekt of is ongeldig'], statusCode: Http::STATUS_UNAUTHORIZED)
		);
		$this->authOf($this->zgwService)->expects($this->never())->method('hasScope');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('create');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('update');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('destroy');

		$response = $this->call(write: $write);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['detail' => 'JWT ontbreekt of is ongeldig'], $response->getData());
	}//end testAWriteWithoutAValidJwtIsRefusedBeforeAnythingElse()

	/**
	 * A consumer without `notificaties.publiceren` on the nrc API is refused and nothing is written.
	 *
	 * @param string $write The write.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAWriteNeedsThePubliceerScope(string $write): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->expects($this->once())
			->method('hasScope')
			->with($this->request, 'nrc', 'notificaties.publiceren')
			->willReturn(false);
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('create');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('update');
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('destroy');

		$response = $this->call(write: $write);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('permission_denied', $response->getData()['code']);
	}//end testAWriteNeedsThePubliceerScope()

	/**
	 * Create delegates to the notificaties API for the named resource.
	 *
	 * @return void
	 */
	public function testCreateDelegatesToTheNotificatiesApi(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(true);
		$expected = new JSONResponse(data: ['url' => 'https://example.test/abonnementen/ab-1'], statusCode: Http::STATUS_CREATED);
		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('create')
			->with($this->callback(static fn (ResourceRoute $route): bool => $route->api === 'notificaties' && $route->resource === 'abonnement'), null, true)
			->willReturn($expected);

		$this->assertSame($expected, $this->controller->create(resource: 'abonnement'));
	}//end testCreateDelegatesToTheNotificatiesApi()

	/**
	 * Update replaces the whole object: the partial flag is false, where patch's is true.
	 *
	 * @return void
	 */
	public function testUpdateDelegatesAsAFullReplace(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(true);
		$expected = new JSONResponse(data: ['naam' => 'zaken']);
		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('update')
			->with(
				$this->callback(static fn (ResourceRoute $route): bool => $route->api === 'notificaties' && $route->resource === 'abonnement' && $route->uuid === 'ab-1'),
				false,
				null,
				null,
				true
			)
			->willReturn($expected);

		$this->assertSame($expected, $this->controller->update(resource: 'abonnement', uuid: 'ab-1'));
	}//end testUpdateDelegatesAsAFullReplace()

	/**
	 * Destroy deletes the addressed object through the notificaties API.
	 *
	 * @return void
	 */
	public function testDestroyDelegatesToTheNotificatiesApi(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(true);
		$expected = new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('destroy')
			->with(
				$this->callback(static fn (ResourceRoute $route): bool => $route->api === 'notificaties' && $route->resource === 'abonnement' && $route->uuid === 'ab-1'),
				null,
				null,
				true
			)
			->willReturn($expected);

		$this->assertSame($expected, $this->controller->destroy(resource: 'abonnement', uuid: 'ab-1'));
	}//end testDestroyDelegatesToTheNotificatiesApi()
}//end class
