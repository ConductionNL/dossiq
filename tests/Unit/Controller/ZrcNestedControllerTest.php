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
}//end class
