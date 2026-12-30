<?php

/**
 * The case acts' route table after the archive acts got their own controller.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

use OCA\Dossiq\Controller\CaseActsController;
use OCA\Dossiq\Controller\CaseArchiveController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every case-act route reaches a public method of its controller, and every public method is routed.
 */
#[UsesClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseArchiveController::class)]
#[CoversClass(\OCA\Dossiq\Controller\CaseActsController::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\RouteOrder::class)]
class CaseArchiveControllerTest extends TestCase {

	/**
	 * Per controller prefix: the methods the routes name, and the URLs they answer.
	 *
	 * @return array<string, array<string, string>> Prefix => method => URL.
	 */
	private function routes(): array {
		$routes = (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->expanded(routes: require __DIR__ . '/../../../appinfo/routes.php');
		$found  = [];
		foreach ($routes['routes'] as $route) {
			[$controller, $method] = explode('#', $route['name']);
			if ($controller === 'caseActs' || $controller === 'caseArchive') {
				$found[$controller][$method] = $route['url'];
			}
		}

		return $found;
	}//end routes()

	/**
	 * The public methods a controller declares itself, constructor excluded, sorted.
	 *
	 * @param class-string $class The controller.
	 *
	 * @return string[]
	 */
	private function routable(string $class): array {
		$names = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			array_filter(
				(new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC),
				static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $class && $method->isConstructor() === false,
			),
		);
		sort($names);

		return array_values($names);
	}//end routable()

	/**
	 * Archive and unarchive moved, at the same URLs; every other act stays on the acts controller.
	 *
	 * @return void
	 */
	public function testTheArchiveActsKeepTheirUrlsOnTheirOwnController(): void {
		$routes = $this->routes();

		$this->assertSame(
			expected: [
				'archive' => '/api/case/{caseId}/archive',
				'unarchive' => '/api/case/{caseId}/unarchive',
			],
			actual: $routes['caseArchive'],
		);
		$this->assertSame(expected: ['archive', 'unarchive'], actual: $this->routable(class: CaseArchiveController::class));

		$acts = array_keys($routes['caseActs']);
		sort($acts);
		$this->assertSame(expected: $acts, actual: $this->routable(class: CaseActsController::class));
		$this->assertLessThanOrEqual(
			9,
			actual: count($acts),
			message: 'nine routed methods and the constructor are the ten phpmd allows without a suppression'
		);
	}//end testTheArchiveActsKeepTheirUrlsOnTheirOwnController()
}//end class
