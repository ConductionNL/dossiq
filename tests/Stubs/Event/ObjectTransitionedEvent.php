<?php

/**
 * Test stub mirroring OpenRegister's ObjectTransitionedEvent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * Dispatched after a committed lifecycle transition, with the edge, the states and the actor.
 */
class ObjectTransitionedEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object    The moved object.
	 * @param string       $action    The transition (edge) id.
	 * @param string       $from      The state left.
	 * @param string       $to        The state entered.
	 * @param string|null  $userId    The actor, null for none.
	 * @param bool         $automatic Whether a rule made the move.
	 */
	public function __construct(
		private readonly ObjectEntity $object,
		private readonly string $action,
		private readonly string $from,
		private readonly string $to,
		private readonly ?string $userId = null,
		private readonly bool $automatic = false,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * @return ObjectEntity
	 */
	public function getObject(): ObjectEntity {
		return $this->object;
	}//end getObject()

	/**
	 * @return string
	 */
	public function getAction(): string {
		return $this->action;
	}//end getAction()

	/**
	 * @return string
	 */
	public function getFrom(): string {
		return $this->from;
	}//end getFrom()

	/**
	 * @return string
	 */
	public function getTo(): string {
		return $this->to;
	}//end getTo()

	/**
	 * @return string|null
	 */
	public function getUserId(): ?string {
		return $this->userId;
	}//end getUserId()

	/**
	 * @return bool
	 */
	public function isAutomatic(): bool {
		return $this->automatic;
	}//end isAutomatic()
}//end class
