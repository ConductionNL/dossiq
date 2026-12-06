<?php

/**
 * Test stub mirroring OpenRegister's LifecycleActionContext value object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * What a lifecycle action receives: the payload after and before the move, its parameters and its name.
 */
final class LifecycleActionContext {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $objectData   The payload about to be saved.
	 * @param array<string, mixed> $previousData The stored object before the move.
	 * @param array<string, mixed> $parameters   The declared action parameters.
	 * @param string               $actionName   The declared action name.
	 */
	public function __construct(
		public readonly array $objectData,
		public readonly array $previousData,
		public readonly array $parameters,
		public readonly string $actionName,
	) {
	}//end __construct()
}//end class
