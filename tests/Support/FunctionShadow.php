<?php

/**
 * Lets a test answer one built-in function call for the code under test.
 *
 * Lib code that calls a built-in unqualified (`file_get_contents(...)` inside
 * `namespace OCA\Dossiq\Repair`) resolves it at call time: a function of that
 * name in its own namespace wins over the global one. FunctionShadows.php
 * declares such pass-through functions for a few namespaces; each forwards to
 * call(), which answers with the test's override when one is set and calls the
 * global function otherwise. So a shipped file that cannot be read, a case no
 * real checkout produces, can be tested without touching the file.
 *
 * PHP caches the resolution per call site on its first call, so the shadows are
 * loaded from tests/bootstrap.php, before any lib code runs. A test that sets
 * an override resets it in tearDown().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

/**
 * The overrides the namespaced shadows consult.
 */
final class FunctionShadow {

	/**
	 * The replacement per global function name.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Answer every call of this function with the replacement until reset().
	 *
	 * @param string   $function    The global function's name.
	 * @param callable $replacement Called with the original arguments.
	 *
	 * @return void
	 */
	public static function override(string $function, callable $replacement): void {
		self::$overrides[$function] = $replacement;
	}//end override()

	/**
	 * Drop every override, so the shadows pass straight through again.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Call the override for this function, or the global function itself.
	 *
	 * @param string            $function The global function's name.
	 * @param array<int, mixed> $args     The arguments of the call.
	 *
	 * @return mixed What the override or the function returned.
	 */
	public static function call(string $function, array $args): mixed {
		if (isset(self::$overrides[$function]) === true) {
			return (self::$overrides[$function])(...$args);
		}

		return ('\\' . $function)(...$args);
	}//end call()
}//end class
