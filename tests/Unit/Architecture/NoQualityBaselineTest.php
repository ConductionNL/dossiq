<?php

/**
 * PHPStan and PHPMD run with no baseline: nothing is suppressed, so the gates'
 * green is bought by the source alone.
 *
 * The other half of each scenario, zero findings, is what the CI phpstan and
 * phpmd jobs answer; this pins the repository side, which decays silently when
 * a baseline file or an `includes:` line comes back.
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
 * @spec openspec/specs/quality-gates/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class NoQualityBaselineTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(path: __DIR__, levels: 3);
	}//end root()

	/**
	 * No phpstan-baseline.neon exists, and phpstan.neon includes none.
	 *
	 * @return void
	 */
	public function testPhpstanRunsWithoutABaseline(): void {
		self::assertFileDoesNotExist(filename: $this->root() . '/phpstan-baseline.neon');

		$config = (string)file_get_contents(filename: $this->root() . '/phpstan.neon');
		$lines = array_filter(
			explode(separator: "\n", string: $config),
			static fn(string $line): bool => str_starts_with(haystack: ltrim(string: $line), needle: '#') === false
		);
		$active = implode(separator: "\n", array: $lines);

		self::assertStringNotContainsString(needle: 'baseline', haystack: $active);
	}//end testPhpstanRunsWithoutABaseline()

	/**
	 * No PHPMD baseline file exists, and the phpmd script references none.
	 *
	 * @return void
	 */
	public function testPhpmdRunsWithoutABaseline(): void {
		self::assertFileDoesNotExist(filename: $this->root() . '/phpmd.baseline.xml');

		$composer = json_decode(json: (string)file_get_contents(filename: $this->root() . '/composer.json'), associative: true);
		$script = (string)($composer['scripts']['phpmd'] ?? '');

		self::assertNotSame(expected: '', actual: $script);
		self::assertStringNotContainsString(needle: 'baseline', haystack: $script);
	}//end testPhpmdRunsWithoutABaseline()
}//end class
