<?php

/**
 * SystemOperationTest
 *
 * One write runs inside OpenRegister's SystemOperationContext when the class
 * exists, and plainly when it does not; a failing write reaches the caller
 * either way. Each test runs in its own process, so whether the context class
 * exists is decided per test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\SystemOperation;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Where one write runs.
 */
class SystemOperationTest extends TestCase {

	/**
	 * Inside OpenRegister the write runs once, as a system operation.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testInsideOpenRegisterTheWriteRunsAsTheSystem(): void {
		self::defineSystemOperationContext();
		$context = 'OCA\\OpenRegister\\Service\\SystemOperationContext';
		$inside = [];

		(new SystemOperation())->run(
			static function () use (&$inside, $context): void {
				$inside[] = $context::$active;
			}
		);

		self::assertSame(expected: [true], actual: $inside);
		self::assertSame(expected: 1, actual: $context::$runs);
	}//end testInsideOpenRegisterTheWriteRunsAsTheSystem()

	/**
	 * isActive() answers whether a system operation is running, and false without OpenRegister's context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	#[RunInSeparateProcess]
	public function testIsActiveOnlyInsideASystemOperation(): void {
		self::assertFalse(condition: (new SystemOperation())->isActive(), message: 'Without OpenRegister there is no system operation.');
		self::defineSystemOperationContext();
		$inside = [];

		(new SystemOperation())->run(
			static function () use (&$inside): void {
				$inside[] = (new SystemOperation())->isActive();
			}
		);

		self::assertSame(expected: [true], actual: $inside);
		self::assertFalse(condition: (new SystemOperation())->isActive());
	}//end testIsActiveOnlyInsideASystemOperation()

	/**
	 * Without OpenRegister's context class the write runs once, plainly.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutTheContextTheWriteRunsPlainly(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		$runs = 0;

		(new SystemOperation())->run(
			static function () use (&$runs): void {
				$runs++;
			}
		);

		self::assertSame(expected: 1, actual: $runs);
	}//end testWithoutTheContextTheWriteRunsPlainly()

	/**
	 * A failing write reaches the caller, with and without the context.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAFailingWriteIsNotSwallowed(): void {
		$fail = static function (): void {
			throw new RuntimeException('refused');
		};

		foreach ([false, true] as $withContext) {
			if ($withContext === true) {
				self::defineSystemOperationContext();
			}

			try {
				(new SystemOperation())->run($fail);
				self::fail(message: 'the failure must reach the caller');
			} catch (RuntimeException $e) {
				self::assertSame(expected: 'refused', actual: $e->getMessage());
			}
		}
	}//end testAFailingWriteIsNotSwallowed()

	/**
	 * Define a stand-in for OpenRegister's SystemOperationContext.
	 *
	 * @return void
	 */
	private static function defineSystemOperationContext(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static int $runs = 0;'
			. 'public static bool $active = false;'
			. 'public static function isActive(): bool { return self::$active; }'
			. 'public static function run(callable $write): mixed {'
			. 'self::$runs++; self::$active = true;'
			. 'try { return $write(); } finally { self::$active = false; } } }'
		);
	}//end defineSystemOperationContext()
}//end class
