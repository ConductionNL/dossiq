<?php

/**
 * The advice timer listeners are wired, asserted from the registrar.
 *
 * A listener with a full test suite and no registration never runs: the
 * advice request would never be reminded or expired, and every unit test
 * would stay green. So the wiring is asserted from the caller.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\TermijnTimerRegistrar;
use OCA\Dossiq\Listener\AdviceTimerFiredListener;
use OCA\Dossiq\Listener\AdviceTimerListener;
use OCA\Dossiq\Listener\ObjectionPeriodArchiveTimerFiredListener;
use OCA\Dossiq\Listener\ObjectionPeriodArchiveTimerListener;
use OCA\Dossiq\Listener\DsoDeadlineTimerFiredListener;
use OCA\Dossiq\Listener\DsoDeadlineTimerListener;
use OCA\Dossiq\Listener\MilestoneStallTimerFiredListener;
use OCA\Dossiq\Listener\MilestoneStallTimerListener;
use OCA\Dossiq\Listener\TermijnTimerFiredListener;
use OCA\Dossiq\Listener\TermStatusClockListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * What the timer registrar attaches.
 */
class TermijnTimerRegistrarTest extends TestCase {

	/**
	 * The term, advice and bezwaartermijn timer listeners attach to their events.
	 *
	 * @return void
	 */
	public function testTheTimerListenersAreAttached(): void {
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new TermijnTimerRegistrar())->register(context: $context);

		foreach ([
			['OCA\OpenRegister\Event\FlowTimerFiredEvent', TermijnTimerFiredListener::class],
			['OCA\OpenRegister\Event\FlowTimerFiredEvent', AdviceTimerFiredListener::class],
			['OCA\OpenRegister\Event\ObjectCreatedEvent', AdviceTimerListener::class],
			['OCA\OpenRegister\Event\ObjectUpdatedEvent', AdviceTimerListener::class],
			['OCA\OpenRegister\Event\FlowTimerFiredEvent', ObjectionPeriodArchiveTimerFiredListener::class],
			['OCA\OpenRegister\Event\ObjectCreatedEvent', ObjectionPeriodArchiveTimerListener::class],
			['OCA\OpenRegister\Event\ObjectUpdatedEvent', ObjectionPeriodArchiveTimerListener::class],
			['OCA\OpenRegister\Event\FlowTimerFiredEvent', DsoDeadlineTimerFiredListener::class],
			['OCA\OpenRegister\Event\ObjectCreatedEvent', DsoDeadlineTimerListener::class],
			['OCA\OpenRegister\Event\ObjectUpdatedEvent', DsoDeadlineTimerListener::class],
			['OCA\OpenRegister\Event\FlowTimerFiredEvent', MilestoneStallTimerFiredListener::class],
			['OCA\OpenRegister\Event\ObjectCreatedEvent', MilestoneStallTimerListener::class],
			['OCA\OpenRegister\Event\ObjectUpdatedEvent', MilestoneStallTimerListener::class],
		] as $pair) {
			self::assertContains(needle: $pair, haystack: $registered, message: implode(' -> ', $pair));
		}
	}//end testTheTimerListenersAreAttached()

	/**
	 * The term clock is reconciled after an update only, and the term timer fires first.
	 *
	 * A create carries no status change to reconcile, and the term listener
	 * leads so the statutory term is handled before the deadline clocks.
	 *
	 * @return void
	 */
	public function testTheTermStatusClockFollowsUpdatesOnly(): void {
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new TermijnTimerRegistrar())->register(context: $context);

		self::assertSame(expected: ['OCA\OpenRegister\Event\FlowTimerFiredEvent', TermijnTimerFiredListener::class], actual: $registered[0]);
		$last = $registered[(count($registered) - 1)];
		self::assertSame(expected: ['OCA\OpenRegister\Event\ObjectUpdatedEvent', TermStatusClockListener::class], actual: $last);
		self::assertNotContains(needle: ['OCA\OpenRegister\Event\ObjectCreatedEvent', TermStatusClockListener::class], haystack: $registered);
		// One term listener, the deadline registrar's seventeen, and the status clock.
		self::assertCount(expectedCount: 19, haystack: $registered);
	}//end testTheTermStatusClockFollowsUpdatesOnly()
}//end class
