<?php

/**
 * Dossiq ViolationFactsController.
 *
 * GET /api/lhs/recommendations/{id}/violation: what the advice page's card
 * "The violation" shows, the inspection behind the advice and whether the
 * violation is legalised. Defers the read to {@see ViolationFacts}.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Enforcement\ViolationFacts;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads the violation facts of one enforcement advice for a reader of its case.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
 */
class ViolationFactsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                      $appName     App id.
	 * @param IRequest                    $request     Request.
	 * @param ViolationFacts              $facts       Reads the inspection and the legalisation.
	 * @param IUserSession                $userSession The signed-in user.
	 * @param CaseAccessQuestionInterface $caseAccess  Per-case authorisation.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ViolationFacts $facts,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccess,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The violation facts of an advice.
	 *
	 * 401 without a user; 404 when the advice or its case is unknown, and also
	 * when the caller may not read the case, so the answer says nothing about
	 * an advice the caller cannot see.
	 *
	 * @param string $id The lhsRecommendation uuid.
	 *
	 * @return JSONResponse The inspection's fields plus `legalisation` and `legalisationCase`.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	public function show(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->guardRecommendation(recommendationId: $id, user: $user) === false) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($this->facts->forRecommendation(recommendationId: $id, actor: $user->getUID()));
	}//end show()

	/**
	 * Whether the user may read the case this recommendation belongs to.
	 *
	 * @param string $recommendationId The recommendation id.
	 * @param \OCP\IUser $user The signed-in user.
	 *
	 * @return bool False when the recommendation has no case or the case is not readable.
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
	 */
	private function guardRecommendation(string $recommendationId, \OCP\IUser $user): bool {
		$caseId = $this->facts->caseOf(recommendationId: $recommendationId);
		if ($caseId === null) {
			return false;
		}

		return $this->caseAccess->allowsRead(caseId: $caseId, user: $user);
	}//end guardRecommendation()
}//end class
