<?php

/**
 * Dossiq SubstitutionController.
 *
 * REST API for vervanging/waarneming (handler substitution). All endpoints are
 * #[NoAdminRequired] with explicit per-method guards: a handler may only set
 * up/revoke substitution for themselves; a coordinator (NC admin) may act for
 * anyone. Guards fail closed — an unauthenticated or unauthorised caller is
 * denied before any data work runs (ADR-005 Rule 3).
 *
 * The authorization rules and the system-context reads they need are delegated
 * to {@see SubstitutionAccessGuard} (ADR-022); coordinator bulk reassignment
 * lives on {@see CaseReassignmentController}.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseReassignmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionAuditServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionServiceInterface;
use OCA\Dossiq\Service\Substitution\SubstitutionAccessGuard;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for substitution endpoints.
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */
class SubstitutionController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param SubstitutionServiceInterface $substitutionService Substitution domain logic.
	 * @param SubstitutionAuditServiceInterface $auditService Capacity audit.
	 * @param SubstitutionAccessGuard $accessGuard Authorization + lookups.
	 * @param CaseReassignmentServiceInterface $reassignmentService Builds the caseload selection.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly SubstitutionServiceInterface $substitutionService,
		private readonly SubstitutionAuditServiceInterface $auditService,
		private readonly SubstitutionAccessGuard $accessGuard,
		private readonly CaseReassignmentServiceInterface $reassignmentService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List substitutions visible to the current user.
	 *
	 * Coordinators see all; a regular user sees only substitutions where they
	 * are the absentee or the substitute.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$userId = $this->accessGuard->currentUid();
		if ($userId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		return new JSONResponse(['results' => $this->accessGuard->listVisibleTo(userId: $userId)]);
	}//end index()

	/**
	 * Create a substitution.
	 *
	 * A regular user may only register a substitution where they are the
	 * absentee. A coordinator may register on behalf of anyone.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$actorId = $this->accessGuard->currentUid();
		if ($actorId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		$absentee = (string)$this->request->getParam('absentee', $actorId);

		$refusal = $this->substitutionRefusal(absentee: $absentee, actorId: $actorId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->createSubstitutionOrFail(absentee: $absentee, actorId: $actorId);
	}//end create()

	/**
	 * Create the substitution, answering an invalid request as 400, an RBAC refusal as 403 and a failure as 500.
	 *
	 * @param string $absentee The absent user.
	 * @param string $actorId The current user.
	 *
	 * @return JSONResponse
	 */
	private function createSubstitutionOrFail(string $absentee, string $actorId): JSONResponse {
		try {
			return $this->createSubstitution(absentee: $absentee, actorId: $actorId);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			// OpenRegister's RBAC refusal is the caller's, not a server fault.
			if (is_a($e, 'OCA\\OpenRegister\\Exception\\NotAuthorizedException') === true || $e->getCode() === Http::STATUS_FORBIDDEN) {
				return $this->accessGuard->forbidden(message: 'You may not register a substitution');
			}

			$this->logger->error('Substitution create failed', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end createSubstitutionOrFail()

	/**
	 * Refuse registering another user's absence, unless the actor is a coordinator.
	 *
	 * @param string $absentee The absent user.
	 * @param string $actorId The current user.
	 *
	 * @return JSONResponse|null The refusal, or null when the actor may register it.
	 */
	private function substitutionRefusal(string $absentee, string $actorId): ?JSONResponse {
		// Per-object guard: own absence, or coordinator acting for another.
		if ($absentee !== $actorId && $this->accessGuard->isCoordinator(userId: $actorId) === false) {
			return $this->accessGuard->forbidden(message: 'You may only register a substitution for yourself');
		}

		return null;
	}//end substitutionRefusal()

	/**
	 * Create the substitution the request describes.
	 *
	 * @param string $absentee The absent user.
	 * @param string $actorId The current user.
	 *
	 * @return JSONResponse The created substitution.
	 *
	 * @throws \InvalidArgumentException When the request is invalid.
	 * @throws \Throwable When creating fails.
	 */
	private function createSubstitution(string $absentee, string $actorId): JSONResponse {
		$created = $this->substitutionService->create(
			fields: $this->requestedSubstitution(absentee: $absentee, actorId: $actorId)
		);
		return new JSONResponse($created, Http::STATUS_CREATED);
	}//end createSubstitution()

	/**
	 * The substitution the request describes, as the service takes it.
	 *
	 * @param string $absentee The absent user.
	 * @param string $actorId  The current user.
	 *
	 * @return array<string, mixed> The absentee, substitute, period, scope, reason, creator and comment.
	 */
	private function requestedSubstitution(string $absentee, string $actorId): array {
		return [
			'absentee' => $absentee,
			'substitute' => (string)$this->request->getParam('substitute', ''),
			'startDate' => (string)$this->request->getParam('startDate', ''),
			'endDate' => (string)$this->request->getParam('endDate', ''),
			'scope' => (string)$this->request->getParam('scope', 'all'),
			'scopeRefs' => (array)$this->request->getParam('scopeRefs', []),
			'reason' => (string)$this->request->getParam('reason', 'verlof'),
			'createdBy' => $actorId,
			'comment' => (string)$this->request->getParam('comment', ''),
		];
	}//end requestedSubstitution()

	/**
	 * Release a departed or absent handler's caseload, as one bulk job.
	 *
	 * Coordinator-only, and refused without a written reason: moving four
	 * hundred statutory cases with nothing recorded about why is an audit
	 * finding waiting to happen (D-3).
	 *
	 * This controller iterates over no case. It builds the selection and hands
	 * it to the same bulk job the Cases page uses; what comes back is the
	 * PREVIEWED job, which a coordinator reads and then commits through
	 * OpenRegister's own commit route (D-6).
	 *
	 * @return JSONResponse The previewed job, and what happened to the tasks.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function releaseCaseload(): JSONResponse {
		$actorId = $this->accessGuard->currentUid();
		$refusal = $this->coordinatorRefusal(actorId: $actorId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$released = $this->reassignmentService->releaseCaseload(
				fromUser: (string)$this->request->getParam('fromUser', ''),
				toUser: (string)$this->request->getParam('toUser', ''),
				justification: (string)$this->request->getParam('justification', ''),
				filter: $this->caseTypeFilter(),
				actorId: $actorId,
				commit: false,
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Caseload release failed', ['error' => $e->getMessage()]);

			return new JSONResponse(
				['error' => 'The caseload could not be released'],
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}//end try

		return new JSONResponse($released, Http::STATUS_CREATED);
	}//end releaseCaseload()

	/**
	 * The 403 refusal for a caller who is not signed in or not a coordinator, else null.
	 *
	 * @param string $actorId The caller's uid, empty when not signed in.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function coordinatorRefusal(string $actorId): ?JSONResponse {
		if ($actorId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		if ($this->accessGuard->isCoordinator(userId: $actorId) === false) {
			return $this->accessGuard->forbidden(message: 'Only a coordinator may release a caseload');
		}

		return null;
	}//end coordinatorRefusal()

	/**
	 * The case type filter the request asks for, or null for every case type.
	 *
	 * @return array{caseType: string}|null
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function caseTypeFilter(): ?array {
		$caseType = trim((string)$this->request->getParam('caseType', ''));
		if ($caseType === '') {
			return null;
		}

		return ['caseType' => $caseType];
	}//end caseTypeFilter()

	/**
	 * Revoke a substitution.
	 *
	 * Allowed for the absentee, the original creator, or a coordinator.
	 *
	 * @param string $id The substitution UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	#[NoAdminRequired]
	public function revoke(string $id): JSONResponse {
		$actorId = $this->accessGuard->currentUid();
		if ($actorId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		$row = $this->accessGuard->find(id: $id);
		if ($row === null) {
			return new JSONResponse(['error' => 'Substitution not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->accessGuard->mayManage(row: $row, userId: $actorId) === false) {
			return $this->accessGuard->forbidden(message: 'You may only revoke your own substitution');
		}

		try {
			$updated = $this->substitutionService->revoke($id);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\Throwable $e) {
			$this->logger->error('Substitution revoke failed', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($updated ?? ['status' => 'revoked']);
	}//end revoke()

	/**
	 * The substituted work routed to the current user (My Work integration).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	#[NoAdminRequired]
	public function substitutedWork(): JSONResponse {
		$userId = $this->accessGuard->currentUid();
		if ($userId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		// Resolution runs in the calling user's RBAC context, so items the
		// substitute cannot read are already excluded.
		$work = $this->substitutionService->getSubstitutedWorkFor(userId: $userId);
		return new JSONResponse($work);
	}//end substitutedWork()

	/**
	 * Capacity-stamped action list for a substitution.
	 *
	 * Visible to the absentee, substitute, creator, or a coordinator.
	 *
	 * @param string $id The substitution UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
	 */
	#[NoAdminRequired]
	public function actions(string $id): JSONResponse {
		$actorId = $this->accessGuard->currentUid();
		if ($actorId === '') {
			return $this->accessGuard->forbidden(message: 'Not authenticated');
		}

		$row = $this->accessGuard->find(id: $id);
		if ($row === null) {
			return new JSONResponse(['error' => 'Substitution not found'], Http::STATUS_NOT_FOUND);
		}

		if ($this->accessGuard->mayView(row: $row, userId: $actorId) === false) {
			return $this->accessGuard->forbidden();
		}

		try {
			$results = $this->auditService->getActionsForSubstitution($id);
		} catch (\Throwable $e) {
			$this->logger->error('Substitution action list failed', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['results' => $results]);
	}//end actions()
}//end class
