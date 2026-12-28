<?php

/**
 * A result derived from a shipped file is kept per version of that file.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Setup;

use OCA\Dossiq\Service\Setup\ShippedManifestCache;
use OCP\ICache;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Read once per file version, every time without a cache, nothing from a missing file.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Setup\ShippedManifestCache::class)]
class ShippedManifestCacheTest extends TestCase {

	/**
	 * The shipped file the tests read.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Write a small shipped file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'shipped');
		file_put_contents(filename: $this->path, data: '{"setup":{"steps":[]},"n":3}');
	}//end setUp()

	/**
	 * Remove the shipped file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_file(filename: $this->path) === true) {
			unlink(filename: $this->path);
		}
	}//end tearDown()

	/**
	 * A miss reads the file, hands it to the reader and keeps the result under the file's version.
	 *
	 * @return void
	 */
	public function testAMissReadsTheFileAndKeepsTheResult(): void {
		$key = 'items-' . filemtime(filename: $this->path) . '-' . filesize(filename: $this->path);
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->expects($this->once())->method('get')->with($key)->willReturn(value: null);
		$cache->expects($this->once())->method('set')->with($key, ['n' => 3], 86400);

		$result = (new ShippedManifestCache(path: $this->path, cache: $cache))
			->derive(name: 'items', reader: static fn (array $file): array => ['n' => $file['n']]);

		$this->assertSame(expected: ['n' => 3], actual: $result);
	}//end testAMissReadsTheFileAndKeepsTheResult()

	/**
	 * A kept result is returned without reading the file.
	 *
	 * @return void
	 */
	public function testAKeptResultIsReturnedWithoutReading(): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(value: ['kept']);
		$cache->expects($this->never())->method('set');

		$result = (new ShippedManifestCache(path: $this->path, cache: $cache))
			->derive(name: 'items', reader: function (): array {
				$this->fail(message: 'the file was read although a result was kept');
			});

		$this->assertSame(expected: ['kept'], actual: $result);
	}//end testAKeptResultIsReturnedWithoutReading()

	/**
	 * Without a cache the reader runs every time; a missing file reads as empty.
	 *
	 * @return void
	 */
	public function testWithoutACacheEveryCallReadsAndAMissingFileIsEmpty(): void {
		$runs = 0;
		$shipped = new ShippedManifestCache(path: $this->path, cache: null);
		$reader = static function (array $file) use (&$runs): array {
			$runs++;
			return $file;
		};
		$shipped->derive(name: 'items', reader: $reader);
		$shipped->derive(name: 'items', reader: $reader);

		$this->assertSame(expected: 2, actual: $runs);
		$this->assertSame(expected: [], actual: $shipped->decode(path: $this->path . '-gone'));
	}//end testWithoutACacheEveryCallReadsAndAMissingFileIsEmpty()
}//end class
