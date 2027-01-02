<?php

/**
 * Dossiq base of the listeners that follow an object update and must never block it.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec exclude Shared listener plumbing; each listener that extends it names the spec of its own work.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Throwable;

/**
 * A listener on OpenRegister's object-updated event whose work is best effort.
 *
 * Any other event is ignored. A failure in the work is handed to {@see self::failed()} and never
 * reaches the save that raised the event.
 *
 * @implements IEventListener<Event>
 *
 * @spec exclude Shared listener plumbing; each listener that extends it names the spec of its own work.
 */
abstract class UpdatedObjectListener implements IEventListener {

	/**
	 * Run the listener's work for an updated object and keep a failure away from the save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec exclude Shared listener plumbing; each listener that extends it names the spec of its own work.
	 */
	#[Override]
	final public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		try {
			$this->updated(event: $event);
		} catch (Throwable $e) {
			$this->failed(error: $e);
		}
	}//end handle()

	/**
	 * The listener's work for one updated object.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 *
	 * @return void
	 */
	abstract protected function updated(ObjectUpdatedEvent $event): void;

	/**
	 * Report a failed update; the save goes on.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return void
	 */
	abstract protected function failed(Throwable $error): void;
}//end class
