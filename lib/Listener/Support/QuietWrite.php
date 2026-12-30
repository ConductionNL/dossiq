<?php

/**
 * Dossiq quiet write
 *
 * Whether an OpenRegister object event comes from a write that tells nobody.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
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
 * @spec openspec/changes/quiet-resync-notifies-nobody/specs/case-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCP\EventDispatcher\Event;

/**
 * Reads OpenRegister's `isQuiet()` off an object event.
 *
 * A resync or a backfill flow run declares `suppressEvents`, and OpenRegister
 * marks the events of its writes quiet. A listener that tells a person
 * something (an acknowledgement, a message template, a stall notice, a survey)
 * stays silent on such an event; a listener that keeps case data right ignores
 * the flag. Read by method, so an OpenRegister without the flag reads as loud.
 *
 * @spec openspec/changes/quiet-resync-notifies-nobody/specs/case-notifications/spec.md
 */
final class QuietWrite {

	/**
	 * Whether the event's write declared that it tells nobody.
	 *
	 * @param Event $event The OpenRegister event.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/quiet-resync-notifies-nobody/specs/case-notifications/spec.md
	 */
	public function silences(Event $event): bool {
		return method_exists($event, 'isQuiet') === true && $event->isQuiet() === true;
	}//end silences()
}//end class
