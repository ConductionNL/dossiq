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
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

/**
 * @covers \OCA\Dossiq\Controller\ZrcNestedController
 * @uses   \OCA\Dossiq\Controller\ZrcController
 * @uses   \OCA\Dossiq\Controller\ZgwController
 * @uses \OCA\Dossiq\Controller\Support\ZrcCaseParts
 * @uses \OCA\Dossiq\Controller\Support\ZrcWriteParts
 * @uses \OCA\Dossiq\Middleware\Support\ApiPathAliases
 * @uses \OCA\Dossiq\Middleware\Support\StandardProtocolPaths
 */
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
	 * A nested controller over a Zaken controller mock.
	 *
	 * @param ZrcController $zaken The Zaken controller
	 * @param ZgwService    $zgw   The ZGW service
	 *
	 * @return ZrcNestedController
	 */
	private function nestedOver(ZrcController $zaken, ZgwService $zgw): ZrcNestedController {
		return new ZrcNestedController(
			request: $this->createMock(originalClassName: IRequest::class),
			zgwService: $zgw,
			zaken: $zaken,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end nestedOver()

	/**
	 * A zaakeigenschap of the zaak in the URL is shown; one of another zaak is not found.
	 *
	 * @return void
	 */
	public function testAZaakeigenschapIsShownOnlyUnderItsOwnZaak(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$notFound = new JSONResponse(data: ['detail' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		$this->answersOf($zgw)->method('notFound')->willReturn($notFound);
		$shown = new JSONResponse(data: ['url' => 'e-1', 'zaak' => 'https://zgw.test/zaken/api/v1/zaken/zaak-1']);
		$zaken = $this->createMock(originalClassName: ZrcController::class);
		$zaken->method('show')->with('zaakeigenschappen', 'e-1')->willReturn($shown);

		$nested = $this->nestedOver(zaken: $zaken, zgw: $zgw);

		$this->assertSame(expected: $shown, actual: $nested->zaakeigenschappenShow(zaakUuid: 'zaak-1', uuid: 'e-1'));
		$this->assertSame(expected: $notFound, actual: $nested->zaakeigenschappenShow(zaakUuid: 'zaak-2', uuid: 'e-1'));
	}//end testAZaakeigenschapIsShownOnlyUnderItsOwnZaak()

	/**
	 * Update, patch and destroy of another zaak's zaakeigenschap never reach the Zaken controller.
	 *
	 * @return void
	 */
	public function testAnotherZaaksZaakeigenschapIsNotWritten(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$notFound = new JSONResponse(data: ['detail' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		$this->answersOf($zgw)->method('notFound')->willReturn($notFound);
		$zaken = $this->createMock(originalClassName: ZrcController::class);
		$zaken->method('show')->willReturn(new JSONResponse(data: ['zaak' => 'https://zgw.test/zaken/api/v1/zaken/zaak-1']));
		$zaken->expects($this->never())->method('update');
		$zaken->expects($this->never())->method('patch');
		$zaken->expects($this->never())->method('destroy');

		$nested = $this->nestedOver(zaken: $zaken, zgw: $zgw);

		$this->assertSame(expected: $notFound, actual: $nested->zaakeigenschappenUpdate(zaakUuid: 'zaak-2', uuid: 'e-1'));
		$this->assertSame(expected: $notFound, actual: $nested->zaakeigenschappenPatch(zaakUuid: 'zaak-2', uuid: 'e-1'));
		$this->assertSame(expected: $notFound, actual: $nested->zaakeigenschappenDestroy(zaakUuid: 'zaak-2', uuid: 'e-1'));
	}//end testAnotherZaaksZaakeigenschapIsNotWritten()

	/**
	 * Under its own zaak a write runs; after a failed read the route's own path answers.
	 *
	 * @return void
	 */
	public function testOwnZaakWritesRunAndAFailedReadAnswers(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$written = new JSONResponse(data: ['written']);
		$denied = new JSONResponse(data: ['detail' => 'denied'], statusCode: Http::STATUS_FORBIDDEN);
		$zaken = $this->createMock(originalClassName: ZrcController::class);
		$zaken->method('show')->willReturnCallback(
			fn (string $resource, string $uuid): JSONResponse => $uuid === 'e-1'
				? new JSONResponse(data: ['zaak' => 'https://zgw.test/zaken/api/v1/zaken/zaak-1/'])
				: $denied
		);
		$zaken->expects($this->once())->method('patch')->with('zaakeigenschappen', 'e-1')->willReturn($written);
		$zaken->expects($this->once())->method('destroy')->with('zaakeigenschappen', 'e-2')->willReturn($denied);

		$nested = $this->nestedOver(zaken: $zaken, zgw: $zgw);

		$this->assertSame(expected: $written, actual: $nested->zaakeigenschappenPatch(zaakUuid: 'zaak-1', uuid: 'e-1'));
		$this->assertSame(expected: $denied, actual: $nested->zaakeigenschappenDestroy(zaakUuid: 'zaak-1', uuid: 'e-2'));
	}//end testOwnZaakWritesRunAndAFailedReadAnswers()

	/**
	 * A zaakeigenschap whose body names another zaak is refused with 400; its own zaak reaches create.
	 *
	 * @return void
	 */
	public function testCreateRefusesABodyForAnotherZaak(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->partsOf($zgw)->method('body')->willReturn(['zaak' => 'https://zgw.test/zaken/api/v1/zaken/zaak-1']);
		$created = new JSONResponse(data: ['created'], statusCode: Http::STATUS_CREATED);
		$zaken = $this->createMock(originalClassName: ZrcController::class);
		$zaken->expects($this->once())->method('create')->with('zaakeigenschappen')->willReturn($created);

		$nested = $this->nestedOver(zaken: $zaken, zgw: $zgw);

		$refused = $nested->zaakeigenschappenCreate(zaakUuid: 'zaak-2');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refused->getStatus());
		$this->assertSame(expected: 'zaak', actual: $refused->getData()['invalidParams'][0]['name']);
		$this->assertSame(expected: $created, actual: $nested->zaakeigenschappenCreate(zaakUuid: 'zaak-1'));
	}//end testCreateRefusesABodyForAnotherZaak()
}//end class
