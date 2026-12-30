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
use OCP\L10N\IFactory;
use OCP\Util;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../../Support/RecordingOcUtil.php';

/**
 * The funnel is an instance with the three calls, and nothing else in `lib/`
 * calls Nextcloud's page-asset API statically.
 *
 * `\OCP\Util::addScript()` reaches into the server (`OC_Util`,
 * `OC\AppScriptDependency`), which a unit test process does not load, so
 * `addScript()` is not run here; the callers guard on that already. `addStyle()`
 * and `addTranslations()` run against a recording `OC_Util` and a fake server.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Support\PageAssets::class)]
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
	/**
	 * `addTranslations()` hands the app to Nextcloud, which asks the l10n
	 * factory for its language and queues that catalogue as a script.
	 *
	 * @return void
	 */
	public function testAddTranslationsQueuesTheAppCatalogue(): void {
		$server = \OC::$server;
		$asked = [];
		\OC::$server = new class ($asked) {
			/**
			 * @param array<int, string> $asked Services asked for, by reference.
			 */
			public function __construct(private array &$asked) {
			}

			/**
			 * @param string $name Service name.
			 *
			 * @return object
			 */
			public function get(string $name): object {
				$this->asked[] = $name;
				return new class {
					/**
					 * @param string $app App id.
					 *
					 * @return string
					 */
					public function findLanguage(string $app): string {
						return 'nl-' . $app;
					}
				};
			}
		};

		$scripts = new \ReflectionProperty(Util::class, 'scripts');
		$before = $scripts->getValue();
		try {
			(new PageAssets())->addTranslations(application: 'pageassetsapp');
			$queued = $scripts->getValue();
		} finally {
			$scripts->setValue(null, $before);
			\OC::$server = $server;
		}

		self::assertSame(expected: [IFactory::class], actual: $asked);
		self::assertSame(expected: ['pageassetsapp/l10n/nl-pageassetsapp'], actual: $queued['pageassetsapp'] ?? null);
	}//end testAddTranslationsQueuesTheAppCatalogue()

	/**
	 * `addStyle()` hands the app and the file through to Nextcloud unchanged.
	 *
	 * @return void
	 */
	public function testAddStyleHandsTheAppAndFileThrough(): void {
		\OC_Util::$styles = [];

		(new PageAssets())->addStyle(application: 'dossiq', file: 'dossiq-main');

		self::assertSame(expected: [['dossiq', 'dossiq-main', false]], actual: \OC_Util::$styles);
	}//end testAddStyleHandsTheAppAndFileThrough()
}//end class
