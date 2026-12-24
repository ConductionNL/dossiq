<?php

/**
 * Positions and keys of the routes in a Dossiq routes.php declaration.
 *
 * @category  Middleware
 * @package   OCA\Dossiq\Middleware\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Middleware\Support;

/**
 * Reads where {@see ApiPathAliases} places versioned aliases: the last declared
 * `/api/v1/` route, the first route that could match a `/api/v1/` path, and the
 * verb-and-path key two routes cannot share.
 *
 * @category Middleware
 * @package  OCA\Dossiq\Middleware\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class RouteOrder {

	/**
	 * The position of the first route at or after a position that could match a `/api/v1/` path.
	 *
	 * Such a route has a placeholder as its first segment, or right after `/api/`.
	 *
	 * @param array<int,array<array-key,mixed>> $routes The routes, in order.
	 * @param int                               $from   The first position to look at.
	 *
	 * @return int The position, or the number of routes when there is none.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function firstVersionCapturing(array $routes, int $from): int {
		$count = count($routes);
		for ($index = $from; $index < $count; $index++) {
			$segments = explode('/', ltrim((string) ($routes[$index]['url'] ?? ''), '/'));
			$first    = $segments[0];
			$second   = ($segments[1] ?? '');
			if (str_contains($first, '{') === true || ($first === 'api' && str_contains($second, '{') === true)) {
				return $index;
			}
		}

		return $count;
	}//end firstVersionCapturing()

	/**
	 * The key of every route the declaration already holds.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array<string,bool> The keys, as a set.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function declaredKeys(array $routes): array {
		$declared = [];
		foreach (array_values($routes['routes'] ?? []) as $route) {
			$declared[$this->key(route: $route)] = true;
		}

		return $declared;
	}//end declaredKeys()

	/**
	 * The position right after the last route already declared under `/api/v1/`.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return int The position, 0 when there is none.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function insertionPoint(array $routes): int {
		$insertAt = 0;
		foreach (array_values($routes['routes'] ?? []) as $index => $route) {
			if (str_starts_with('/'.ltrim((string) ($route['url'] ?? ''), '/'), ApiPathAliases::VERSION_PREFIX.'/') === true) {
				$insertAt = ($index + 1);
			}
		}

		return $insertAt;
	}//end insertionPoint()

	/**
	 * The verb and path a route registers, which two routes cannot share.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return string The verb and the path with one leading slash.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function key(array $route): string {
		return strtoupper((string) ($route['verb'] ?? 'GET')).' /'.ltrim((string) ($route['url'] ?? ''), '/');
	}//end key()
}//end class
