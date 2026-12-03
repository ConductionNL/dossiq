<?php

/**
 * CaseRelatedFactsController
 *
 * Serves the fact lines a case type declares above a case's related cases.
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Service\CaseRelatedFacts;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The Related card's fact lines (board DqComplaints Gerelateerd).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md
 */
class CaseRelatedFactsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request     Inbound request.
	 * @param IUserSession             $userSession The signed-in user.
	 * @param CaseAccessGuardInterface $guard       Per-case authorization (fails closed).
	 * @param CaseRelatedFacts         $facts       Reads the case type's declared facts against the case.
	 * @param LoggerInterface          $logger      Logs a read that failed.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CaseAccessGuardInterface $guard,
		private readonly CaseRelatedFacts $facts,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The fact lines the case's type declares above its related cases (`relatedFacts`).
	 *
	 * Per-object guard: `CaseAccessGuard::hasCaseReadAccess()`. A count over other
	 * cases of the type reads them as the caller, so it counts only what the caller may read.
	 *
	 * @param string $caseId Case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse `{ results: [{ title, meta }] }`, 401, 403, or 503 when OpenRegister cannot read.
	 *
	 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md
	 */
	public function index(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->guard->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['ok' => false, 'reason' => 'access_denied'], Http::STATUS_FORBIDDEN);
		}

		try {
			$rows = $this->facts->describe(caseId: $caseId);
		} catch (Throwable $e) {
			// The card draws nothing on an error (errorText ""); the related cases under it still read.
			$this->logger->warning('CaseRelatedFacts: the facts could not be read', ['caseId' => $caseId, 'exception' => $e->getMessage()]);

			return new JSONResponse(['ok' => false, 'reason' => 'facts_unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse(['results' => $rows]);
	}//end index()
}//end class
