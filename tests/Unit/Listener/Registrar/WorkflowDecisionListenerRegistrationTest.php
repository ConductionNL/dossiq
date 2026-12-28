<?php

/**
 * Tests that the decision listeners follow the decision app's event class.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Registrar;

use OCA\Dossiq\Listener\ContractDecisionOutcomeListener;
use OCA\Dossiq\Listener\DecisionConcludedListener;
use OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A decision event whose class is not loaded gets no listener; a loaded one gets both.
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar::class)]
class WorkflowDecisionListenerRegistrationTest extends TestCase {

	/**
	 * The events each decision listener is registered for, with the decision apps' event classes
	 * answered as present or absent.
	 *
	 * @param bool $present Whether the decision apps' event classes exist.
	 *
	 * @return array<string, array<int, string>> Events by listener.
	 */
	private function decisionRegistrations(bool $present): array {
		$registered = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$registered): void {
				$registered[$listener][] = $event;
			}
		);

		$isDecisionEvent = static fn (string $class): bool => str_ends_with(ltrim($class, '\\'), '\\Event\\DecisionConcludedEvent');
		try {
			FunctionShadow::override(
				'class_exists',
				static fn (string $class, bool $autoload = true): bool => ($isDecisionEvent($class) === true ? $present : \class_exists($class, $autoload))
			);
			(new WorkflowListenerRegistrar())->register(context: $context);
		} finally {
			FunctionShadow::reset();
		}

		return [
			'concluded' => ($registered[DecisionConcludedListener::class] ?? []),
			'contract' => ($registered[ContractDecisionOutcomeListener::class] ?? []),
		];
	}//end decisionRegistrations()

	/**
	 * Without a decision app's event class neither decision listener is registered.
	 *
	 * @return void
	 */
	public function testAnAbsentDecisionEventGetsNoListener(): void {
		self::assertSame(['concluded' => [], 'contract' => []], $this->decisionRegistrations(present: false));
	}//end testAnAbsentDecisionEventGetsNoListener()

	/**
	 * Every known decision event class that is present gets both listeners, once each.
	 *
	 * @return void
	 */
	public function testAPresentDecisionEventGetsBothListeners(): void {
		$events = ['OCA\Decidiq\Event\DecisionConcludedEvent', 'OCA\Decidesk\Event\DecisionConcludedEvent'];

		self::assertSame(['concluded' => $events, 'contract' => $events], $this->decisionRegistrations(present: true));
	}//end testAPresentDecisionEventGetsBothListeners()
}//end class
