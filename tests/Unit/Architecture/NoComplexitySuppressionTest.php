<?php

/**
 * No method in lib/ hides its complexity from PHPMD.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * REQ-DECOMP-01: a long or branchy method is split, never suppressed.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class NoComplexitySuppressionTest extends TestCase {

	/**
	 * The three suppressions a method may not carry.
	 *
	 * @var list<string>
	 */
	public const SUPPRESSIONS = [
		'@SuppressWarnings(PHPMD.CyclomaticComplexity)',
		'@SuppressWarnings(PHPMD.NPathComplexity)',
		'@SuppressWarnings(PHPMD.ExcessiveMethodLength)',
	];

	/**
	 * The files under a directory that name one of the suppressions.
	 *
	 * @param string $dir The directory to scan.
	 *
	 * @return list<string>
	 */
	public static function suppressing(string $dir): array {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$contents = (string)file_get_contents($file->getPathname());
			foreach (self::SUPPRESSIONS as $suppression) {
				if (str_contains($contents, $suppression) === true) {
					$found[] = basename($file->getPathname()) . ' ' . $suppression;
				}
			}
		}

		return $found;
	}//end suppressing()

	/**
	 * Nothing under lib/ suppresses cyclomatic, NPath or method-length findings.
	 *
	 * @return void
	 */
	public function testNoComplexitySuppressionInLib(): void {
		$this->assertSame([], self::suppressing(dir: dirname(__DIR__, 3) . '/lib'));
	}//end testNoComplexitySuppressionInLib()

	/**
	 * The scan sees a suppression where one is written.
	 *
	 * @return void
	 */
	public function testTheScanSeesASuppression(): void {
		$dir = sys_get_temp_dir() . '/dossiq-suppression-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents($dir . '/Long.php', "<?php\n/**\n * @SuppressWarnings(PHPMD.NPathComplexity)\n */\nfunction long(): void {}\n");

		try {
			$this->assertSame(['Long.php @SuppressWarnings(PHPMD.NPathComplexity)'], self::suppressing(dir: $dir));
		} finally {
			unlink($dir . '/Long.php');
			rmdir($dir);
		}
	}//end testTheScanSeesASuppression()
}//end class
