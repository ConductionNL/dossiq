<?php

/**
 * SetupOutcome — what a setup check reports, built in one place.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\SetupCheck;

use OCA\Dossiq\SetupCheck\SetupOutcome;
use OCP\SetupCheck\SetupResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each outcome is the one Nextcloud's named constructor builds, and no setup
 * check builds one statically any more.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\SetupCheck\SetupOutcome::class)]
final class SetupOutcomeTest extends TestCase {

	/**
	 * Success and warning are Nextcloud's own, the sentence unchanged.
	 *
	 * @return void
	 */
	public function testEachOutcomeIsTheNamedConstructorsOwn(): void {
		$outcome = new SetupOutcome();

		self::assertEquals(expected: SetupResult::success(description: 'Alles goed.'), actual: $outcome->success(description: 'Alles goed.'));
		self::assertEquals(expected: SetupResult::warning(description: 'Kies een account.'), actual: $outcome->warning(description: 'Kies een account.'));
		self::assertSame(expected: SetupResult::SUCCESS, actual: $outcome->success(description: 'x')->getSeverity());
		self::assertSame(expected: SetupResult::WARNING, actual: $outcome->warning(description: 'x')->getSeverity());
		self::assertSame(expected: 'x', actual: $outcome->warning(description: 'x')->getDescription());
	}//end testEachOutcomeIsTheNamedConstructorsOwn()

	/**
	 * The funnel has no static method of its own.
	 *
	 * @return void
	 */
	public function testNoMethodIsStatic(): void {
		$static = (new ReflectionClass(objectOrClass: SetupOutcome::class))->getMethods(filter: ReflectionMethod::IS_STATIC);

		self::assertSame(expected: [], actual: $static);
	}//end testNoMethodIsStatic()

	/**
	 * Outside the funnel, no setup check calls `SetupResult::` statically, so
	 * none needs a StaticAccess suppression.
	 *
	 * @return void
	 */
	public function testNoSetupCheckBuildsAResultStatically(): void {
		$dir = dirname(__DIR__, 3) . '/lib/SetupCheck';
		$offenders = [];
		foreach (glob(pattern: $dir . '/*.php') as $file) {
			if (basename(path: $file) === 'SetupOutcome.php') {
				continue;
			}

			$source = (string) file_get_contents(filename: $file);
			if (preg_match(pattern: '/SetupResult::(success|info|warning|error)\(/', subject: $source) === 1
				|| str_contains(haystack: $source, needle: 'PHPMD.StaticAccess') === true
			) {
				$offenders[] = basename(path: $file);
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testNoSetupCheckBuildsAResultStatically()
}//end class
