<?php

/**
 * Dossiq ZrcNestedController tests
 *
 * The routes nested under a Zaken resource left ZrcController for their own
 * controller (method-decomposition slice 8zr4). These tests pin that every
 * Zaken route still names a public method of the controller it points at, and
 * that the audit trail is answered for the Zaken register.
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Controller\ZrcNestedController;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\Zaakdossier\DocumentJoinHoming;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @covers \OCA\Dossiq\Controller\ZrcNestedController
 * @uses   \OCA\Dossiq\Controller\ZrcController
 * @uses   \OCA\Dossiq\Controller\ZgwController
 */
class ZrcNestedControllerTest extends TestCase {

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
			[
				'audittrailIndex', 'audittrailShow', 'zaakbesluitenIndex',
				'zaakeigenschappenCreate', 'zaakeigenschappenDestroy', 'zaakeigenschappenIndex',
				'zaakeigenschappenPatch', 'zaakeigenschappenShow', 'zaakeigenschappenUpdate',
			],
			$this->routedMethods(prefix: 'zrcNested')
		);
		$this->assertSame($this->routedMethods(prefix: 'zrcNested'), $this->ownPublicMethods(class: ZrcNestedController::class));
		$this->assertSame(
			['create', 'destroy', 'index', 'patch', 'show', 'update', 'zoek'],
			$this->routedMethods(prefix: 'zrc')
		);
		$this->assertSame($this->routedMethods(prefix: 'zrc'), $this->ownPublicMethods(class: ZrcController::class));
	}//end testEveryZakenRouteReachesAMethodOfItsController()

	/**
	 * The audit trail of a Zaken resource is asked of the zaken register once the token is valid.
	 *
	 * @return void
	 */
	public function testTheAuditTrailIsAnsweredForTheZakenRegister(): void {
		$request = $this->createMock(IRequest::class);
		$zgw = $this->createMock(ZgwService::class);
		$zgw->method('validateJwtAuth')->willReturn(null);
		$list = new JSONResponse(data: ['list']);
		$entry = new JSONResponse(data: ['entry']);
		$zgw->expects($this->once())->method('handleAudittrailIndex')->with($request, 'zaken', 'statussen', 's-1')->willReturn($list);
		$zgw->expects($this->once())->method('handleAudittrailShow')->with($request, 'zaken', 'statussen', 's-1', 'a-1')->willReturn($entry);

		$nested = new ZrcNestedController(
			request: $request,
			zgwService: $zgw,
			zaken: new ZrcController(
				request: $request,
				zgwService: $zgw,
				l10n: $this->createMock(IL10N::class),
				caseRelationService: $this->createMock(CaseRelationService::class),
				statusEffects: $this->createMock(ZrcStatusEffects::class),
				joinHoming: $this->createMock(DocumentJoinHoming::class),
			),
		);

		$this->assertSame($list, $nested->audittrailIndex(resource: 'statussen', uuid: 's-1'));
		$this->assertSame($entry, $nested->audittrailShow(resource: 'statussen', uuid: 's-1', auditUuid: 'a-1'));
	}//end testTheAuditTrailIsAnsweredForTheZakenRegister()
}//end class
