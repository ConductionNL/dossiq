<?php

/**
 * Dossiq RecoveryImposeGuard support.
 *
 * Refuses a caller who may not impose a grant recovery: 401 for an anonymous
 * caller, 403 for one who is no admin and does not handle the case of the
 * recovery.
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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * The refusal for a caller who may not impose a recovery.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class RecoveryImposeGuard {

	/**
	 * Constructor.
	 *
	 * @param IUserSession           $userSession The user session.
	 * @param AdminOrRecoveryHandler $mayImpose   Tells whether a caller may impose a recovery.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly AdminOrRecoveryHandler $mayImpose,
	) {
	}//end __construct()

	/**
	 * The 401 for an anonymous caller, the 403 for one who may not impose the recovery, else null.
	 *
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	public function refusal(string $recoveryId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Authenticatie vereist'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->mayImpose->allows(userId: $user->getUID(), recoveryId: $recoveryId) === true) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Geen toestemming: je behandelt de zaak van deze terugvordering niet.'],
			Http::STATUS_FORBIDDEN
		);
	}//end refusal()
}//end class
