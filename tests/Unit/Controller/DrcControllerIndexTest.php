<?php

/**
 * Tests for DrcController::index().
 *
 * The contract and coverage tests pin the writes; index gates on the JWT, lists
 * plain resources through the shared resource operations and answers the two
 * flat-array resources (objectinformatieobjecten, gebruiksrechten) itself, so the
 * refusals of that path are pinned here.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Support\DrcControllers;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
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

#[CoversClass(\OCA\Dossiq\Controller\DrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesTrait(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
class DrcControllerIndexTest extends TestCase {

	use StubsObjectStoreBridge;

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
	 * @var DrcController
	 */
	private DrcController $controller;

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

		$this->controller = DrcControllers::documents(
			appName: 'dossiq',
			request: $this->request,
			zgwService: $this->zgwService,
			l10n: $l10n,
			documents: $this->createMock(ZgwDocumentServiceInterface::class),
			mappings: $this->createMock(ZgwMappingServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->bridgeOf($this->zgwService)
		);
	}//end setUp()

	/**
	 * An invalid JWT is answered with the gate's refusal and nothing is read.
	 *
	 * @return void
	 */
	public function testIndexWithoutAValidJwtIsRefused(): void {
		$refusal = new JSONResponse(data: ['code' => 'not_authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		$this->authOf($this->zgwService)->method('refusal')->willReturn($refusal);
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('index');
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');

		$this->assertSame($refusal, $this->controller->index(resource: 'gebruiksrechten'));
	}//end testIndexWithoutAValidJwtIsRefused()

	/**
	 * A resource other than the two flat ones is listed by the shared resource operations of the documenten API.
	 *
	 * @return void
	 */
	public function testAPlainResourceIsListedByTheSharedOperations(): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$answer = new JSONResponse(data: ['count' => 0, 'results' => []]);
		$this->resourcesOf($this->zgwService)->expects($this->once())
			->method('index')
			->with($this->request, 'documenten', 'enkelvoudiginformatieobjecten')
			->willReturn($answer);
		$this->bridgeOf($this->zgwService)->expects($this->never())->method('objectService');

		$this->assertSame($answer, $this->controller->index(resource: 'enkelvoudiginformatieobjecten'));
	}//end testAPlainResourceIsListedByTheSharedOperations()

	/**
	 * The two flat-array resources.
	 *
	 * @return array<string, array{string}>
	 */
	public static function flatResources(): array {
		return [
			'objectinformatieobjecten' => ['objectinformatieobjecten'],
			'gebruiksrechten'          => ['gebruiksrechten'],
		];
	}//end flatResources()

	/**
	 * Without OpenRegister the flat lists answer 503 and the shared operations are not used.
	 *
	 * @param string $resource The resource.
	 *
	 * @return void
	 */
	#[DataProvider('flatResources')]
	public function testAFlatResourceWithoutOpenRegisterIsUnavailable(string $resource): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(null);
		$unavailable = new JSONResponse(data: ['detail' => 'OpenRegister is not available'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		$this->answersOf($this->zgwService)->expects($this->once())->method('unavailable')->willReturn($unavailable);
		$this->resourcesOf($this->zgwService)->expects($this->never())->method('index');

		$this->assertSame($unavailable, $this->controller->index(resource: $resource));
	}//end testAFlatResourceWithoutOpenRegisterIsUnavailable()

	/**
	 * A flat resource without a configured mapping answers the mapping-not-found envelope.
	 *
	 * @param string $resource The resource.
	 *
	 * @return void
	 */
	#[DataProvider('flatResources')]
	public function testAFlatResourceWithoutAMappingIsNotFound(string $resource): void {
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(new \stdClass());
		$this->zgwService->method('loadMappingConfig')->willReturn(null);
		$missing = new JSONResponse(data: ['detail' => 'No ZGW mapping'], statusCode: Http::STATUS_NOT_FOUND);
		$this->answersOf($this->zgwService)->expects($this->once())
			->method('mappingNotFound')
			->with('documenten', $resource)
			->willReturn($missing);

		$this->assertSame($missing, $this->controller->index(resource: $resource));
	}//end testAFlatResourceWithoutAMappingIsNotFound()
}//end class
