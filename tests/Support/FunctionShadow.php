<?php

/**
 * A per-test override for one global function, called through a namespaced shadow.
 *
 * Some failure branches in lib/ hang off a global function that never fails
 * under PHPUnit: a file that is always there, a class that is always loaded.
 * lib/ calls those functions unqualified, so PHP looks for them in the
 * caller's namespace first. tests/Support/function-shadows.php defines a
 * pass-through function there that routes through {@see FunctionShadow::call()};
 * a test overrides one function for the duration of one call and every other
 * call reaches the real global function unchanged.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

/**
 * Registry of the global functions a test currently overrides.
 *
 * @spec openspec/specs/case-management/spec.md
 */
final class FunctionShadow {
	/**
	 * The overrides in force, by function name.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Run $body with $function answered by $impl, and restore the real function afterwards.
	 *
	 * @param string   $function The global function name.
	 * @param callable $impl     What answers instead; it receives the call's arguments.
	 * @param callable $body     The code under test.
	 *
	 * @return mixed What $body returns.
	 */
	public static function with(string $function, callable $impl, callable $body): mixed {
		self::$overrides[$function] = $impl;
		try {
			return $body();
		} finally {
			unset(self::$overrides[$function]);
		}
	}//end with()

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
	 * Whether a test currently overrides this function.
	 *
	 * @param string $function The global function name.
	 *
	 * @return bool
	 */
	public static function has(string $function): bool {
		return isset(self::$overrides[$function]);
	}//end has()

	/**
	 * Drop every override, so the shadows pass straight through again.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Answer one shadowed call: the override when one is in force, else the global function.
	 *
	 * @param string            $function The global function name.
	 * @param array<int, mixed> $args     The call's arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $function, array $args): mixed {
		if (isset(self::$overrides[$function]) === true) {
			return (self::$overrides[$function])(...$args);
		}

		return ('\\' . $function)(...$args);
	}//end call()
}//end class
