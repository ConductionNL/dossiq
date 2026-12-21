<?php

/**
 * Dossiq AdminOrRecoveryHandler support.
 *
 * Whether a caller may impose a grant recovery: an admin may, and so may a
 * caller who handles the case of the recovery.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\IGroupManager;

/**
 * An admin, or the handler of the recovery's case.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class AdminOrRecoveryHandler {

	/**
	 * Constructor.
	 *
	 * @param RecoveryCaseHandler $handler      Tells whether a caller handles the case of a recovery.
	 * @param IGroupManager|null  $groupManager Tells whether the caller is an admin.
	 */
	public function __construct(
		private readonly RecoveryCaseHandler $handler,
		private readonly ?IGroupManager $groupManager = null,
	) {
	}//end __construct()

	/**
	 * Whether the caller is an admin or handles the case the recovery belongs to.
	 *
	 * @param string $userId     The caller's uid.
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	public function allows(string $userId, string $recoveryId): bool {
		if ($this->groupManager?->isAdmin($userId) === true) {
			return true;
		}

		return $this->handler->handles(userId: $userId, recoveryId: $recoveryId);
	}//end allows()
}//end class
