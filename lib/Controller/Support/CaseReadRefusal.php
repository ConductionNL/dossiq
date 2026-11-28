<?php

/**
 * Dossiq CaseReadRefusal
 *
 * The refusal for a caller who may not read the case a message is filed on, or null.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * Refuses a filing by hand on a case the caller may not read.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class CaseReadRefusal {

	/**
	 * Constructor.
	 *
	 * @param IUserSession             $userSession     The caller.
	 * @param CaseAccessGuardInterface $caseAccessGuard Per-case authorization, for the case a handler picks.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly CaseAccessGuardInterface $caseAccessGuard,
	) {
	}//end __construct()

	/**
	 * Refuse a caller who may not read the case.
	 *
	 * @param string $caseId The case, trimmed.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may read it.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function refusal(string $caseId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(
				['message' => 'Not authorized', 'case' => $caseId],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end refusal()
}//end class
