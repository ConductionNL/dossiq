<?php

/**
 * Dossiq DrcFileController tests
 *
 * The routes that act on the file of an enkelvoudiginformatieobject left
 * DrcController for their own controller (method-decomposition slice 8dr1).
 * These tests pin that every Documenten route still names a public method of
 * the controller it points at, and that the file routes stop at the token.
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
use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Controller\DrcFileController;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\ZgwDocumentService;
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
use OCA\Dossiq\Tests\Support\DrcControllers;

#[UsesClass(\OCA\Dossiq\Controller\DrcController::class)]
#[UsesClass(\OCA\Dossiq\Controller\ZgwController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentActs::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentDownload::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentLocks::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcDocumentUpdate::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DrcLockCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
#[CoversClass(\OCA\Dossiq\Controller\DrcFileController::class)]
class DrcFileControllerTest extends TestCase {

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
	 * @param string $prefix The route name prefix (e.g. drc).
	 *
	 * @return string[]
	 */
	private function routedMethods(string $prefix): array {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$names  = [];
		foreach ($routes['routes'] as $route) {
			[$controller, $method] = explode('#', $route['name']);
			if ($controller === $prefix) {
				$names[] = $method;
			}
		}

		$names = array_values(array_unique($names));
		sort($names);

		return $names;
	}//end routedMethods()

	/**
	 * Every Documenten route names a public method of its controller, and every public method is routed.
	 *
	 * @return void
	 */
	public function testEveryDocumentenRouteReachesAMethodOfItsController(): void {
		$this->assertSame(
			expected: ['download', 'lock', 'unlock', 'uploadChunk'],
			actual: $this->routedMethods(prefix: 'drcFile')
		);
		$this->assertSame(
			expected: $this->routedMethods(prefix: 'drcFile'),
			actual: $this->ownPublicMethods(class: DrcFileController::class)
		);
		$this->assertSame(
			expected: $this->routedMethods(prefix: 'drc'),
			actual: $this->ownPublicMethods(class: DrcController::class)
		);
	}//end testEveryDocumentenRouteReachesAMethodOfItsController()

	/**
	 * Every file route answers the token refusal before it reads anything.
	 *
	 * @return void
	 */
	public function testEveryFileRouteStopsAtTheToken(): void {
		$refused = new JSONResponse(data: ['code' => 'not_authenticated'], statusCode: 401);
		$zgw     = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->authOf($zgw)->method('refusal')->willReturn($refused);
		$this->bridgeOf($zgw)->expects($this->never())->method('objectService');

		$files = DrcControllers::files(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			zgwService: $zgw,
			l10n: $this->createMock(originalClassName: IL10N::class),
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);

		$this->assertSame(expected: $refused, actual: $files->download(uuid: 'd-1'));
		$this->assertSame(expected: $refused, actual: $files->lock(uuid: 'd-1'));
		$this->assertSame(expected: $refused, actual: $files->unlock(uuid: 'd-1'));
		$this->assertSame(expected: $refused, actual: $files->uploadChunk(uuid: 'd-1'));
	}//end testEveryFileRouteStopsAtTheToken()
}//end class
