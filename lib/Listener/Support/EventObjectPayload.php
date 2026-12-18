<?php

/**
 * The object an OpenRegister object event carries, as an array.
 *
 * The created event hands its object back from `getObject()`, as an array or
 * as an entity that serialises to one. Many listeners need that array and
 * nothing else; this reads it once.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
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
 * @spec openspec/specs/bezwaar-hearing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;

/**
 * Reads an event's `getObject()` as an array.
 *
 * @spec openspec/specs/bezwaar-hearing/spec.md
 */
final class EventObjectPayload {

	/**
	 * Whether the event is an object creation (true), an object update (false) or neither (null).
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool|null
	 *
	 * @spec openspec/specs/archief-edepot-handover/spec.md
	 */
	public function createdOrUpdated(Event $event): ?bool {
		if ($event instanceof ObjectCreatedEvent) {
			return true;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return false;
		}

		return null;
	}//end createdOrUpdated()

	/**
	 * The event's object as an array, or null when it carries none that reads as one.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/bezwaar-hearing/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function payloadOf(Event $event): ?array {
		if (method_exists($event, 'getObject') === false) {
			return null;
		}

		return $this->fromValue(object: $event->getObject());
	}//end payloadOf()

	/**
	 * The payload of the first of the event's getters that answers one.
	 *
	 * A getter the event does not have is skipped, and so is one whose value
	 * is neither an array nor a serialisable entity that serialises to one.
	 *
	 * @param Event         $event   The dispatched event.
	 * @param array<string> $methods The getters to try, in order.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/bezwaar-hearing/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function firstOf(Event $event, array $methods): ?array {
		foreach ($methods as $method) {
			if (method_exists($event, $method) === false) {
				continue;
			}

			$payload = $this->fromValue(object: $event->{$method}());
			if ($payload !== null) {
				return $payload;
			}
		}

		return null;
	}//end firstOf()

	/**
	 * An array as it is, or what a serialisable entity serialises to when that is an array.
	 *
	 * @param mixed $object The event's object.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/bezwaar-hearing/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function fromValue(mixed $object): ?array {
		return (new SerialisedResult())->rowOf(value: $object);
	}//end fromValue()
}//end class
