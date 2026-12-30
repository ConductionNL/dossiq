<?php

/**
 * Unit tests for the positions and keys of routes in a declaration.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Middleware\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Middleware\Support;

use OCA\Dossiq\Middleware\Support\RouteOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The aliases go after the last declared `/api/v1/` route and before the first
 * route that could take a `/api/v1/` request; two routes share a key only when
 * verb and path match.
 *
 * @spec openspec/specs/api-contract/spec.md
 */
#[CoversClass(\OCA\Dossiq\Middleware\Support\RouteOrder::class)]
class RouteOrderTest extends TestCase {

	/**
	 * The insertion point is right after the last `/api/v1/` route, wherever it sits.
	 *
	 * @return void
	 */
	public function testTheInsertionPointFollowsTheLastVersionedRoute(): void {
		$order  = new RouteOrder();
		$routes = ['routes' => [
			['url' => '/api/things'],
			['url' => 'api/v1/things/{id}'],
			['url' => '/api/parts'],
			['url' => '/api/v1/parts'],
			['url' => '/api/other'],
		]];

		self::assertSame(4, $order->insertionPoint(routes: $routes));
		self::assertSame(0, $order->insertionPoint(routes: ['routes' => [['url' => '/api/things']]]));
	}//end testTheInsertionPointFollowsTheLastVersionedRoute()

	/**
	 * A placeholder as the first segment, or right after `/api/`, could match `/api/v1/`.
	 *
	 * @return void
	 */
	public function testTheFirstVersionCapturingRouteHasAPlaceholderUpFront(): void {
		$order  = new RouteOrder();
		$routes = [
			['url' => '/api/things/{id}'],
			['url' => '/api/{slug}/parts'],
			['url' => '/{path}'],
		];

		self::assertSame(1, $order->firstVersionCapturing(routes: $routes, from: 0));
		self::assertSame(2, $order->firstVersionCapturing(routes: $routes, from: 2));
		self::assertSame(1, $order->firstVersionCapturing(routes: [['url' => '/api/things']], from: 0));
	}//end testTheFirstVersionCapturingRouteHasAPlaceholderUpFront()

	/**
	 * The key is the upper-case verb, GET by default, and the path with one leading slash.
	 *
	 * @return void
	 */
	public function testTheKeyIsVerbAndPath(): void {
		$order = new RouteOrder();

		self::assertSame('GET /api/things', $order->key(route: ['url' => 'api/things']));
		self::assertSame('POST /api/things', $order->key(route: ['url' => '/api/things', 'verb' => 'post']));
		self::assertSame(
			['GET /api/a' => true, 'DELETE /api/a' => true],
			$order->declaredKeys(routes: ['routes' => [['url' => '/api/a'], ['url' => '/api/a', 'verb' => 'DELETE']]])
		);
	}//end testTheKeyIsVerbAndPath()
}//end class
