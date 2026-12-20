<?php

/**
 * Which save is the moment an object was received.
 *
 * Decision 180: a draft is the destination object itself, stored with the
 * OpenRegister lifecycle status `draft`. A draft has not arrived. It carries
 * no received moment, no term and no deadline, and nothing that answers
 * receipt (an acknowledgement, a statutory term, intake requirements) runs for
 * it. Receipt is one of two moments:
 *
 * - the create of an object that is not a draft, or
 * - the save that moves a draft out of `draft` (OpenRegister announces it
 *   afterwards as `ObjectActivatedEvent`).
 *
 * Every receipt listener asks this class, so the rule lives once.
 *
 * 🔴 NOTHING HERE NAMES THE EVENT CLASS AS A SYMBOL. `ObjectActivatedEvent`
 * ships with OpenRegister's draft lifecycle (openregister#4566). Referenced by
 * string, an instance without it simply never sends the event, and this app
 * still loads and analyses.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use DateTimeImmutable;
use OCA\Dossiq\Service\Support\SerialisedResult;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;

/**
 * Tells a receipt from a draft save.
 *
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
 */
class ReceiptMoment {

	/**
	 * OpenRegister's lifecycle status for a saved, not yet sent object.
	 *
	 * @var string
	 */
	public const STATUS_DRAFT = 'draft';

	/**
	 * The event OpenRegister sends after a draft left `draft`.
	 *
	 * @var string
	 */
	public const ACTIVATED_EVENT = 'OCA\\OpenRegister\\Event\\ObjectActivatedEvent';

	/**
	 * How many receipts one request remembers before the oldest half is dropped.
	 *
	 * @var int
	 */
	private const REMEMBERED = 2000;

	/**
	 * The receipts already handed out, as `listener|object id`.
	 *
	 * @var array<string, true>
	 */
	private array $handled = [];

	/**
	 * Whether an object is a draft.
	 *
	 * Reads the entity's own `isDraft()` when it has one, and the serialised
	 * `@self.status` otherwise. An object with no stored status is never a
	 * draft: that is every object written before the status existed.
	 *
	 * @param mixed $object An ObjectEntity, or its serialised array.
	 *
	 * @return bool True for a draft.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	public function isDraft(mixed $object): bool {
		if (is_object($object) === true && method_exists($object, 'isDraft') === true) {
			return ($object->isDraft() === true);
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$object = $object->jsonSerialize();
		}

		if (is_array($object) === false) {
			return false;
		}

		$self = ($object['@self'] ?? []);

		return (is_array($self) === true && ($self['status'] ?? null) === self::STATUS_DRAFT);
	}//end isDraft()

	/**
	 * Whether a save moves an object out of `draft`.
	 *
	 * @param mixed $before The object as stored, or null on a create.
	 * @param mixed $after  The object as it is being saved.
	 *
	 * @return bool True when the stored object was a draft and the saved one is not.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	public function leavesDraft(mixed $before, mixed $after): bool {
		if ($before === null) {
			return false;
		}

		return ($this->isDraft(object: $before) === true && $this->isDraft(object: $after) === false);
	}//end leavesDraft()

	/**
	 * The object a save is about to store, when that save is its receipt.
	 *
	 * The create of an object that is not a draft, or the update that sends a
	 * draft. A listener that sets fields in the receiving save works on this
	 * entity; any other save answers null and is left alone.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The object being stored, or null when this save receives nothing.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	public function objectBeingReceived(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectCreatingEvent && $this->isDraft(object: $event->getObject()) === false) {
			return $event->getObject();
		}

		if ($this->sendsDraft(event: $event) === true) {
			return $event->getNewObject();
		}

		return null;
	}//end objectBeingReceived()

	/**
	 * Whether a save sends a draft: an update that moves the object out of `draft`.
	 *
	 * The draft was begun earlier and arrives now. Its creation moment is
	 * when the resident started typing, not when they pressed send.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool True for the update that sends a draft.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 *
	 * @psalm-assert-if-true ObjectUpdatingEvent $event
	 */
	public function sendsDraft(Event $event): bool {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return false;
		}

		return $this->leavesDraft(before: $event->getOldObject(), after: $event->getNewObject());
	}//end sendsDraft()

	/**
	 * The received object, when this event is a receipt this listener has not handled yet.
	 *
	 * A create of a non-draft object, or OpenRegister's activation of a draft.
	 * A draft's own create answers null.
	 *
	 * OpenRegister announces a sent draft in one of two ways. Today a draft's
	 * create is an `ObjectCreatedEvent` for a draft, and sending it is an
	 * `ObjectActivatedEvent` alone. With decision 227 a draft's create is a
	 * draft event no listener here receives, and sending it is an
	 * `ObjectCreatedEvent` followed by an `ObjectActivatedEvent` for the same
	 * object. A listener on both events would do its creation work twice
	 * there, so the first receipt of an object is remembered per listener and
	 * the second answers null. Whichever OpenRegister is installed, the work
	 * runs once.
	 *
	 * @param Event  $event The event.
	 * @param string $for   The listener asking, by class name; each listener has its own first time.
	 *
	 * @return array<string, mixed>|null The serialised object, or null when this is no receipt or a repeated one.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-draft-case-must-not-be-treated-as-received
	 */
	public function receivedObject(Event $event, string $for): ?array {
		if ($this->isReceipt(event: $event) === false) {
			return null;
		}

		$object = $this->receivedFrom(event: $event);
		if ($object === null) {
			return null;
		}

		return $this->firstPayload(object: $object, for: $for);
	}//end receivedObject()

	/**
	 * Whether an event can be a receipt: a create or an activation.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool True when it can.
	 */
	private function isReceipt(Event $event): bool {
		return $event instanceof ObjectCreatedEvent || $this->isActivation(event: $event) === true;
	}//end isReceipt()

	/**
	 * The object a receipt event carries; null when it carries none or creates a draft.
	 *
	 * @param Event $event A create or an activation.
	 *
	 * @return mixed The object, or null.
	 */
	private function receivedFrom(Event $event): mixed {
		if (method_exists($event, 'getObject') === false) {
			return null;
		}

		$object = $event->getObject();
		if ($event instanceof ObjectCreatedEvent && $this->isDraft(object: $object) === true) {
			return null;
		}

		return $object;
	}//end receivedFrom()

	/**
	 * The serialised object, when this is the listener's first receipt of it.
	 *
	 * @param mixed  $object The object the event carries.
	 * @param string $for    The listener asking, by class name.
	 *
	 * @return array<string, mixed>|null The serialised object, or null when it cannot be read or was received before.
	 */
	private function firstPayload(mixed $object, string $for): array|null {
		$payload = $this->serialised(object: $object);
		if ($payload === null || $this->firstReceipt(payload: $payload, for: $for) === false) {
			return null;
		}

		return $payload;
	}//end firstPayload()

	/**
	 * Whether this listener sees this object's receipt for the first time, and remember it.
	 *
	 * An object without an id cannot be told from another, so it is never
	 * held back. The memory lasts as long as this service does, which is one
	 * request or one job run: both events of a sent draft are dispatched
	 * inside the same save.
	 *
	 * @param array<string, mixed> $payload The serialised object.
	 * @param string               $for     The listener asking.
	 *
	 * @return bool False when this listener already had this object's receipt.
	 */
	private function firstReceipt(array $payload, string $for): bool {
		$id = trim((string)($payload['id'] ?? ($payload['uuid'] ?? '')));
		if ($id === '') {
			return true;
		}

		$key = $for . '|' . $id;
		if (isset($this->handled[$key]) === true) {
			return false;
		}

		// A long import run receives many objects; the pair of events this
		// guards against is always back to back, so old entries can go.
		if (count($this->handled) >= self::REMEMBERED) {
			$this->handled = array_slice($this->handled, (int)(self::REMEMBERED / 2), null, true);
		}

		$this->handled[$key] = true;

		return true;
	}//end firstReceipt()

	/**
	 * An object as an array, however the event carries it.
	 *
	 * @param mixed $object An array, or an entity with `jsonSerialize()`.
	 *
	 * @return array<string, mixed>|null The array, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function serialised(mixed $object): ?array {
		return (new SerialisedResult())->rowOf(value: $object);
	}//end serialised()

	/**
	 * The moment OpenRegister records for an activation, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return DateTimeImmutable|null The moment the draft left draft.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	public function activatedAt(Event $event): ?DateTimeImmutable {
		if ($this->isActivation(event: $event) === false || method_exists($event, 'getReceivedAt') === false) {
			return null;
		}

		$moment = $event->getReceivedAt();
		if ($moment instanceof DateTimeImmutable) {
			return $moment;
		}

		return null;
	}//end activatedAt()

	/**
	 * Whether the event is OpenRegister's activation of a draft.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool True for an ObjectActivatedEvent.
	 */
	private function isActivation(Event $event): bool {
		return is_a($event, self::ACTIVATED_EVENT);
	}//end isActivation()
}//end class
