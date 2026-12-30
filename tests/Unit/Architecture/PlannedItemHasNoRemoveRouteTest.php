<?php

/**
 * Dossiq Planned Item Has No Remove Route Test
 *
 * A planned item lives in the person's own calendar, so it is removed there:
 * Dossiq offers no second remove route for it (my-work, REQ-QUEUE).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use OCA\Dossiq\Controller\PersonalQueueController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The routes and the controller of the personal queue's planned items.
 */
final class PlannedItemHasNoRemoveRouteTest extends TestCase {
	/**
	 * The routes that address planned items.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function plannedItemRoutes(): array {
		$routes = require __DIR__.'/../../../appinfo/routes.php';
		$all    = array_merge($routes['routes'] ?? [], $routes['ocs'] ?? []);

		return array_values(array_filter($all, static fn (array $route): bool => str_contains((string) ($route['url'] ?? ''), 'planned-item')));
	}//end plannedItemRoutes()

	/**
	 * A planned item can be written and its defaults read, but no route removes or changes one.
	 *
	 * @return void
	 */
	public function testNoRouteRemovesAPlannedItem(): void {
		$routes = $this->plannedItemRoutes();
		$this->assertNotSame([], $routes);

		$names = array_map(static fn (array $route): string => $route['name'], $routes);
		$this->assertContains('personalQueue#planItem', $names);

		foreach ($routes as $route) {
			$this->assertContains(strtoupper((string) ($route['verb'] ?? 'GET')), ['GET', 'POST'], $route['name'].' must not remove or change a planned item');
			$this->assertDoesNotMatchRegularExpression('/(remove|delete|unplan|cancel)/i', $route['name'].' '.$route['url']);
		}
	}//end testNoRouteRemovesAPlannedItem()

	/**
	 * The personal queue controller has no action that removes a planned item.
	 *
	 * @return void
	 */
	public function testTheControllerHasNoRemoveAction(): void {
		$methods = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(PersonalQueueController::class))->getMethods(ReflectionMethod::IS_PUBLIC)
		);

		$this->assertContains('planItem', $methods);
		foreach ($methods as $method) {
			$this->assertDoesNotMatchRegularExpression('/^(remove|delete|unplan|cancel)/i', $method);
		}
	}//end testTheControllerHasNoRemoveAction()
}//end class
