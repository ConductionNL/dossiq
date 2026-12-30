<?php

/**
 * Structural guard: contract queries from launchpad are served by OpenRegister's GraphQL endpoint.
 *
 * The scenario says dossiq's code path "MUST NOT contain a GraphQLResolver
 * class for these queries". That is a property of the source tree, so it is
 * proven by a search that runs on every build.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-procurement-spend-analytics-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Dossiq declares no GraphQL resolver, schema builder or endpoint of its own.
 */
#[CoversNothing]
class NoDossiqSideGraphQLResolverTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * No PHP file under lib/ declares a GraphQL resolver, type or controller, and no route serves GraphQL.
	 *
	 * @spec openspec/specs/dossiq-procurement-spend-analytics-integration/spec.md#scenario-launchpad-queries-dossiq-contracts-via-graphql
	 *
	 * @return void
	 */
	public function testNoDossiqSideGraphQLResolverExists(): void {
		$files = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(self::ROOT.'/lib', RecursiveDirectoryIterator::SKIP_DOTS)
		);
		foreach ($iterator as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		self::assertGreaterThan(expected: 100, actual: count($files), message: 'lib/ was not searched.');

		$found = [];
		foreach ($files as $path) {
			$source = (string) file_get_contents($path);
			if (preg_match('/\b(class|interface|trait)\s+\w*GraphQL\w*/i', $source) === 1) {
				$found[] = $path;
			}
		}

		self::assertSame(expected: [], actual: $found, message: 'A dossiq-side GraphQL class is back.');

		$routes = (string) file_get_contents(self::ROOT.'/appinfo/routes.php');
		self::assertDoesNotMatchRegularExpression(pattern: '/graphql/i', string: $routes, message: 'A GraphQL route is declared in dossiq.');
	}//end testNoDossiqSideGraphQLResolverExists()
}//end class
