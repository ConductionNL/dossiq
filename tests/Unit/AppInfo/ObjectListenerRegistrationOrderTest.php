<?php

/**
 * Every listener the object-lifecycle registrar binds, in the order it binds them.
 *
 * Pinned from the single-class registrar before method-decomposition 8gi split it into
 * the cache-invalidation, delete-guard and subsystem registrars, so the split is proven
 * to bind the same listener to the same event in the same order, nothing added or lost.
 *
 * Re-recorded after fd3865ce moved the priority-0 pre-save listeners into PreSaveBlock,
 * which subscribes them once at boot: the registrar now skips exactly the pairs the block
 * holds, so the fixture lists everything else, and the second test proves none of the
 * block's pairs is still bound here as well.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PreSaveBlock;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class ObjectListenerRegistrationOrderTest extends TestCase {

	/**
	 * The fixture with the order the single class registered in.
	 */
	private const FIXTURE = __DIR__ . '/../../fixtures/registrations/object-listener-registrar.json';

	/**
	 * Every call the registrar makes on the context, in order.
	 *
	 * @param TestCase $test The test that builds the context mock.
	 *
	 * @return array<int, array<int, mixed>> One `[method, ...arguments]` per call.
	 */
	public static function calls(TestCase $test): array {
		$calls = [];
		$context = $test->getMockBuilder(IRegistrationContext::class)->getMock();
		foreach (get_class_methods(IRegistrationContext::class) as $method) {
			$context->method($method)->willReturnCallback(
				static function (mixed ...$args) use (&$calls, $method): void {
					$calls[] = array_merge([$method], array_map(self::described(...), $args));
				}
			);
		}

		(new ObjectListenerRegistrar())->register(context: $context);

		return $calls;
	}//end calls()

	/**
	 * A call argument as recorded: a scalar or null as it is, anything else by its type.
	 *
	 * @param mixed $arg The argument.
	 *
	 * @return mixed
	 */
	private static function described(mixed $arg): mixed {
		if (is_scalar($arg) === true || $arg === null) {
			return $arg;
		}

		return get_debug_type($arg);
	}//end described()

	/**
	 * The registrar binds exactly what the single class bound.
	 *
	 * @return void
	 */
	public function testTheRegistrarBindsExactlyWhatTheSingleClassBound(): void {
		$expected = json_decode((string)file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame(expected: $expected, actual: self::calls(test: $this));
	}//end testTheRegistrarBindsExactlyWhatTheSingleClassBound()

	/**
	 * No pre-save pair the boot block subscribes is also bound by the registrar at
	 * priority 0, so every one of them runs once per save, not twice.
	 *
	 * @return void
	 */
	public function testNoPairTheBootBlockHoldsIsAlsoBoundHere(): void {
		$doubled = [];
		foreach (self::calls(test: $this) as $call) {
			if ($call[0] !== 'registerEventListener' || (int) ($call[3] ?? 0) !== 0) {
				continue;
			}

			if (PreSaveBlock::holds(event: (string) $call[1], listener: (string) $call[2]) === true) {
				$doubled[] = $call[1].' '.$call[2];
			}
		}

		self::assertSame(expected: [], actual: $doubled);
	}//end testNoPairTheBootBlockHoldsIsAlsoBoundHere()
}//end class
