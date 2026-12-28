<?php

/**
 * A listener that notifies asks the event whether its write was quiet.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Listener\Support\QuietEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Listener\Support\QuietEvent::class)]
class QuietEventTest extends TestCase {

	/**
	 * An event that reports itself quiet is quiet.
	 *
	 * @return void
	 */
	public function testAnEventThatReportsQuietIsQuiet(): void {
		$event = new class() extends Event {
			/**
			 * Reports whether the write was quiet.
			 *
			 * @return bool
			 */
			public function isQuiet(): bool {
				return true;
			}
		};

		$this->assertTrue(condition: QuietEvent::isQuiet(event: $event));
	}//end testAnEventThatReportsQuietIsQuiet()

	/**
	 * An event that reports it is not quiet stays audible.
	 *
	 * @return void
	 */
	public function testAnEventThatReportsNotQuietIsAudible(): void {
		$event = new class() extends Event {
			/**
			 * Reports whether the write was quiet.
			 *
			 * @return bool
			 */
			public function isQuiet(): bool {
				return false;
			}
		};

		$this->assertFalse(condition: QuietEvent::isQuiet(event: $event));
	}//end testAnEventThatReportsNotQuietIsAudible()

	/**
	 * An event from an OpenRegister without quiet events stays audible.
	 *
	 * @return void
	 */
	public function testAnEventWithoutTheMethodIsAudible(): void {
		$this->assertFalse(condition: QuietEvent::isQuiet(event: new Event()));
	}//end testAnEventWithoutTheMethodIsAudible()
}//end class
