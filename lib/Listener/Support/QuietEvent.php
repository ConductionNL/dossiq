<?php

/**
 * Tells whether an object event comes from a write that suppresses events.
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
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCP\EventDispatcher\Event;

/**
 * A resync or backfill flow declares that its writes are quiet (OpenRegister's
 * `suppressEvents`). A listener that tells a person something checks this and
 * sends nothing; a listener that derives data does not, and keeps running.
 *
 * The check is duck-typed, so an OpenRegister that does not know quiet events
 * leaves every event audible, as before.
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */
final class QuietEvent {

	/**
	 * Whether the event reports itself quiet.
	 *
	 * @param Event $event The dispatched object event.
	 *
	 * @return bool True when listeners that notify must stay silent.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	public static function isQuiet(Event $event): bool {
		return method_exists(object_or_class: $event, method: 'isQuiet') === true && $event->isQuiet() === true;
	}//end isQuiet()
}//end class
