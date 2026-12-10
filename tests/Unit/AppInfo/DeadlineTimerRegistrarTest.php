<?php

/**
 * The four deadline clocks' listeners are attached.
 *
 * A listener that nothing registers never runs, and its unit tests stay
 * green; the advice, bezwaar, DSO and milestone deadlines would silently stop
 * with their jobs retired. So each pair is asserted from the registrar.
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

use OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar;
use OCA\Dossiq\Listener\AdviceBottleneckTimerFiredListener;
use OCA\Dossiq\Listener\AdviceTimerFiredListener;
use OCA\Dossiq\Listener\CaseMilestoneProgressListener;
use OCA\Dossiq\Listener\MilestoneStallTimerListener;
use OCA\Dossiq\Listener\OneStatutoryTermPerCaseListener;
use OCA\Dossiq\Listener\RoutedCaseAcceptanceListener;
use OCA\Dossiq\Listener\TakeBackTimerFiredListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Four fired-listeners and four saved-object listeners, each on its events.
 */
class DeadlineTimerRegistrarTest extends TestCase {

	/**
	 * Every clock has a fired-listener and a saved-object listener on create and update.
	 *
	 * @return void
	 */
	public function testEveryClockIsAttached(): void {
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new DeadlineTimerRegistrar())->register(context: $context);

		$this->assertCount(expectedCount: 15, haystack: $registered);
		// The case's milestone line follows its milestone records on create, update and delete (dossiq#5322).
		foreach (['ObjectCreatedEvent', 'ObjectUpdatedEvent', 'ObjectDeletedEvent'] as $event) {
			$this->assertContains(needle: ['OCA\\OpenRegister\\Event\\' . $event, CaseMilestoneProgressListener::class], haystack: $registered);
		}

		$this->assertContains(needle: ['OCA\OpenRegister\Event\FlowTimerFiredEvent', AdviceTimerFiredListener::class], haystack: $registered);
		// The coordinator's daily advice bottleneck signal (dossiq#5293).
		$this->assertContains(needle: ['OCA\OpenRegister\Event\FlowTimerFiredEvent', AdviceBottleneckTimerFiredListener::class], haystack: $registered);
		$this->assertContains(needle: ['OCA\OpenRegister\Event\ObjectCreatedEvent', MilestoneStallTimerListener::class], haystack: $registered);
		$this->assertContains(needle: ['OCA\OpenRegister\Event\ObjectUpdatedEvent', MilestoneStallTimerListener::class], haystack: $registered);
		$this->assertContains(needle: ['OCA\OpenRegister\Event\FlowTimerFiredEvent', TakeBackTimerFiredListener::class], haystack: $registered);
		$this->assertContains(needle: ['OCA\OpenRegister\Event\ObjectUpdatedEvent', RoutedCaseAcceptanceListener::class], haystack: $registered);
		// Accepting is an edit: a created case accepts nothing.
		$this->assertNotContains(needle: ['OCA\OpenRegister\Event\ObjectCreatedEvent', RoutedCaseAcceptanceListener::class], haystack: $registered);
		// A new statutory term takes over from the running one: a create, never an update.
		$this->assertContains(needle: ['OCA\OpenRegister\Event\ObjectCreatedEvent', OneStatutoryTermPerCaseListener::class], haystack: $registered);
		$this->assertNotContains(needle: ['OCA\OpenRegister\Event\ObjectUpdatedEvent', OneStatutoryTermPerCaseListener::class], haystack: $registered);
	}//end testEveryClockIsAttached()
}//end class
