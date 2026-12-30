<?php

/**
 * Who may write to the decision and notification APIs.
 *
 * Golden over BrcController and NrcController before each shares its write
 * gate between its endpoints: every write (create, update, patch, destroy)
 * answers the JWT refusal unchanged, then refuses a consumer without the
 * endpoint's scope with the 403 permission body, and only then reaches the
 * store, with the exact arguments.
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

use OCA\Dossiq\Controller\BrcController;
use OCA\Dossiq\Controller\NrcController;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * The decision and notification endpoints' refusals and answers.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
 *
#[CoversClass(\OCA\Dossiq\Controller\BrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\NrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcCrossRegisterSync::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcDecisionDeletion::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\BrcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class BrcNrcWriteGateGoldenTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;
	/**
	 * The request every call carries.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The ZGW service double.
	 *
	 * @var ZgwService&MockObject
	 */
	private ZgwService $zgw;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->zgw = $this->createMock(ZgwService::class);
	}//end setUp()

	/**
	 * Every write endpoint of both controllers, with its component, scope and store call.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function writes(): array {
		return [
			'brc create' => ['brc', 'create', 'besluiten.aanmaken', 'create'],
			'brc update' => ['brc', 'update', 'besluiten.bijwerken', 'update'],
			'brc patch' => ['brc', 'patch', 'besluiten.bijwerken', 'update'],
			'brc destroy' => ['brc', 'destroy', 'besluiten.verwijderen', 'destroy'],
			'nrc create' => ['nrc', 'create', 'notificaties.publiceren', 'create'],
			'nrc update' => ['nrc', 'update', 'notificaties.publiceren', 'update'],
			'nrc patch' => ['nrc', 'patch', 'notificaties.publiceren', 'update'],
			'nrc destroy' => ['nrc', 'destroy', 'notificaties.publiceren', 'destroy'],
		];
	}//end writes()

	/**
	 * A JWT refusal is answered as it is, before the scope is asked.
	 *
	 * @param string $component The controller's component.
	 * @param string $endpoint  The write endpoint.
	 * @param string $scope     The scope it needs.
	 * @param string $store     The store call it would reach.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAJwtRefusalIsAnsweredFirst(string $component, string $endpoint, string $scope, string $store): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: 401);
		$this->authOf($this->zgw)->method('refusal')->with($this->request)->willReturn($refusal);
		$this->authOf($this->zgw)->expects(self::never())->method('hasScope');
		$this->resourcesOf($this->zgw)->expects(self::never())->method($store);

		self::assertSame(expected: $refusal, actual: $this->call(component: $component, endpoint: $endpoint));
	}//end testAJwtRefusalIsAnsweredFirst()

	/**
	 * Without the endpoint's scope the write is refused with the permission body.
	 *
	 * @param string $component The controller's component.
	 * @param string $endpoint  The write endpoint.
	 * @param string $scope     The scope it needs.
	 * @param string $store     The store call it would reach.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAConsumerWithoutTheScopeIsRefused(string $component, string $endpoint, string $scope, string $store): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->expects(self::once())->method('hasScope')->with($this->request, $component, $scope)->willReturn(false);
		$this->resourcesOf($this->zgw)->expects(self::never())->method($store);

		$response = $this->call(component: $component, endpoint: $endpoint);

		self::assertSame(
			expected: [
				403,
				[
					'type' => 'PermissionDenied',
					'code' => 'permission_denied',
					'title' => 'Insufficient scope.',
					'status' => 403,
					'detail' => 'Scope ' . $scope . ' is required for this operation.',
				],
			],
			actual: [$response->getStatus(), $response->getData()]
		);
	}//end testAConsumerWithoutTheScopeIsRefused()

	/**
	 * An allowed write reaches the store with the exact arguments, its answer passed through.
	 *
	 * @param string $component The controller's component.
	 * @param string $endpoint  The write endpoint.
	 * @param string $scope     The scope it needs.
	 * @param string $store     The store call it reaches.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAnAllowedWriteReachesTheStore(string $component, string $endpoint, string $scope, string $store): void {
		$api = ['brc' => 'besluiten', 'nrc' => 'notificaties'][$component];
		$arguments = [
			'create' => [new ResourceRoute(request: $this->request, api: $api, resource: 'others')],
			'update' => [new ResourceRoute(request: $this->request, api: $api, resource: 'others', uuid: 'u-1'), false],
			'patch' => [new ResourceRoute(request: $this->request, api: $api, resource: 'others', uuid: 'u-1'), true],
			'destroy' => [new ResourceRoute(request: $this->request, api: $api, resource: 'others', uuid: 'u-1')],
		][$endpoint];
		$answer = new JSONResponse(data: ['url' => 'x'], statusCode: 200);
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->expects(self::once())->method('hasScope')->with($this->request, $component, $scope)->willReturn(true);
		$this->resourcesOf($this->zgw)->expects(self::once())->method($store)->with(...$arguments)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->call(component: $component, endpoint: $endpoint));
	}//end testAnAllowedWriteReachesTheStore()

	/**
	 * Call one write endpoint on a resource neither controller treats specially.
	 *
	 * @param string $component 'brc' or 'nrc'.
	 * @param string $endpoint  The endpoint.
	 *
	 * @return JSONResponse The answer.
	 */
	private function call(string $component, string $endpoint): JSONResponse {
		$controller = $this->controller(component: $component);
		if ($endpoint === 'create') {
			return $controller->create(resource: 'others');
		}

		return $controller->$endpoint(resource: 'others', uuid: 'u-1');
	}//end call()

	/**
	 * The controller over the doubles.
	 *
	 * @param string $component 'brc' or 'nrc'.
	 *
	 * @return BrcController|NrcController The controller.
	 */
	private function controller(string $component): BrcController|NrcController {
		if ($component === 'brc') {
			return new BrcController(
				appName: 'dossiq',
				request: $this->request,
				zgwService: $this->zgw,
				settingsService: $this->createMock(SettingsService::class),
				logger: $this->createMock(LoggerInterface::class),
				openRegister: $this->bridgeOf($this->zgw)
			);
		}

		return new NrcController(appName: 'dossiq', request: $this->request, zgwService: $this->zgw);
	}//end controller()
}//end class
