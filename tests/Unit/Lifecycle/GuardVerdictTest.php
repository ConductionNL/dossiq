<?php

/**
 * GuardVerdict — a lifecycle guard's verdict, built in one place.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\GuardVerdict;
use OCA\OpenRegister\Lifecycle\GuardResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each verdict is the one OpenRegister's named constructor builds, and no
 * lifecycle guard builds one statically any more.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\GuardVerdict::class)]
final class GuardVerdictTest extends TestCase {

	/**
	 * Allow and deny are OpenRegister's own, the deny sentence unchanged.
	 *
	 * @return void
	 */
	public function testEachVerdictIsTheNamedConstructorsOwn(): void {
		$verdict = new GuardVerdict();

		self::assertEquals(expected: GuardResult::allow(), actual: $verdict->allow());
		self::assertTrue(condition: $verdict->allow()->isAllowed());
		self::assertEquals(expected: GuardResult::deny('De termijn is verstreken.'), actual: $verdict->deny(message: 'De termijn is verstreken.'));
		self::assertFalse(condition: $verdict->deny(message: 'x')->isAllowed());
		self::assertSame(expected: 'x', actual: $verdict->deny(message: 'x')->getMessage());
	}//end testEachVerdictIsTheNamedConstructorsOwn()

	/**
	 * The funnel has no static method of its own.
	 *
	 * @return void
	 */
	public function testNoMethodIsStatic(): void {
		$static = (new ReflectionClass(objectOrClass: GuardVerdict::class))->getMethods(filter: ReflectionMethod::IS_STATIC);

		self::assertSame(expected: [], actual: $static);
	}//end testNoMethodIsStatic()

	/**
	 * Outside the funnel, no lifecycle guard calls `GuardResult::` statically,
	 * so none needs a StaticAccess suppression.
	 *
	 * @return void
	 */
	public function testNoLifecycleGuardBuildsAVerdictStatically(): void {
		$dir = dirname(__DIR__, 3) . '/lib/Lifecycle';
		$offenders = [];
		foreach (glob(pattern: $dir . '/*.php') as $file) {
			if (basename(path: $file) === 'GuardVerdict.php') {
				continue;
			}

			$source = (string) file_get_contents(filename: $file);
			if (str_contains(haystack: $source, needle: 'GuardResult::') === true
				|| str_contains(haystack: $source, needle: 'PHPMD.StaticAccess') === true
			) {
				$offenders[] = basename(path: $file);
			}
		}

		self::assertSame(expected: [], actual: $offenders);
	}//end testNoLifecycleGuardBuildsAVerdictStatically()
}//end class
