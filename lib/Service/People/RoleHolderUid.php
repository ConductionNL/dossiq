<?php

/**
 * The Nextcloud user behind a role row's participant.
 *
 * A role row names its participant as `user:<uid>` (CaseSeats), as a bare uid
 * (seeded rows, the API), or as something that is no Nextcloud user at all: a
 * contact reference or an e-mail address. The case's read rule follows the
 * row's `holderUid`, so only a participant that is an existing Nextcloud user
 * yields one; anything else yields none and the row grants nobody.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\People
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
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\People;

use OCP\IUserManager;

/**
 * Reads the Nextcloud uid out of a participant reference.
 *
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */
class RoleHolderUid {

	/**
	 * The field on the role row that holds the uid.
	 */
	public const FIELD = 'holderUid';

	/**
	 * Constructor.
	 *
	 * @param IUserManager $users Tells whether a uid is a Nextcloud user.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	public function __construct(
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * The uid behind the participant, or null when it is no Nextcloud user.
	 *
	 * @param string $participant A `user:<uid>` reference, a uid, or anything else.
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
	 */
	public function forParticipant(string $participant): ?string {
		$uid = trim($participant);
		if (str_starts_with($uid, CaseSeats::USER_PREFIX) === true) {
			$uid = trim(substr($uid, strlen(CaseSeats::USER_PREFIX)));
		}

		if ($uid === '' || $this->users->userExists($uid) === false) {
			return null;
		}

		return $uid;
	}//end forParticipant()
}//end class
