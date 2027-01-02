<?php

/**
 * BulkOutcome — the four outcomes of one case, built in one place.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BulkAction;

use OCA\Dossiq\BulkAction\BulkOutcome;
use OCA\OpenRegister\BulkAction\BulkActionResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each outcome is the one OpenRegister's named constructor builds, and no bulk
 * action builds one statically any more.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\BulkAction\BulkOutcome::class)]
final class BulkOutcomeTest extends TestCase {

	/**
	 * Every outcome carries its argument through unchanged.
	 *
	 * @return void
	 */
	public function testEachOutcomeIsTheNamedConstructorsOwn(): void {
		$outcome = new BulkOutcome();

		self::assertEquals(expected: BulkActionResult::applied(), actual: $outcome->applied());
		self::assertEquals(expected: BulkActionResult::applied(reason: 'missed'), actual: $outcome->applied(reason: 'missed'));
		self::assertEquals(expected: BulkActionResult::skipped(reason: 'no_case_id'), actual: $outcome->skipped(reason: 'no_case_id'));
		self::assertEquals(expected: BulkActionResult::refused(rule: 'The case is closed.'), actual: $outcome->refused(rule: 'The case is closed.'));
		self::assertEquals(expected: BulkActionResult::failed(message: 'boom'), actual: $outcome->failed(message: 'boom'));
		self::assertSame(expected: 'skipped', actual: $outcome->skipped(reason: 'x')->getOutcome());
	}//end testEachOutcomeIsTheNamedConstructorsOwn()

	/**
	 * The funnel has no static method of its own.
	 *
	 * @return void
	 */
	public function testNoMethodIsStatic(): void {
		$static = (new ReflectionClass(objectOrClass: BulkOutcome::class))->getMethods(filter: ReflectionMethod::IS_STATIC);

		self::assertSame(expected: [], actual: $static);
	}//end testNoMethodIsStatic()

	/**
	 * Outside the funnel, no bulk action calls `BulkActionResult::` statically,
	 * so none needs a StaticAccess suppression.
	 *
	 * @return void
	 */
	public function testNoBulkActionBuildsAnOutcomeStatically(): void {
		$dir = dirname(__DIR__, 3) . '/lib/BulkAction';
		$offenders = [];
		foreach (glob(pattern: $dir . '/*.php') as $file) {
			if (basename(path: $file) === 'BulkOutcome.php') {
				continue;
			}

			$source = (string) file_get_contents(filename: $file);
			if (str_contains(haystack: $source, needle: 'BulkActionResult::') === true
				|| str_contains(haystack: $source, needle: 'PHPMD.StaticAccess') === true
			) {
				$offenders[] = basename(path: $file);
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testNoBulkActionBuildsAnOutcomeStatically()
}//end class
