<?php

/**
 * The versioned `/api/v1/` aliases of Dossiq's API routes.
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
 * Serves every API route under `/api/v1/` as well as at its unversioned path,
 * which keeps working and is deprecated.
 *
 * `/api/<path>` is also served as `/api/v1/<path>`, with the same controller,
 * requirements and defaults. Routes that already carry a version
 * (`/api/v1/...`, `/api/zgw/zaken/v1/...`) and standard protocol paths
 * ({@see StandardProtocolPaths}) get no alias and are not deprecated.
 *
 * @category Middleware
 * @package  OCA\Dossiq\Middleware\Support
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class ApiPathAliases {

	/**
	 * The prefix of the versioned paths.
	 *
	 * @var string
	 */
	public const VERSION_PREFIX = '/api/v1';

	/**
	 * The date the unversioned paths were deprecated (2026-11-12), as an RFC 9745 `Deprecation` value.
	 *
	 * @var string
	 */
	public const DEPRECATED_SINCE = '@1794441600';

	/**
	 * Unversioned paths that keep no successor, because a route the app already
	 * declares under `/api/v1/` answers their versioned form with something else.
	 *
	 * @var array<string,non-empty-string>
	 */
	public const WITHOUT_SUCCESSOR = [
	];

	/**
	 * Paths whose versioned form has a new name, as a pattern over the
	 * unversioned path and its replacement, which follows the kebab-case rule.
	 *
	 * @var array<non-empty-string,string>
	 */
	public const RENAMED = [
	];

	/**
	 * The pattern of a path that already names a version.
	 *
	 * @var string
	 */
	private const VERSIONED = '#^/api/(?:[a-z0-9-]+/)*v[0-9]{1,3}(?:/|$)#i';

	/**
	 * The route variable a folded route carries its version in: empty or `/v1`.
	 *
	 * Nextcloud's router drops `action` from the parameters before the
	 * controller runs, so controllers receive the same parameters as before.
	 *
	 * @var string
	 */
	public const VERSION_VARIABLE = 'action';

	/**
	 * The start of a folded route's url, which answers `/api/...` and `/api/v1/...`.
	 *
	 * @var string
	 */
	public const FOLDED_PREFIX = '/api{action}';

	/**
	 * Folds a route into the version-capturing form and back.
	 *
	 * @var FoldedApiRoute
	 */
	private readonly FoldedApiRoute $folding;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->folding = new FoldedApiRoute();
	}//end __construct()

	/**
	 * Whether a path is an unversioned API path, deprecated in favour of its `/api/v1/` alias.
	 *
	 * @param string $path An app-relative path or a request path under the app root.
	 *
	 * @return bool True for a deprecated unversioned API path.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function isDeprecated(string $path): bool {
		$relative = (new StandardProtocolPaths())->appRelative(path: $path);
		if (str_starts_with($relative, '/api/') === false || preg_match(self::VERSIONED, $relative) === 1) {
			return false;
		}

		foreach ($this->withoutSuccessor() as $pattern) {
			if (preg_match($pattern, $relative) === 1) {
				return false;
			}
		}

		return (new StandardProtocolPaths())->matches(path: $relative) === false;
	}//end isDeprecated()

	/**
	 * The `/api/v1/` path that replaces a deprecated path, keeping whatever precedes the app root.
	 *
	 * @param string $path A request path, or an app-relative path.
	 *
	 * @return string|null The successor path, or null when the path is not deprecated.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function successorOf(string $path): ?string {
		if ($this->isDeprecated(path: $path) === false) {
			return null;
		}

		$relative = (new StandardProtocolPaths())->appRelative(path: $path);
		$prefix   = substr($path, 0, (strlen($path) - strlen($relative)));

		return $prefix.$this->versioned(path: $this->renamed(path: $relative));
	}//end successorOf()

	/**
	 * A routes.php declaration with an `/api/v1/` alias of every unversioned API route.
	 *
	 * Routes match in declaration order. The aliases come right after the last
	 * route the app already declares under `/api/v1/`, so those keep answering
	 * their paths, and before every other route, so an unversioned route with a
	 * placeholder as its first segment (`/api/{slug}/...`) or a catch-all can
	 * never answer a `/api/v1/` request meant for an alias. Among themselves the
	 * aliases keep the order of the routes they copy.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array<string,array<array-key,mixed>> The declaration with the aliases added to `routes`.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function withVersionedAliases(array $routes): array {
		$declared = $this->declaredKeys(routes: $routes);
		$insertAt = $this->insertionPoint(routes: $routes);
		$aliases  = $this->aliasesOf(routes: $routes, declared: $declared);

		$original         = array_values($routes['routes'] ?? []);
		$routes['routes'] = array_merge(array_slice($original, 0, $insertAt), $aliases, array_slice($original, $insertAt));

		return $routes;
	}//end withVersionedAliases()

	/**
	 * The same declaration as withVersionedAliases(), with fewer routes.
	 *
	 * Nextcloud unserializes the compiled route table of every enabled app on
	 * every request, so each route costs every request. Here an unversioned
	 * route and its `/api/v1/` alias become one route, `/api{action}/<path>`,
	 * whose `action` matches nothing or `/v1`, wherever that answers exactly
	 * the requests the pair answered:
	 *
	 * - a route declared before the last `/api/v1/` route keeps its alias at
	 *   the insertion point, so the declared versioned routes keep answering;
	 * - a route at or after the first route that could match a `/api/v1/`
	 *   path (a placeholder as its first segment, or right after `/api/`, such
	 *   as the SPA catch-all) keeps its alias, placed right before that route;
	 * - every route between them is folded: only routes that cannot match a
	 *   `/api/v1/` path sit between the insertion point and the folded route,
	 *   so its versioned form is answered in the same order as its alias was.
	 *
	 * Readers that list paths read the declaration through expanded().
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array<string,array<array-key,mixed>> The declaration with folded routes and the remaining aliases.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function withVersionedPaths(array $routes): array {
		$plan  = $this->foldingPlan(routes: $routes);
		$parts = ['early' => [], 'late' => [], 'table' => []];
		foreach (array_values($routes['routes'] ?? []) as $index => $route) {
			$parts = $this->placed(parts: $parts, placing: (['route' => $route, 'index' => $index] + $plan));
		}

		$routes['routes'] = $this->assembled(parts: $parts, plan: $plan);

		return $routes;
	}//end withVersionedPaths()

	/**
	 * What withVersionedPaths() places routes by: the declared keys and the two boundaries.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array{declared:array<string,bool>,insertAt:int,capturing:int} The plan.
	 */
	private function foldingPlan(array $routes): array {
		$insertAt = $this->insertionPoint(routes: $routes);

		return [
			'declared'  => $this->declaredKeys(routes: $routes),
			'insertAt'  => $insertAt,
			'capturing' => $this->firstVersionCapturing(routes: array_values($routes['routes'] ?? []), from: $insertAt),
		];
	}//end foldingPlan()

	/**
	 * The parts with one route placed: kept, kept with an early or late alias, or folded.
	 *
	 * @param array<string,list<array<array-key,mixed>>> $parts   The early aliases, late aliases and table so far.
	 * @param array<string,mixed>                        $placing The route, its index and the folding plan.
	 *
	 * @return array<string,list<array<array-key,mixed>>> The parts.
	 */
	private function placed(array $parts, array $placing): array {
		$alias  = $this->aliasOf(route: $placing['route']);
		$bucket = $this->bucketOf(alias: $alias, placing: $placing);
		if ($bucket === 'fold') {
			$parts['table'][] = $this->folding->folded(route: $placing['route']);
			return $parts;
		}

		if ($bucket !== 'none') {
			$parts[$bucket][] = $alias;
		}

		$parts['table'][] = $placing['route'];

		return $parts;
	}//end placed()

	/**
	 * Where a route's alias goes: nowhere (`none`), `early`, `late`, or folded into the route (`fold`).
	 *
	 * @param array<array-key,mixed>|null $alias   The route's alias, null when it needs none.
	 * @param array<string,mixed>         $placing The route, its index and the folding plan.
	 *
	 * @return string The bucket.
	 */
	private function bucketOf(?array $alias, array $placing): string {
		if ($alias === null || isset($placing['declared'][$this->key(route: $alias)]) === true) {
			return 'none';
		}

		if ($placing['index'] < $placing['insertAt']) {
			return 'early';
		}

		if ($placing['index'] < $placing['capturing']) {
			return 'fold';
		}

		return 'late';
	}//end bucketOf()

	/**
	 * The routes in order: the table up to the insertion point, the early aliases,
	 * the table up to the first version-capturing route, the late aliases, the rest.
	 *
	 * @param array<string,list<array<array-key,mixed>>>                    $parts The placed parts.
	 * @param array{declared:array<string,bool>,insertAt:int,capturing:int} $plan  The folding plan.
	 *
	 * @return list<array<array-key,mixed>> The routes.
	 */
	private function assembled(array $parts, array $plan): array {
		return array_merge(
			array_slice($parts['table'], 0, $plan['insertAt']),
			$parts['early'],
			array_slice($parts['table'], $plan['insertAt'], ($plan['capturing'] - $plan['insertAt'])),
			$parts['late'],
			array_slice($parts['table'], $plan['capturing'])
		);
	}//end assembled()

	/**
	 * The declaration withVersionedPaths() folded, as withVersionedAliases() gives it.
	 *
	 * For readers that list paths (tests, documentation): every folded route
	 * is its unversioned route again, and its alias is back at the insertion point.
	 *
	 * @param array<string,array<array-key,mixed>> $routes A declaration from withVersionedPaths().
	 *
	 * @return array<string,array<array-key,mixed>> The declaration with one route per path.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function expanded(array $routes): array {
		$list    = array_values($routes['routes'] ?? []);
		$aliases = $this->placedAliases(routes: $list);

		$plain = [];
		foreach ($list as $route) {
			if ($this->folding->isFolded(route: $route) === true) {
				$plain[] = $this->folding->unfolded(route: $route);
				continue;
			}

			if (isset($aliases[serialize($route)]) === false) {
				$plain[] = $route;
			}
		}

		$routes['routes'] = $plain;

		return $this->withVersionedAliases(routes: $routes);
	}//end expanded()

	/**
	 * The aliases withVersionedPaths() placed as routes of their own, keyed by their serialized form.
	 *
	 * @param list<array<array-key,mixed>> $routes The routes, in order.
	 *
	 * @return array<string,bool> The aliases, as a set.
	 */
	private function placedAliases(array $routes): array {
		$aliases = [];
		foreach ($routes as $route) {
			$alias = $this->aliasOf(route: $route);
			if ($alias !== null && $this->folding->isFolded(route: $route) === false) {
				$aliases[serialize($alias)] = true;
			}
		}

		return $aliases;
	}//end placedAliases()

	/**
	 * The position of the first route at or after a position that could match a `/api/v1/` path.
	 *
	 * Such a route has a placeholder as its first segment, or right after `/api/`.
	 *
	 * @param array<int,array<array-key,mixed>> $routes The routes, in order.
	 * @param int                               $from   The first position to look at.
	 *
	 * @return int The position, or the number of routes when there is none.
	 */
	private function firstVersionCapturing(array $routes, int $from): int {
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
	private function declaredKeys(array $routes): array {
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
	private function insertionPoint(array $routes): int {
		$insertAt = 0;
		foreach (array_values($routes['routes'] ?? []) as $index => $route) {
			if (str_starts_with('/'.ltrim((string) ($route['url'] ?? ''), '/'), self::VERSION_PREFIX.'/') === true) {
				$insertAt = ($index + 1);
			}
		}

		return $insertAt;
	}//end insertionPoint()

	/**
	 * The `/api/v1/` alias of every unversioned API route that is not declared already.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 * @param array<string,bool> $declared The keys of the routes already declared.
	 *
	 * @return array<int,array<array-key,mixed>> The aliases, in the order of the routes they copy.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function aliasesOf(array $routes, array $declared): array {
		$aliases = [];
		foreach (($routes['routes'] ?? []) as $route) {
			$alias = $this->aliasOf(route: $route);
			if ($alias !== null && isset($declared[$this->key(route: $alias)]) === false) {
				$aliases[] = $alias;
			}
		}

		return $aliases;
	}//end aliasesOf()

	/**
	 * The `/api/v1/` alias of one route, or null when the route needs none.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return array<array-key,mixed>|null The alias.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function aliasOf(array $route): ?array {
		$url = '/'.ltrim((string) ($route['url'] ?? ''), '/');
		if ($this->isDeprecated(path: $url) === false || $this->isApiFallback(route: $route) === true) {
			return null;
		}

		return array_merge(
			$route,
			[
				'url'     => $this->versioned(path: $this->renamed(path: $url)),
				'postfix' => ($route['postfix'] ?? '').'v1',
			]
		);
	}//end aliasOf()

	/**
	 * Whether a route is the API fallback, a single placeholder after `/api/` that spans segments.
	 *
	 * It answers every API path no other route does, versioned ones included,
	 * so it needs no alias, and an alias placed before the versioned routes
	 * would take their requests.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return bool True for the API fallback.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function isApiFallback(array $route): bool {
		$url = '/'.ltrim((string) ($route['url'] ?? ''), '/');
		if (preg_match('#^/api/\{(\w+)\}$#', $url, $match) !== 1) {
			return false;
		}

		$requirement = (string) ($route['requirements'][$match[1]] ?? '[^/]+');

		return preg_match('#^(?:'.$requirement.')$#', 'a/b') === 1;
	}//end isApiFallback()

	/**
	 * The current name of a path, which differs from the path only when RENAMED lists it.
	 *
	 * @param string $path An app-relative path.
	 *
	 * @return string The path, renamed where it has a new name.
	 */
	private function renamed(string $path): string {
		foreach ($this->renames() as $pattern => $replacement) {
			$current = preg_replace($pattern, $replacement, $path);
			if (is_string($current) === true && $current !== $path) {
				return $current;
			}
		}

		return $path;
	}//end renamed()

	/**
	 * The renamed paths.
	 *
	 * @return array<non-empty-string,string> The replacements by pattern.
	 */
	private function renames(): array {
		return self::RENAMED;
	}//end renames()

	/**
	 * The patterns of the unversioned paths that keep no successor.
	 *
	 * @return array<string,non-empty-string> The patterns by reason.
	 */
	private function withoutSuccessor(): array {
		return self::WITHOUT_SUCCESSOR;
	}//end withoutSuccessor()

	/**
	 * The verb and path a route registers, which two routes cannot share.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return string The verb and the path with one leading slash.
	 */
	private function key(array $route): string {
		return strtoupper((string) ($route['verb'] ?? 'GET')).' /'.ltrim((string) ($route['url'] ?? ''), '/');
	}//end key()

	/**
	 * The `/api/v1/` form of an unversioned API path.
	 *
	 * @param string $path An app-relative path starting with `/api/`.
	 *
	 * @return string The versioned path.
	 */
	private function versioned(string $path): string {
		return self::VERSION_PREFIX.substr($path, strlen('/api'));
	}//end versioned()
}//end class
