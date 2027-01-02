<?php

/**
 * Structural guard: three surfaces a change removed stay removed.
 *
 * Each scenario below says "the codebase is inspected, the thing is gone".
 * A removal is only proven by a search that runs on every build: a later
 * change that restores the file or the method would otherwise read as
 * finished work, because nothing calls the removed surface any more.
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
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Supplier aggregation services, the unguarded advice shortcuts and the
 * bespoke per-case map tab are absent.
 */
#[CoversNothing]
class RemovedSurfacesStayRemovedTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * No supplier performance or scorecard aggregation service is declared.
	 *
	 * @spec openspec/specs/dossiq-procurement-supplier-management/spec.md#scenario-reviewer-scans-for-the-aggregation-anti-pattern
	 *
	 * @return void
	 */
	public function testNoSupplierAggregationServiceIsDeclared(): void {
		$files = $this->filesUnder(dir: 'lib', extension: 'php');
		self::assertGreaterThan(100, actual: count($files), message: 'lib/ was not searched.');

		$found = [];
		foreach ($files as $path) {
			$source = (string) file_get_contents($path);
			if (preg_match('/\bclass\s+\w*Supplier(Performance|Scorecard)Service\w*/', $source) === 1) {
				$found[] = $path;
			}
		}

		self::assertSame(expected: [], actual: $found, message: 'A supplier aggregation service is back in dossiq.');
	}//end testNoSupplierAggregationServiceIsDeclared()

	/**
	 * A supplier is saved through OpenRegister's generic API: dossiq declares no
	 * supplier controller, no supplier service or lifecycle class, and no route.
	 *
	 * @spec openspec/specs/dossiq-procurement-supplier-management/spec.md#scenario-a-supplier-is-created-via-ors-generic-api
	 *
	 * @return void
	 */
	public function testNoDossiqSideSupplierWritePathExists(): void {
		$files = $this->filesUnder(dir: 'lib', extension: 'php');
		self::assertGreaterThan(100, actual: count($files), message: 'lib/ was not searched.');

		$found = [];
		foreach ($files as $path) {
			$source = (string) file_get_contents($path);
			if (preg_match('/\bclass\s+Supplier(\w*Controller|Service|LifecycleService|Mapper)\b/', $source) === 1
				|| preg_match('/function\s+transition\w*Supplier|function\s+Supplier\w*transition/i', $source) === 1
			) {
				$found[] = $path;
			}
		}

		self::assertSame(expected: [], actual: $found, message: 'A dossiq-side supplier write path is back.');

		$routes = (string) file_get_contents(self::ROOT.'/appinfo/routes.php');
		self::assertDoesNotMatchRegularExpression('/supplier/i', $routes, 'A supplier route is declared in dossiq.');
	}//end testNoDossiqSideSupplierWritePathExists()

	/**
	 * AdviceService has no submitAdvice()/cancelAdvice(), and transitionStatus()
	 * authorizes before it applies the move.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md#scenario-submitadvice-and-canceladvice-no-longer-exist
	 *
	 * @return void
	 */
	public function testAdviceShortcutsAreGoneAndTheLivePathIsGuarded(): void {
		$source = (string) file_get_contents(self::ROOT.'/lib/Service/AdviceService.php');

		self::assertDoesNotMatchRegularExpression(pattern: '/function\s+submitAdvice\s*\(/', string: $source);
		self::assertDoesNotMatchRegularExpression(pattern: '/function\s+cancelAdvice\s*\(/', string: $source);

		$matched = preg_match('/function\s+transitionStatus\s*\((.*?)\}\/\/end transitionStatus\(\)/s', $source, $body);
		self::assertSame(expected: 1, actual: $matched, message: 'transitionStatus() was not found.');

		$guard = strpos($body[1], '->assertTransitionAuthorized(');
		$apply = strpos($body[1], '->applyTransition(');
		self::assertNotFalse(condition: $guard, message: 'transitionStatus() does not authorize.');
		self::assertNotFalse(condition: $apply, message: 'transitionStatus() does not apply the move.');
		self::assertLessThan($apply, actual: $guard, message: 'transitionStatus() applies before it authorizes.');
	}//end testAdviceShortcutsAreGoneAndTheLivePathIsGuarded()

	/**
	 * The bespoke LocationTab.vue is gone, and the case detail draws its
	 * locations with the library map widget in the Locations card.
	 *
	 * @spec openspec/specs/case-map-via-maps-leaf/spec.md#scenario-the-bespoke-per-case-map-surface-is-removed
	 *
	 * @return void
	 */
	public function testTheBespokeCaseMapTabIsGone(): void {
		$names = array_map(callback: 'basename', array: $this->filesUnder(dir: 'src', extension: 'vue'));
		self::assertGreaterThan(50, actual: count($names), message: 'src/ was not searched.');
		self::assertNotContains(needle: 'LocationTab.vue', haystack: $names);

		$manifest = (string) file_get_contents(self::ROOT.'/src/manifest.json');
		self::assertMatchesRegularExpression(
			pattern: '/"label":\s*"Locations",\s*"widget":\s*\{\s*"id":\s*"case-location-map",\s*"type":\s*"map"/',
			string: $manifest,
			message: 'The case detail has no Locations card drawn by the library map.'
		);
	}//end testTheBespokeCaseMapTabIsGone()

	/**
	 * Every file with the given extension under a top-level directory.
	 *
	 * @param string $dir       Directory relative to the repository root.
	 * @param string $extension File extension without the dot.
	 *
	 * @return string[] Absolute paths.
	 */
	private function filesUnder(string $dir, string $extension): array {
		$files    = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(self::ROOT.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS)
		);
		foreach ($iterator as $file) {
			if ($file->isFile() === true && $file->getExtension() === $extension) {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}//end filesUnder()
}//end class
