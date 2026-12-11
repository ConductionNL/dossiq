<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * A guard that judges a transition knowing the stored object (stub of OpenRegister's).
 */
interface LifecycleTransitionGuardInterface extends LifecycleGuardInterface {

	/**
	 * Authorise (or deny) a transition, knowing the stored object.
	 *
	 * @param LifecycleGuardContext $context The incoming data, the stored object, the action and the caller.
	 *
	 * @return GuardResult Allow or deny + optional message.
	 */
	public function checkTransition(LifecycleGuardContext $context): GuardResult;
}//end interface
