<?php

/**
 * Dossiq lifecycle support: a guard's verdict, built in one place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;

/**
 * What a lifecycle guard answers: the transition may go, or it may not and why.
 *
 * OpenRegister's `GuardResult` has a PRIVATE constructor and two static named
 * constructors, so every guard that answered it carried its own StaticAccess
 * suppression. The guards ask this instance instead, and the static calls live
 * here, behind the one suppression left. Each method hands its argument
 * through unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `GuardResult`'s constructor is private:
 * `allow()` and `deny()` are the only way to build one, by OpenRegister's
 * design. This class is the single place dossiq's lifecycle guards call them.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class GuardVerdict {

	/**
	 * The transition may go.
	 *
	 * @return GuardResult The allowing verdict.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function allow(): GuardResult {
		return GuardResult::allow();
	}//end allow()

	/**
	 * The transition may not go.
	 *
	 * @param string $message The sentence the caller is shown.
	 *
	 * @return GuardResult The denying verdict.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deny(string $message): GuardResult {
		return GuardResult::deny($message);
	}//end deny()
}//end class
