<?php

/**
 * Unit tests for the folded `/api{action}/` routes.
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

use OCA\Dossiq\Middleware\Support\ApiPathAliases;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An unversioned route and its `/api/v1/` alias become one route wherever that
 * answers the same requests in the same order, and expanded() gives back the
 * declaration withVersionedAliases() gives.
 */
#[CoversClass(\OCA\Dossiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\FoldedApiRoute::class)]
#[UsesClass(\OCA\Dossiq\Middleware\Support\RouteOrder::class)]
class ApiPathAliasesFoldedTest extends TestCase {

	/**
	 * A declaration with a declared versioned route, an unversioned route before
	 * it, plain routes, a declared twin and the SPA catch-all.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function declaration(): array {
		return [
			'routes' => [
				['name' => 'early#show', 'url' => '/api/early/{id}', 'verb' => 'GET'],
				['name' => 'things#versioned', 'url' => '/api/v1/other/x', 'verb' => 'GET'],
				['name' => 'things#index', 'url' => '/api/things/{id}/parts', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
				['name' => 'things#update', 'url' => 'api/things/all/parts', 'verb' => 'PUT', 'postfix' => 'put'],
				['name' => 'other#legacy', 'url' => '/api/other/x', 'verb' => 'GET'],
				['name' => 'other#post', 'url' => '/api/other/x', 'verb' => 'POST'],
				['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
				['name' => 'dashboard#catchAll', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.+'], 'defaults' => ['path' => '']],
				['name' => 'late#show', 'url' => '/api/late', 'verb' => 'GET'],
			],
		];
	}//end declaration()

	/**
	 * Routes between the declared versioned routes and the catch-all are folded;
	 * the others keep their alias, in a place that answers the same requests.
	 *
	 * @return void
	 */
	public function testRoutesFoldWhereTheyAnswerTheSameRequests(): void {
		$folded = (new ApiPathAliases())->withVersionedPaths(routes: self::declaration());

		$this->assertSame(
			expected: [
				'GET /api/early/{id}',
				'GET /api/v1/other/x',
				'GET /api/v1/early/{id}',
				'GET /api{action}/things/{id}/parts',
				'PUT api{action}/things/all/parts',
				'GET /api/other/x',
				'POST /api{action}/other/x',
				'GET /',
				'GET /api/v1/late',
				'GET /{path}',
				'GET /api/late',
			],
			actual: array_map(
				static fn (array $route): string => $route['verb'].' '.$route['url'],
				$folded['routes']
			)
		);
		$this->assertSame(expected: ['id' => '\d+', 'action' => '(?:/v1)?'], actual: $folded['routes'][3]['requirements']);
		$this->assertSame(expected: ['action' => ''], actual: $folded['routes'][3]['defaults']);
		$this->assertSame(expected: 'things#index', actual: $folded['routes'][3]['name']);
		$this->assertArrayNotHasKey(key: 'postfix', array: $folded['routes'][3]);
	}//end testRoutesFoldWhereTheyAnswerTheSameRequests()

	/**
	 * Expanded, the folded declaration is exactly the declaration with aliases.
	 *
	 * @return void
	 */
	public function testExpandedGivesTheAliasedDeclaration(): void {
		$aliases = new ApiPathAliases();

		$this->assertSame(
			expected: $aliases->withVersionedAliases(routes: self::declaration()),
			actual: $aliases->expanded(routes: $aliases->withVersionedPaths(routes: self::declaration()))
		);
	}//end testExpandedGivesTheAliasedDeclaration()

	/**
	 * The shipped routes.php folds, has fewer routes, and expands to one route per path again.
	 *
	 * @return void
	 */
	public function testTheShippedDeclarationFolds(): void {
		$declared = require dirname(__DIR__, 4).'/appinfo/routes.php';
		$expanded = (new ApiPathAliases())->expanded(routes: $declared);

		$folded = array_filter(
			$declared['routes'],
			static fn (array $route): bool => str_starts_with((string) $route['url'], ApiPathAliases::FOLDED_PREFIX)
		);
		$this->assertNotSame(expected: [], actual: $folded);
		$this->assertSame(expected: count($expanded['routes']), actual: (count($declared['routes']) + count($folded)));
		foreach ($expanded['routes'] as $route) {
			$this->assertStringNotContainsString(needle: '{action}', haystack: (string) $route['url']);
		}
	}//end testTheShippedDeclarationFolds()

	/**
	 * Without a route that could take a `/api/v1/` request (no placeholder first
	 * segment, none right after `/api/`), every unversioned route after the
	 * declared versioned ones folds, through to the end of the table.
	 *
	 * @return void
	 */
	public function testEveryLaterRouteFoldsWhenNoRouteCapturesAVersion(): void {
		$folded = (new ApiPathAliases())->withVersionedPaths(
			routes: [
				'routes' => [
					['name' => 'things#versioned', 'url' => '/api/v1/other/x', 'verb' => 'GET'],
					['name' => 'things#index', 'url' => '/api/things', 'verb' => 'GET'],
					['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
					['name' => 'late#show', 'url' => '/api/late', 'verb' => 'GET'],
				],
			]
		);

		$this->assertSame(
			expected: ['GET /api/v1/other/x', 'GET /api{action}/things', 'GET /', 'GET /api{action}/late'],
			actual: array_map(
				static fn (array $route): string => $route['verb'].' '.$route['url'],
				$folded['routes']
			)
		);
	}//end testEveryLaterRouteFoldsWhenNoRouteCapturesAVersion()
}//end class
