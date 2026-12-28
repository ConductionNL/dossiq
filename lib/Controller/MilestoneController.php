<?php

/**
 * Dossiq Milestone Controller
 *
 * REST API for milestone progress tracking.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseAccessRefusal;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\IUser;

/**
 * Controller for milestone progress tracking.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class MilestoneController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request
	 * @param MilestoneServiceInterface $milestoneService The milestone service
	 * @param IUserSession $userSession The user session
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed)
	 * @param IGroupManager $groupManager Group membership (for the case type's reversal group)
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly MilestoneServiceInterface $milestoneService,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Get milestone progress for a case, resolving its type server-side.
	 *
	 * The two-segment form requires the caller to already know the case's type.
	 * A manifest tile builds its URL from the loaded record, and on first render
	 * that record is not there, so the type collapsed to an empty path segment
	 * and the request 404'd before the corrected one followed. The server knows
	 * the case's type; asking the client for it was redundant.
	 *
	 * @param string $caseId The case UUID
	 *
	 * @return JSONResponse Milestone progress data
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function caseProgress(string $caseId): JSONResponse {
		$refusal = (new CaseAccessRefusal(userSession: $this->userSession, guard: $this->caseAccessGuard))->requireReadAccess(caseId: $caseId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse($this->milestoneService->getCaseProgressForCase($caseId));
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end caseProgress()

	/**
	 * Get milestone progress for a case whose type the caller already holds.
	 *
	 * @param string $caseId The case UUID
	 * @param string $caseTypeId The case type UUID
	 *
	 * @return JSONResponse Milestone progress data
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function progress(string $caseId, string $caseTypeId): JSONResponse {
		$refusal = (new CaseAccessRefusal(userSession: $this->userSession, guard: $this->caseAccessGuard))->requireReadAccess(caseId: $caseId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$progress = $this->milestoneService->getCaseProgress($caseId, $caseTypeId);
			return new JSONResponse($progress);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end progress()

	/**
	 * Mark a milestone as reached.
	 *
	 * @param string $caseId The case UUID
	 * @param string $milestoneId The milestone definition UUID
	 *
	 * @return JSONResponse The created milestone record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function mark(string $caseId, string $milestoneId): JSONResponse {
		$user = $this->changer(caseId: $caseId, milestoneId: $milestoneId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$userId = $user->getUID();

		try {
			$result = $this->milestoneService->markMilestone(
				$caseId,
				$milestoneId,
				$userId,
				'manual',
			);
			return new JSONResponse($result);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		}
	}//end mark()

	/**
	 * Reverse a milestone.
	 *
	 * @param string $caseId The case UUID
	 * @param string $milestoneId The milestone definition UUID
	 *
	 * @return JSONResponse Success status
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function reverse(string $caseId, string $milestoneId): JSONResponse {
		$user = $this->changer(caseId: $caseId, milestoneId: $milestoneId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$reason = $this->request->getParam('reason', '');
		$refusal = $this->reversalRefusal(caseId: $caseId, user: $user, reason: (string)$reason);
		if ($refusal !== null) {
			return $refusal;
		}

		$userId = $user->getUID();

		try {
			$success = $this->milestoneService->reverseMilestone(
				$caseId,
				$milestoneId,
				$userId,
				$reason,
			);
			return new JSONResponse(['success' => $success]);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		}
	}//end reverse()

	/**
	 * The refusal for a reversal, else null.
	 *
	 * 503 when the case type cannot be read, 403 for a caller outside the group it names, 400 for no reason.
	 *
	 * An empty setting lets anyone with write access reverse; a case type that cannot be read refuses, never allows.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The caller.
	 * @param string $reason The reversal reason the caller sent.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	private function reversalRefusal(string $caseId, IUser $user, string $reason): ?JSONResponse {
		$group = $this->reversalGroup(caseId: $caseId);
		if ($group === null) {
			return new JSONResponse(['error' => 'The milestones could not be read.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($group !== '' && $this->groupManager->isInGroup($user->getUID(), $group) === false) {
			return new JSONResponse(['error' => 'Alleen een coordinator kan mijlpalen terugdraaien'], Http::STATUS_FORBIDDEN);
		}

		if (trim($reason) === '') {
			return new JSONResponse(['error' => 'Reason is required for milestone reversal'], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end reversalRefusal()

	/**
	 * The group the case type names for reversals, or null when it cannot be read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return string|null
	 */
	private function reversalGroup(string $caseId): ?string {
		try {
			return $this->milestoneService->reversalGroupOnCase($caseId);
		} catch (\Throwable) {
			return null;
		}
	}//end reversalGroup()

	/**
	 * The caller who may change this case's milestones, else the refusal.
	 *
	 * 401 for nobody signed in, 403 for a caller who may not handle the case,
	 * 404 for a case that does not exist or a definition that is not on its type.
	 * The 404 comes after the access check, so an outsider learns nothing about
	 * which cases exist.
	 *
	 * @param string $caseId      The case UUID.
	 * @param string $milestoneId The milestone definition UUID.
	 *
	 * @return IUser|JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function changer(string $caseId, string $milestoneId): IUser|JSONResponse {
		$user = (new CaseAccessRefusal(userSession: $this->userSession, guard: $this->caseAccessGuard))->writer(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		try {
			$onCase = $this->milestoneService->definitionOnCase($caseId, $milestoneId);
		} catch (\Throwable) {
			return new JSONResponse(['error' => 'The milestones could not be read.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($onCase === null) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		if ($onCase === false) {
			return new JSONResponse(['error' => 'This milestone is not on the case type.'], Http::STATUS_NOT_FOUND);
		}

		return $user;
	}//end changer()
}//end class
