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
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\ICache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Setup\ShippedManifestCache::class)]
class ShippedManifestCacheCoverageTest extends TestCase {

	/**
	 * A missing file is read fresh every time and never cached.
	 *
	 * @return void
	 */
	public function testMissingFileIsNeverCached(): void {
		$cache = $this->createMock(ICache::class);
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

	/**
	 * A file whose modification time cannot be read has no key, so nothing is cached.
	 *
	 * @return void
	 */
	public function testAnUnreadableModificationTimeIsNeverCached(): void {
		$path = sys_get_temp_dir().'/dq-mtime-'.bin2hex(random_bytes(4)).'.json';
		file_put_contents($path, '{"a":1}');
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->never())->method('get');
		$cache->expects($this->never())->method('set');
		try {
			$result = FunctionShadow::with(
				'filemtime',
				static fn (string $file): int|false => false,
				static fn (): array => (new ShippedManifestCache(path: $path, cache: $cache))
					->derive(name: 'steps', reader: static fn (array $decoded): array => $decoded)
			);
		} finally {
			unlink($path);
		}

		$this->assertSame(expected: ['a' => 1], actual: $result);
	}//end testAnUnreadableModificationTimeIsNeverCached()

	/**
	 * A file that exists but cannot be read decodes empty.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileDecodesEmpty(): void {
		$path = sys_get_temp_dir().'/dq-unreadable-'.bin2hex(random_bytes(4)).'.json';
		file_put_contents($path, '{"a":1}');
		try {
			$result = FunctionShadow::with(
				'file_get_contents',
				static fn (string $file): string|false => false,
				static fn (): array => (new ShippedManifestCache(path: $path, cache: null))->decode(path: $path)
			);
		} finally {
			unlink($path);
		}

		$this->assertSame(expected: [], actual: $result);
	}//end testAnUnreadableFileDecodesEmpty()
}//end class
