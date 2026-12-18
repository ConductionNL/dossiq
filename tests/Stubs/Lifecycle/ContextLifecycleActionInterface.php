<?php

/**
 * Test stub mirroring OpenRegister's ContextLifecycleActionInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * A lifecycle action that takes one context and returns the object payload.
 */
interface ContextLifecycleActionInterface extends LifecycleActionInterface {
	/**
	 * Run the action on a transitioning object.
	 *
	 * @param LifecycleActionContext $context The payload after and before, the parameters and the action name.
	 *
	 * @return array<string, mixed> The object payload, with any self-mutations applied.
	 */
	public function execute(LifecycleActionContext $context): array;
}//end interface
