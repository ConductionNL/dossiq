<?php

/**
 * ShippedManifestCache missing-file and non-object tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Setup;

use OCA\Dossiq\Service\Setup\ShippedManifestCache;
use OCP\ICache;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Setup\ShippedManifestCache
 */
class ShippedManifestCacheCoverageTest extends TestCase {

	/**
	 * A missing file is read fresh every time and never cached.
	 *
	 * @return void
	 */
	public function testMissingFileIsNeverCached(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->never())->method('get');
		$cache->expects($this->never())->method('set');
		$seen = [];

		$result = (new ShippedManifestCache(path: sys_get_temp_dir().'/dq-missing-'.bin2hex(random_bytes(4)).'.json', cache: $cache))
			->derive(
				name: 'steps',
				reader: static function (array $decoded) use (&$seen): array {
					$seen[] = $decoded;
					return ['count' => count($decoded)];
				}
			);

		$this->assertSame(expected: ['count' => 0], actual: $result);
		$this->assertSame(expected: [[]], actual: $seen);
	}//end testMissingFileIsNeverCached()

	/**
	 * A file that is JSON but not an object decodes as empty.
	 *
	 * @return void
	 */
	public function testNonObjectJsonDecodesEmpty(): void {
		$path = sys_get_temp_dir().'/dq-scalar-'.bin2hex(random_bytes(4)).'.json';
		file_put_contents($path, '"just a string"');
		try {
			$this->assertSame(expected: [], actual: (new ShippedManifestCache(path: $path, cache: null))->decode(path: $path));
		} finally {
			unlink($path);
		}
	}//end testNonObjectJsonDecodesEmpty()
}//end class
