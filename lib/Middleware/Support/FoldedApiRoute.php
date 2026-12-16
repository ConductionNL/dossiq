<?php

/**
 * The folded form of a Dossiq API route, which serves `/api/<path>` and `/api/v1/<path>` from one route.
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
 * Folds a route into its version-capturing form ({@see ApiPathAliases::FOLDED_PREFIX}), tells one apart, and unfolds it.
 *
 * @category Middleware
 * @package  OCA\Dossiq\Middleware\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class FoldedApiRoute {

	/**
	 * What the version variable of a folded route matches: nothing or `/v1`.
	 *
	 * @var string
	 */
	private const VERSION_REQUIREMENT = '(?:/v1)?';

	/**
	 * Whether a route is a folded route.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return bool True when its url starts with the folded prefix.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function isFolded(array $route): bool {
		return str_starts_with('/'.ltrim((string) ($route['url'] ?? ''), '/'), ApiPathAliases::FOLDED_PREFIX) === true;
	}//end isFolded()

	/**
	 * One route answering both the unversioned path and its `/api/v1/` form.
	 *
	 * @param array<array-key,mixed> $route An unversioned API route.
	 *
	 * @return array<array-key,mixed> The folded route.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function folded(array $route): array {
		$url   = (string) ($route['url'] ?? '');
		$slash = '';
		if (str_starts_with($url, '/') === true) {
			$slash = '/';
		}

		$route['url']          = $slash.ltrim(ApiPathAliases::FOLDED_PREFIX, '/').substr(ltrim($url, '/'), strlen('api'));
		$route['requirements'] = (($route['requirements'] ?? []) + [ApiPathAliases::VERSION_VARIABLE => self::VERSION_REQUIREMENT]);
		$route['defaults']     = (($route['defaults'] ?? []) + [ApiPathAliases::VERSION_VARIABLE => '']);

		return $route;
	}//end folded()

	/**
	 * The unversioned route a folded route came from.
	 *
	 * @param array<array-key,mixed> $route A folded route.
	 *
	 * @return array<array-key,mixed> The unversioned route.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function unfolded(array $route): array {
		$url   = (string) $route['url'];
		$slash = '';
		if (str_starts_with($url, '/') === true) {
			$slash = '/';
		}

		$route['url'] = $slash.'api'.substr(ltrim($url, '/'), (strlen(ApiPathAliases::FOLDED_PREFIX) - 1));
		unset($route['requirements'][ApiPathAliases::VERSION_VARIABLE], $route['defaults'][ApiPathAliases::VERSION_VARIABLE]);

		foreach (['requirements', 'defaults'] as $part) {
			if (($route[$part] ?? null) === []) {
				unset($route[$part]);
			}
		}

		return $route;
	}//end unfolded()
}//end class
