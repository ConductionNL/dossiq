<?php

/**
 * Structural guard: the ORI register stays removed.
 *
 * The ORI removal (openspec/specs/ori-removal) moved raadsinformatie to
 * decidesk. Its grep gate names five symbols; after the removal they may only
 * appear in RetireOriRegister, which has to name the `ori` slug to retire it.
 * The gate also counts the files it searched, because "no matches" over zero
 * files reads exactly like a pass.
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
 * @spec openspec/specs/ori-removal/spec.md#scenario-no-dangling-ori-code-references
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The design's grep gate over lib/, src/ and appinfo/.
 */
#[CoversNothing]
class NoDanglingOriReferenceTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * The pattern of the grep gate in the ori-removal design.
	 *
	 * @var string
	 */
	private const PATTERN = "/ori_register|register: 'ori'|RegisterOriRegister|OriDataQualityCheck|RaadsinformatieFeed/";

	/**
	 * The one file allowed to name the retired register.
	 *
	 * @var string
	 */
	private const ALLOWED = 'lib/Repair/RetireOriRegister.php';

	/**
	 * Only RetireOriRegister matches, over a non-empty file set.
	 *
	 * @spec openspec/specs/ori-removal/spec.md#scenario-no-dangling-ori-code-references
	 *
	 * @return void
	 */
	public function testOnlyTheRetireStepNamesTheOriRegister(): void {
		$searched = 0;
		$matches  = [];
		foreach (['lib', 'src', 'appinfo'] as $dir) {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator(self::ROOT.'/'.$dir, RecursiveDirectoryIterator::SKIP_DOTS)
			);
			foreach ($iterator as $file) {
				if ($file->isFile() === false) {
					continue;
				}

				$searched++;
				$relative = $dir.substr($file->getPathname(), strlen(self::ROOT.'/'.$dir));
				if (preg_match(self::PATTERN, (string) file_get_contents($file->getPathname())) === 1) {
					$matches[] = $relative;
				}
			}
		}

		self::assertGreaterThan(expected: 100, actual: $searched, message: 'The gate searched too few files to mean anything.');
		self::assertSame(expected: [self::ALLOWED], actual: $matches, message: 'Only RetireOriRegister may name the ORI register.');
	}//end testOnlyTheRetireStepNamesTheOriRegister()
}//end class
