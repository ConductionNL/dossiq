<?php

/**
 * PageAssets — Nextcloud's page-asset calls, asked of an instance.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\PageAssets;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The funnel is an instance with the three calls, and nothing else in `lib/`
 * calls Nextcloud's page-asset API statically.
 *
 * `\OCP\Util::addScript()` reaches into the server (`OC_Util`,
 * `OC\AppScriptDependency`), which a unit test process does not load, so the
 * calls themselves are not run here; the callers guard on that already.
 *
 * @covers \OCA\Dossiq\Service\Support\PageAssets
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class PageAssetsTest extends TestCase {

	/**
	 * The three calls are instance methods taking the app and the file by name.
	 *
	 * @return void
	 */
	public function testTheThreeCallsAreInstanceMethods(): void {
		$class = new ReflectionClass(objectOrClass: PageAssets::class);

		self::assertSame(expected: [], actual: $class->getMethods(filter: ReflectionMethod::IS_STATIC));
		self::assertSame(
			expected: ['addScript', 'addStyle', 'addTranslations'],
			actual: array_map(
				callback: static fn (ReflectionMethod $method): string => $method->getName(),
				array: $class->getMethods(filter: ReflectionMethod::IS_PUBLIC)
			)
		);
		self::assertSame(
			expected: ['application', 'file'],
			actual: array_map(
				callback: static fn (\ReflectionParameter $param): string => $param->getName(),
				array: $class->getMethod(name: 'addScript')->getParameters()
			)
		);
	}//end testTheThreeCallsAreInstanceMethods()

	/**
	 * Outside the funnel, no file in `lib/` adds a script, style or
	 * translation through `Util::` directly.
	 *
	 * @return void
	 */
	public function testNothingElseCallsTheStaticApi(): void {
		$lib = dirname(__DIR__, 4) . '/lib';
		$offenders = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$path = (string) $file;
			if (str_ends_with(haystack: $path, needle: '.php') === false
				|| str_ends_with(haystack: $path, needle: '/Service/Support/PageAssets.php') === true
			) {
				continue;
			}

			$source = (string) file_get_contents(filename: $path);
			if (preg_match(pattern: '/\bUtil::add(Script|Style|Translations)\s*\(/', subject: $source) === 1) {
				$offenders[] = substr(string: $path, offset: strlen(string: $lib) + 1);
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testNothingElseCallsTheStaticApi()
}//end class
