<?php

/**
 * Dossiq CaseHandlerGate
 *
 * The signed-in caller who may change a case, or the refusal.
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
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\IUserSession;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;

/**
 * Admits the caller to an act on one case: signed in, and allowed to change it.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class CaseHandlerGate {

	/**
	 * Constructor.
	 *
	 * @param IUserSession             $userSession     The caller.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
	) {
	}//end __construct()

	/**
	 * The signed-in caller when they may act on the case's intake, or the 401/403 refusal.
	 *
	 * @param string $caseId The case.
	 *
	 * @return IUser|JSONResponse
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function handlerOf(string $caseId): IUser|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$forbidden = $this->refuseUnauthorized(caseId: $caseId, user: $user);
		if ($forbidden !== null) {
			return $forbidden;
		}

		return $user;
	}//end handlerOf()

	/**
	 * Refuse a caller who may not mutate this case.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The caller.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 */
	private function refuseUnauthorized(string $caseId, IUser $user): ?JSONResponse {
		try {
			$this->caseAccessGuard->assertAllowsHandle(caseId: $caseId, user: $user);
		} catch (OCSForbiddenException $e) {
			return new JSONResponse(
				['message' => 'You may not refuse this case.', 'error' => 'not-authorized'],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end refuseUnauthorized()
}//end class
