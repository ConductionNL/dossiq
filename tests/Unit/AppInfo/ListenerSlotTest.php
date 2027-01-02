<?php

/**
 * @license EUPL-1.2
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\ListenerSlot;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use PHPUnit\Framework\TestCase;

/**
 * The slot of one prioritised listener subscription.
 */
class ListenerSlotTest extends TestCase {
	/**
	 * A slot narrows to the case schema unless told otherwise.
	 *
	 * @return void
	 */
	public function testASlotNarrowsToTheCaseSchemaByDefault(): void {
		$slot = new ListenerSlot(event: 'Event', listener: 'Listener', priority: -5);

		self::assertSame('Event', $slot->event);
		self::assertSame('Listener', $slot->listener);
		self::assertSame(-5, $slot->priority);
		self::assertSame(PrioritisedSubscription::CASE, $slot->schemas);
	}//end testASlotNarrowsToTheCaseSchemaByDefault()

	/**
	 * A null narrowing stays null, so the listener subscribes unfiltered.
	 *
	 * @return void
	 */
	public function testANullNarrowingStaysUnfiltered(): void {
		$slot = new ListenerSlot(event: 'Event', listener: 'Listener', priority: 0, schemas: null);

		self::assertNull($slot->schemas);
	}//end testANullNarrowingStaysUnfiltered()
}//end class
