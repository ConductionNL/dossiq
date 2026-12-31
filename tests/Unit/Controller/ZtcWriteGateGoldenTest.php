<?php

/**
 * Who may write to the catalogue API, and what a read or write answers.
 *
 * Golden over ZtcController before its gates and its response shaping are
 * shared between the endpoints: every write (create, update, patch, destroy)
 * answers the JWT refusal unchanged, then refuses a consumer without the
 * catalogi.schrijven scope with the 403 permission body, and only then
 * reaches the store, with the exact arguments. Show, update and patch shape a
 * successful zaaktype or besluittype answer; anything else passes through.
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
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * The catalogue endpoints' refusals and answers.
 *
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\ZtcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcCrossReferenceEnricher::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcRelatedTypeLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcUrlValidityFilter::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcStoredUuidUrls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwParentStateResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
class ZtcWriteGateGoldenTest extends TestCase {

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
	 * Every write endpoint, with the store call it reaches.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function writes(): array {
		return [
			'create' => ['create', 'create'],
			'update' => ['update', 'update'],
			'patch' => ['patch', 'update'],
			'destroy' => ['destroy', 'destroy'],
		];
	}//end writes()

	/**
	 * A JWT refusal is answered as it is, before the scope is asked.
	 *
	 * @param string $endpoint The write endpoint.
	 * @param string $store    The store call it would reach.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAJwtRefusalIsAnsweredFirst(string $endpoint, string $store): void {
		$refusal = new JSONResponse(data: ['detail' => 'no token'], statusCode: 401);
		$this->authOf($this->zgw)->method('refusal')->with($this->request)->willReturn($refusal);
		$this->authOf($this->zgw)->expects(self::never())->method('hasScope');
		$this->resourcesOf($this->zgw)->expects(self::never())->method($store);

		self::assertSame(expected: $refusal, actual: $this->call(endpoint: $endpoint));
	}//end testAJwtRefusalIsAnsweredFirst()

	/**
	 * Without catalogi.schrijven the write is refused with the permission body.
	 *
	 * @param string $endpoint The write endpoint.
	 * @param string $store    The store call it would reach.
	 *
	 * @return void
	 */
	#[DataProvider('writes')]
	public function testAConsumerWithoutTheWriteScopeIsRefused(string $endpoint, string $store): void {
		$this->authOf($this->zgw)->method('refusal')->willReturn(null);
		$this->authOf($this->zgw)->expects(self::once())->method('hasScope')->with($this->request, 'ztc', 'catalogi.schrijven')->willReturn(false);
		$this->resourcesOf($this->zgw)->expects(self::never())->method($store);

		$response = $this->call(endpoint: $endpoint);

		self::assertSame(expected: 403, actual: $response->getStatus());
		self::assertSame(
			expected: [
				'type' => 'PermissionDenied',
				'code' => 'permission_denied',
				'title' => 'Insufficient scope.',
				'status' => 403,
				'detail' => 'Scope catalogi.schrijven is required for this operation.',
			],
			actual: $response->getData()
		);
	}//end testAConsumerWithoutTheWriteScopeIsRefused()

	/**
	 * An allowed update reaches the store as a full write, its answer passed through.
	 *
	 * @return void
	 */
	public function testAnAllowedUpdateIsAFullWrite(): void {
		$this->allow();
		$answer = new JSONResponse(data: ['url' => 'x'], statusCode: 200);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('update')->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'catalogi' && $r->resource === 'statustypen' && $r->uuid === 'u-1'), false, null)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->update(resource: 'statustypen', uuid: 'u-1'));
	}//end testAnAllowedUpdateIsAFullWrite()

	/**
	 * An allowed patch reaches the store as a partial write, its answer passed through.
	 *
	 * @return void
	 */
	public function testAnAllowedPatchIsAPartialWrite(): void {
		$this->allow();
		$answer = new JSONResponse(data: ['url' => 'x'], statusCode: 200);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('update')->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'catalogi' && $r->resource === 'statustypen' && $r->uuid === 'u-1'), true, null)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->patch(resource: 'statustypen', uuid: 'u-1'));
	}//end testAnAllowedPatchIsAPartialWrite()

	/**
	 * An allowed destroy reaches the store with the resource and uuid.
	 *
	 * @return void
	 */
	public function testAnAllowedDestroyReachesTheStore(): void {
		$this->allow();
		$answer = new JSONResponse(data: [], statusCode: 204);
		$this->resourcesOf($this->zgw)->expects(self::once())->method('destroy')->with($this->callback(static fn (ResourceRoute $r): bool => $r->api === 'catalogi' && $r->resource === 'statustypen' && $r->uuid === 'u-1'), null)->willReturn($answer);

		self::assertSame(expected: $answer, actual: $this->controller()->destroy(resource: 'statustypen', uuid: 'u-1'));
	}//end testAnAllowedDestroyReachesTheStore()

	/**
	 * Show, update and patch shape a successful zaaktype answer, and pass anything else through.
	 *
	 * @return void
	 */
	public function testOnlyASuccessfulTypeAnswerIsShaped(): void {
		$this->allow();
		$typeOk = new JSONResponse(data: ['url' => 'zt', 'omschrijving' => 'A'], statusCode: 200);
		$typeMissing = new JSONResponse(data: ['detail' => 'Not found'], statusCode: 404);
		$otherOk = new JSONResponse(data: ['url' => 'st'], statusCode: 200);
		$this->resourcesOf($this->zgw)->method('show')->willReturnOnConsecutiveCalls($typeOk, $typeMissing, $otherOk);
		$this->resourcesOf($this->zgw)->method('update')->willReturnOnConsecutiveCalls($typeOk, $typeOk, $typeMissing);

		$controller = $this->controller();
		$shaped = [
			$controller->show(resource: 'zaaktypen', uuid: 'u-1'),
			$controller->update(resource: 'zaaktypen', uuid: 'u-1'),
			$controller->patch(resource: 'besluittypen', uuid: 'u-1'),
		];
		foreach ($shaped as $response) {
			self::assertNotSame(expected: $typeOk, actual: $response);
			self::assertSame(expected: [200, ['url' => 'zt', 'omschrijving' => 'A']], actual: [$response->getStatus(), $response->getData()]);
		}

		self::assertSame(expected: $typeMissing, actual: $controller->show(resource: 'zaaktypen', uuid: 'u-1'));
		self::assertSame(expected: $otherOk, actual: $controller->show(resource: 'statustypen', uuid: 'u-1'));
		self::assertSame(expected: $typeMissing, actual: $controller->patch(resource: 'zaaktypen', uuid: 'u-1'));
	}//end testOnlyASuccessfulTypeAnswerIsShaped()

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
	 * Call one write endpoint on a zaaktype-less resource.
	 *
	 * @param string $endpoint The endpoint.
	 *
	 * @return JSONResponse The answer.
	 */
	private function call(string $endpoint): JSONResponse {
		$controller = $this->controller();
		if ($endpoint === 'create') {
			return $controller->create(resource: 'statustypen');
		}

		return $controller->$endpoint(resource: 'statustypen', uuid: 'u-1');
	}//end call()

	/**
	 * The controller over the doubles.
	 *
	 * @return ZtcController The controller.
	 */
	private function controller(): ZtcController {
		return new ZtcController(
			appName: 'dossiq',
			request: $this->request,
			zgwService: $this->zgw,
			parentState: new ZgwParentStateResolver(
				zgwMappingService: $this->createMock(ZgwMappingServiceInterface::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->createMock(OpenRegisterBridge::class)
		);
	}//end controller()
}//end class
