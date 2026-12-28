<?php

/**
 * Structural guard: the test suite keeps the shape the unit-test-coverage spec promises.
 *
 * Two promises in that spec are about the repository, not about one class: the
 * Newman folder carries a collection together with the environment it runs
 * against, and most source classes have a test that names them. Both decay
 * silently: an environment file deleted in a clean-up, or a wave of new classes
 * nobody tests, leaves every other test green.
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
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The Newman folder and the test-to-source ratio.
 */
#[CoversNothing]
class TestSuiteShapeTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * The share of lib/ classes that must be named by at least one test.
	 *
	 * @var float
	 */
	private const MINIMUM_SHARE = 0.75;

	/**
	 * Newman needs both a collection and an environment to run (REQ: Newman API test collection).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unit-test-coverage/spec.md#scenario-zgw-workflow-collection-exists
	 */
	public function testTheNewmanFolderHoldsACollectionAndAnEnvironment(): void {
		$folder = self::ROOT.'/tests/newman';

		$collections  = glob(pattern: $folder.'/*.postman_collection.json');
		$environments = array_diff(glob(pattern: $folder.'/*.json'), $collections);

		$this->assertNotEmpty(actual: $collections, message: 'tests/newman holds no Postman collection');
		$this->assertNotEmpty(actual: $environments, message: 'tests/newman holds no environment file');
		$this->assertFileExists(filename: $folder.'/zgw-workflow.postman_collection.json');

		$environment = json_decode(json: (string) file_get_contents(filename: $folder.'/dossiq-environment.json'), associative: true);
		$this->assertIsArray(actual: $environment['values'] ?? null, message: 'the environment file carries no values');
	}//end testTheNewmanFolderHoldsACollectionAndAnEnvironment()

	/**
	 * At least three quarters of the classes under lib/ are named by a test (REQ: Test file coverage threshold).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unit-test-coverage/spec.md#scenario-coverage-count
	 */
	public function testMostSourceClassesHaveATest(): void {
		$named = [];
		foreach ($this->phpFiles(dir: self::ROOT.'/tests') as $file) {
			preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', (string) file_get_contents(filename: $file), $words);
			$named += array_fill_keys(keys: $words[0], value: true);
		}

		$sources = $this->phpFiles(dir: self::ROOT.'/lib');
		$tested  = array_filter(
			$sources,
			static fn (string $file): bool => isset($named[basename(path: $file, suffix: '.php')])
		);

		$this->assertGreaterThan(expected: 0, actual: count(value: $sources));
		$share = count(value: $tested) / count(value: $sources);
		$this->assertGreaterThanOrEqual(
			expected: self::MINIMUM_SHARE,
			actual: $share,
			message: sprintf('%d of %d lib/ classes are named by a test', count(value: $tested), count(value: $sources))
		);
	}//end testMostSourceClassesHaveATest()

	/**
	 * Every .php file below a directory, vendor excluded.
	 *
	 * @param string $dir The directory to walk
	 *
	 * @return list<string>
	 */
	private function phpFiles(string $dir): array {
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($walk as $file) {
			$path = $file->getPathname();
			if ($file->getExtension() === 'php' && str_contains(haystack: $path, needle: '/vendor/') === false) {
				$files[] = $path;
			}
		}

		return $files;
	}//end phpFiles()
}//end class
