<?php

/**
 * CaseTypeTheme tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CaseTypeTheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A case type's theme: its own `portalTheme`, else the theme of the permit it issues.
 */
#[CoversClass(\OCA\Dossiq\Portal\CaseTypeTheme::class)]
class CaseTypeThemeCoverageTest extends TestCase {

	/**
	 * Case types and the theme each one files under.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function caseTypes(): array {
		return [
			'own theme, trimmed'             => [['portalTheme' => '  wonen '], 'wonen'],
			'own theme wins over the permit' => [['portalTheme' => 'wonen', 'issuesPermit' => ['theme' => 'bouwen']], 'wonen'],
			'blank own theme, permit theme'  => [['portalTheme' => '  ', 'issuesPermit' => ['theme' => ' bouwen ']], 'bouwen'],
			'no own theme, permit theme'     => [['issuesPermit' => ['theme' => 'bouwen']], 'bouwen'],
			'permit without a theme'         => [['issuesPermit' => ['name' => 'x']], null],
			'permit that is not a list'      => [['issuesPermit' => 'bouwen'], null],
			'non-string theme'               => [['portalTheme' => 42], null],
			'nothing'                        => [[], null],
		];
	}//end caseTypes()

	/**
	 * The theme read off each case type.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 * @param string|null          $expected The theme.
	 *
	 * @return void
	 */
	#[DataProvider('caseTypes')]
	public function testThemeOf(array $caseType, ?string $expected): void {
		self::assertSame(expected: $expected, actual: (new CaseTypeTheme())->themeOf(caseType: $caseType));
	}//end testThemeOf()
}//end class
