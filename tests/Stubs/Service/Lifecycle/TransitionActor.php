<?php

/**
 * Test stub mirroring OpenRegister's TransitionActor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Who made a transition: a user id, and whether a rule made it.
 */
final class TransitionActor {
	/**
	 * Constructor.
	 *
	 * @param string|null $userId    The actor, null for none.
	 * @param bool        $automatic Whether a rule made the move.
	 */
	public function __construct(
		public readonly ?string $userId = null,
		public readonly bool $automatic = false,
	) {
	}//end __construct()
}//end class
