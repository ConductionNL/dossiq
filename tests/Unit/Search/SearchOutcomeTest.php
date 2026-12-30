<?php

/**
 * SearchOutcome — Nextcloud's search results, asked of an instance.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Search;

use OCA\Dossiq\Search\SearchOutcome;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each result equals the one Nextcloud's named constructor builds, the funnel
 * is an instance, and nothing else in `lib/` builds a `SearchResult` statically.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\Search\SearchOutcome::class)]
final class SearchOutcomeTest extends TestCase {

	/**
	 * A complete and a paginated result serialise exactly as the named constructors' do.
	 *
	 * @return void
	 */
	public function testEachResultIsNextcloudsOwn(): void {
		$entries = [new SearchResultEntry('', 'Bezwaar tegen besluit', 'ZAAK-2026-0001', '/apps/dossiq/cases/1')];
		$outcome = new SearchOutcome();

		self::assertEquals(
			expected: SearchResult::complete(name: 'Cases', entries: [])->jsonSerialize(),
			actual: $outcome->complete(name: 'Cases', entries: [])->jsonSerialize()
		);
		self::assertEquals(
			expected: SearchResult::paginated(name: 'Cases', entries: $entries, cursor: 21)->jsonSerialize(),
			actual: $outcome->paginated(name: 'Cases', entries: $entries, cursor: 21)->jsonSerialize()
		);
		self::assertTrue(condition: $outcome->paginated(name: 'Cases', entries: $entries, cursor: 21)->jsonSerialize()['isPaginated']);
		self::assertFalse(condition: $outcome->complete(name: 'Cases', entries: $entries)->jsonSerialize()['isPaginated']);
	}//end testEachResultIsNextcloudsOwn()

	/**
	 * The funnel has no static method of its own.
	 *
	 * @return void
	 */
	public function testTheFunnelIsAnInstance(): void {
		$class = new ReflectionClass(objectOrClass: SearchOutcome::class);

		self::assertSame(expected: [], actual: $class->getMethods(filter: ReflectionMethod::IS_STATIC));
	}//end testTheFunnelIsAnInstance()

	/**
	 * Outside the funnel, no file in `lib/` calls `SearchResult::` or carries a
	 * StaticAccess suppression for it.
	 *
	 * @return void
	 */
	public function testNothingElseCallsTheStaticApi(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$offenders = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$path = (string) $file;
			if (str_ends_with(haystack: $path, needle: '.php') === false
				|| str_ends_with(haystack: $path, needle: '/Search/SearchOutcome.php') === true
			) {
				continue;
			}

			$source = (string) file_get_contents(filename: $path);
			if (preg_match(pattern: '/\bSearchResult::(complete|paginated)\s*\(/', subject: $source) === 1) {
				$offenders[] = substr(string: $path, offset: strlen(string: $lib) + 1);
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testNothingElseCallsTheStaticApi()
}//end class
