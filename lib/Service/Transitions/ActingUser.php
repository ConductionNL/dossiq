<?php

/**
 * Dossiq status transitions: who is moving the case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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

namespace OCA\Dossiq\Service\Transitions;

use OCP\IUserSession;

/**
 * The acting user of a move: the one the caller names, else the session's, else none.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class ActingUser {

	/**
	 * The acting user's UID.
	 *
	 * @param IUserSession $session  The current session
	 * @param string|null  $explicit Caller-supplied UID, or null
	 *
	 * @return string The UID, or '' without one.
	 */
	public static function uid(IUserSession $session, ?string $explicit): string {
		if ($explicit !== null && $explicit !== '') {
			return $explicit;
		}

		$user = $session->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end uid()
}//end class
