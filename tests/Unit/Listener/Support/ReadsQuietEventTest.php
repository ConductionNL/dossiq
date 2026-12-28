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

use OCA\Dossiq\Listener\Support\ReadsQuietEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

class ReadsQuietEventTest extends TestCase {

	/**
	 * Ask a trait user about an event.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool The answer.
	 */
	private function ask(Event $event): bool {
		$reader = new class() {
			use ReadsQuietEvent;

			/**
			 * Public door to the trait's check.
			 *
			 * @param Event $event The event.
			 *
			 * @return bool
			 */
			public function ask(Event $event): bool {
				return $this->isQuiet(event: $event);
			}
		};

		return $reader->ask(event: $event);
	}//end ask()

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

		$this->assertTrue(condition: $this->ask(event: $event));
	}//end testAnEventThatReportsQuietIsQuiet()

	/**
	 * An event that reports it is not quiet, or cannot say, stays audible.
	 *
	 * @return void
	 */
	public function testAnEventThatIsNotQuietIsAudible(): void {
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

		$this->assertFalse(condition: $this->ask(event: $event));
		$this->assertFalse(condition: $this->ask(event: new Event()));
	}//end testAnEventThatIsNotQuietIsAudible()
}//end class
