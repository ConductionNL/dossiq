<?php

/**
 * dossiq builds no event machinery and no HTTP route to OpenRegister of its own.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Source scans over lib/: events go through Nextcloud's dispatcher and
 * OpenRegister objects through its services, never through a local copy.
 */
class NoAppLocalPlumbingTest extends TestCase {

	/**
	 * Every PHP file under a directory of lib/, path to source.
	 *
	 * @param string $dir The directory below lib/, '' for all of it.
	 *
	 * @return array<string, string>
	 */
	private static function sources(string $dir): array {
		$root    = dirname(__DIR__, 3) . '/lib/' . $dir;
		$sources = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$sources[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		return $sources;
	}//end sources()

	/**
	 * No service declares an event emitter or dispatcher of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-spend-analytics-integration/spec.md
	 */
	public function testNoServiceDeclaresItsOwnEventMachinery(): void {
		$sources = self::sources(dir: 'Service');
		$this->assertGreaterThan(500, count($sources), 'lib/Service was read');

		$found = [];
		foreach ($sources as $path => $source) {
			if (preg_match('/^\s*(?:final\s+|abstract\s+)?(?:class|interface)\s+\w*(?:EventEmitter|EventDispatcher)\w*/m', $source) === 1) {
				$found[] = $path;
			}
		}

		$this->assertSame([], $found);
	}//end testNoServiceDeclaresItsOwnEventMachinery()

	/**
	 * No file both names the OpenRegister objects API and holds an HTTP client.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-store-surface/spec.md
	 */
	public function testNoFileFetchesTheObjectsApiOverHttp(): void {
		$sources = self::sources(dir: '');
		$naming  = array_filter($sources, static fn (string $source): bool => str_contains($source, '/api/objects'));
		$this->assertNotSame([], $naming, 'the scan sees the files that name the objects API');

		$found = [];
		foreach ($naming as $path => $source) {
			if (preg_match('/IClientService|GuzzleHttp|curl_init|OCP\\\\Http\\\\Client/', $source) === 1) {
				$found[] = $path;
			}
		}

		$this->assertSame([], $found);
	}//end testNoFileFetchesTheObjectsApiOverHttp()
}//end class
