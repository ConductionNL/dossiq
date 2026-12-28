<?php

/**
 * The case action provider is built by hand, from the container, with every
 * collaborator in the slot it belongs in.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\LifecycleRegistrar;
use OCA\Dossiq\Listener\CaseMoveEffects;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the lifecycle registrar.
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\LifecycleRegistrar::class)]
class LifecycleRegistrarTest extends TestCase {

	/**
	 * The services registered, as names.
	 *
	 * @var array<int, string>
	 */
	private array $services = [];

	/**
	 * The listeners registered, as [event, listener].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $listeners = [];

	/**
	 * A context that records every service and listener registered on it.
	 *
	 * @return IRegistrationContext The recording context.
	 */
	private function recordingContext(): IRegistrationContext {
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener, int $priority = 0): void {
				$this->listeners[] = [$event, $listener];
			}
		);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory, bool $shared = true): void {
				$this->services[] = $name;
			}
		);

		return $context;
	}//end recordingContext()

	/**
	 * The listener that follows a committed move is registered once, and no provider is.
	 *
	 * @return void
	 */
	public function testOnlyTheMoveListenerIsRegistered(): void {
		(new LifecycleRegistrar())->register(context: $this->recordingContext());

		self::assertSame([[ObjectTransitionedEvent::class, CaseMoveEffects::class]], $this->listeners);
		self::assertSame([], $this->services);
	}//end testOnlyTheMoveListenerIsRegistered()
}//end class
