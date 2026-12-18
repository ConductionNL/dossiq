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
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCP\EventDispatcher\Event;

/**
 * Dispatched after a committed lifecycle transition, with the edge, the states and the actor.
 */
class ObjectTransitionedEvent extends Event {
	/**
	 * The actor.
	 *
	 * @var TransitionActor
	 */
	private TransitionActor $actor;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity         $object The moved object.
	 * @param TransitionMove       $move   The edge and the states.
	 * @param RegisterSchemaRef    $scope  The register and schema.
	 * @param TransitionActor|null $actor  Who made the move.
	 */
	public function __construct(
		private readonly ObjectEntity $object,
		private readonly TransitionMove $move,
		private readonly RegisterSchemaRef $scope,
		?TransitionActor $actor = null,
	) {
		parent::__construct();
		$this->actor = $actor ?? new TransitionActor();
	}//end __construct()

	/**
	 * @return bool
	 */
	public function isAutomatic(): bool {
		return $this->actor->automatic;
	}//end isAutomatic()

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
		return $this->move->action;
	}//end getAction()

	/**
	 * @return string
	 */
	public function getFrom(): string {
		return $this->move->from;
	}//end getFrom()

	/**
	 * @return string
	 */
	public function getTo(): string {
		return $this->move->to;
	}//end getTo()

	/**
	 * @return string|null
	 */
	public function getUserId(): ?string {
		return $this->actor->userId;
	}//end getUserId()

	/**
	 * @return string
	 */
	public function getRegister(): string {
		return (string)$this->scope->register;
	}//end getRegister()

	/**
	 * @return string
	 */
	public function getSchema(): string {
		return (string)$this->scope->schema;
	}//end getSchema()
}//end class
