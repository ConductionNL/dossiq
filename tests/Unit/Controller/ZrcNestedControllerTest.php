<?php

/**
 * Dossiq ZrcNestedController tests
 *
 * The routes nested under a Zaken resource left ZrcController for their own
 * controller (method-decomposition slice 8zr4). These tests pin that every
 * Zaken route still names a public method of the controller it points at, and
 * that a zaakeigenschap runs the Zaken controller's own path.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Controller\ZrcNestedController;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

#[CoversClass(\OCA\Dossiq\Controller\ZrcNestedController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
class ZrcNestedControllerTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The public methods a class declares itself, constructor excluded.
	 *
	 * @param string $class The class name.
	 *
	 * @return string[]
	 */
	private function ownPublicMethods(string $class): array {
		$names = [];
		foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() === $class && $method->isConstructor() === false) {
				$names[] = $method->getName();
			}
		}

		sort($names);

		return $names;
	}//end ownPublicMethods()

	/**
	 * The method names the routes give a controller prefix.
	 *
	 * @param string $prefix The route name prefix (e.g. zrc).
	 *
	 * @return string[]
	 */
	private function routedMethods(string $prefix): array {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$names = [];
		foreach ($routes['routes'] as $route) {
			[$controller, $method] = explode('#', $route['name']);
			if ($controller === $prefix) {
				$names[] = $method;
			}
		}

		sort($names);

		return $names;
	}//end routedMethods()

	/**
	 * Every Zaken route names a public method of its controller, and every public method is routed.
	 *
	 * @return void
	 */
	public function testEveryZakenRouteReachesAMethodOfItsController(): void {
		$this->assertSame(
			expected: [
				'zaakbesluitenIndex',
				'zaakeigenschappenCreate', 'zaakeigenschappenDestroy', 'zaakeigenschappenIndex',
				'zaakeigenschappenPatch', 'zaakeigenschappenShow', 'zaakeigenschappenUpdate',
			],
			actual: $this->routedMethods(prefix: 'zrcNested')
		);
		$this->assertSame(
			expected: $this->routedMethods(prefix: 'zrcNested'),
			actual: $this->ownPublicMethods(class: ZrcNestedController::class)
		);
		$this->assertSame(
			expected: ['audittrailIndex', 'audittrailShow', 'create', 'destroy', 'index', 'patch', 'show', 'update', 'zoek'],
			actual: $this->routedMethods(prefix: 'zrc')
		);
		$this->assertSame(
			expected: $this->routedMethods(prefix: 'zrc'),
			actual: $this->ownPublicMethods(class: ZrcController::class)
		);
	}//end testEveryZakenRouteReachesAMethodOfItsController()

	/**
	 * A zaakeigenschap route runs the Zaken controller's own path for the zaakeigenschappen resource.
	 *
	 * @return void
	 */
	public function testAZaakeigenschapRunsTheZakenPath(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$list = new JSONResponse(data: ['list']);
		$this->resourcesOf($zgw)->expects($this->once())->method('index')->with($request, 'zaken', 'zaakeigenschappen')->willReturn($list);

		$nested = new ZrcNestedController(
			request: $request,
			zgwService: $zgw,
			zaken: ZrcControllerOver::build(
				request: $request,
				zgwService: $zgw,
				l10n: $this->createMock(originalClassName: IL10N::class),
				caseRelationService: $this->createMock(originalClassName: CaseRelationService::class),
				statusEffects: $this->createMock(originalClassName: ZrcStatusEffects::class),
				joinHoming: $this->createMock(originalClassName: DocumentJoinHoming::class),
				mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				openRegister: $this->bridgeOf($zgw),
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);

		$this->assertSame(expected: $list, actual: $nested->zaakeigenschappenIndex(zaakUuid: 'zaak-1'));
	}//end testAZaakeigenschapRunsTheZakenPath()
	/**
	 * A nested controller over the given request and ZgwService mock.
	 */
	private function nestedOver(IRequest $request, ZgwService $zgw): ZrcNestedController {
		return new ZrcNestedController(
			request: $request,
			zgwService: $zgw,
			zaken: ZrcControllerOver::build(
				request: $request,
				zgwService: $zgw,
				l10n: $this->createMock(originalClassName: IL10N::class),
				caseRelationService: $this->createMock(originalClassName: CaseRelationService::class),
				statusEffects: $this->createMock(originalClassName: ZrcStatusEffects::class),
				joinHoming: $this->createMock(originalClassName: DocumentJoinHoming::class),
				mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				openRegister: $this->bridgeOf($zgw),
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end nestedOver()

	/**
	 * A ZgwService mock that lets the caller in and shows zaakeigenschap `ze-1` of the given zaak.
	 */
	private function zgwShowing(IRequest $request, string $caseUuid): ZgwService {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->resourcesOf($zgw)->method('show')->with($request, 'zaken', 'zaakeigenschappen', 'ze-1')->willReturn(
			new JSONResponse(data: ['url' => 'https://x/zaken/v1/zaakeigenschappen/ze-1', 'zaak' => 'https://x/apps/dossiq/api/zgw/zaken/v1/zaken/' . $caseUuid])
		);
		$this->answersOf($zgw)->method('notFound')->willReturn(new JSONResponse(data: ['detail' => 'Niet gevonden.'], statusCode: 404));

		return $zgw;
	}//end zgwShowing()

	/**
	 * A zaakeigenschap is shown under its own zaak, and answers 404 under another one.
	 */
	public function testAZaakeigenschapIsShownOnlyUnderItsOwnZaak(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$nested = $this->nestedOver(request: $request, zgw: $this->zgwShowing(request: $request, caseUuid: 'zaak-1'));

		$this->assertSame(expected: 200, actual: $nested->zaakeigenschappenShow(zaakUuid: 'zaak-1', uuid: 'ze-1')->getStatus());
		$this->assertSame(expected: 404, actual: $nested->zaakeigenschappenShow(zaakUuid: 'zaak-2', uuid: 'ze-1')->getStatus());
	}//end testAZaakeigenschapIsShownOnlyUnderItsOwnZaak()

	/**
	 * Writing a zaakeigenschap through another zaak's URL answers 404 and reaches no write path.
	 */
	public function testAZaakeigenschapOfAnotherZaakIsNotWritten(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$zgw = $this->zgwShowing(request: $request, caseUuid: 'zaak-1');
		$this->resourcesOf($zgw)->expects($this->never())->method('update');
		$this->resourcesOf($zgw)->expects($this->never())->method('destroy');
		$nested = $this->nestedOver(request: $request, zgw: $zgw);

		$this->assertSame(expected: 404, actual: $nested->zaakeigenschappenUpdate(zaakUuid: 'zaak-2', uuid: 'ze-1')->getStatus());
		$this->assertSame(expected: 404, actual: $nested->zaakeigenschappenPatch(zaakUuid: 'zaak-2', uuid: 'ze-1')->getStatus());
		$this->assertSame(expected: 404, actual: $nested->zaakeigenschappenDestroy(zaakUuid: 'zaak-2', uuid: 'ze-1')->getStatus());
	}//end testAZaakeigenschapOfAnotherZaakIsNotWritten()

	/**
	 * A create whose body names another zaak than the URL answers 400 and creates nothing.
	 */
	public function testACreateForAnotherZaakIsRefused(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => $key === 'zaak' ? 'https://x/apps/dossiq/api/zgw/zaken/v1/zaken/zaak-2' : null);
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->answersOf($zgw)->method('validationError')->willReturnCallback(static fn (array $rule): array => ['detail' => $rule['detail']]);
		$this->resourcesOf($zgw)->expects($this->never())->method('create');

		$response = $this->nestedOver(request: $request, zgw: $zgw)->zaakeigenschappenCreate(zaakUuid: 'zaak-1');

		$this->assertSame(expected: 400, actual: $response->getStatus());
	}//end testACreateForAnotherZaakIsRefused()
}//end class
