<?php

/**
 * Test stub mirroring OpenRegister's TransitionMove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * The action applied and the states it moved between.
 */
final class TransitionMove {
	/**
	 * Constructor.
	 *
	 * @param string $action The transition (edge) id.
	 * @param string $from   The state left.
	 * @param string $to     The state entered.
	 */
	public function __construct(
		public readonly string $action,
		public readonly string $from,
		public readonly string $to,
	) {
	}//end __construct()
}//end class
