<?php

/**
 * Dossiq ConsultationAccessGuard.
 *
 * Authorization and request-decoding collaborator for the consultation
 * (adviesaanvraag) endpoints. Split out of ConsultationController so that
 * controller keeps only endpoint shape: the rules for who may see or mutate a
 * consultation — authenticated, consultation exists, and the caller is the
 * aanvrager, the assignee or an administrator (OWASP A01:2021, ADR-005 Rule 3)
 * — live here and nowhere else.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Cases\CaseRebindGate;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\Support\SessionUid;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Override;

/**
 * Resolves and authorizes consultation access for the controller layer.
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */
class ConsultationAccessGuard implements ConsultationAccessGuardInterface {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request, for body decoding.
	 * @param ConsultationService $consultationService The consultation service.
	 * @param IUserSession $userSession The user session.
	 * @param IGroupManager $groupManager The group manager, for the admin bypass.
	 * @param CaseAccessQuestionInterface $caseAccess The case pages' read check, for the lists.
	 * @param BackgroundServiceAccount $serviceAccount The account the scheduled workflows call as.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ConsultationService $consultationService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly CaseAccessQuestionInterface $caseAccess,
		private readonly BackgroundServiceAccount $serviceAccount,
	) {
	}//end __construct()

	/**
	 * Which advice requests the caller may see in a list: those on a case the
	 * caller may read (the case pages' own check). The background service
	 * account, which runs the scheduled consultation workflows, sees them all.
	 * Without a caller nothing is readable.
	 *
	 * @return callable(array<string, mixed>): bool The test, asked of each request before a list is built.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-a-consultation-list-shows-only-requests-on-cases-the-caller-may-read
	 */
	#[Override]
	public function readableFilter(): callable {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return static fn (): bool => false;
		}

		if ($this->isServiceAccount(user: $user) === true) {
			return static fn (): bool => true;
		}

		$known = [];
		return function (array $consultation) use ($user, &$known): bool {
			$caseId = trim((string)($consultation['parentCase'] ?? ''));
			if ($caseId === '') {
				return false;
			}

			$known[$caseId] ??= $this->caseAccess->allowsRead(caseId: $caseId, user: $user);
			return $known[$caseId];
		};
	}//end readableFilter()

	/**
	 * Refuse a caller who may not read figures across every case: allowed are
	 * administrators, the coordinators group and the background service account.
	 *
	 * @return JSONResponse|null Null when allowed, a 401 or 403 response otherwise.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-the-bottleneck-report-is-for-coordinators
	 */
	#[Override]
	public function requireCoordinator(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		if ($this->groupManager->isAdmin($uid) === true
			|| $this->groupManager->isInGroup($uid, CaseRebindGate::COORDINATOR_GROUP) === true
			|| $this->isServiceAccount(user: $user) === true
		) {
			return null;
		}

		return new JSONResponse(['error' => 'Only coordinators may read this report'], Http::STATUS_FORBIDDEN);
	}//end requireCoordinator()

	/**
	 * Whether the caller is the configured background service account, in its group.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return bool True for that account.
	 */
	private function isServiceAccount(IUser $user): bool {
		$configured = $this->serviceAccount->configuredUserId();

		return $configured !== ''
			&& $user->getUID() === $configured
			&& $this->groupManager->isInGroup($configured, BackgroundServiceAccount::GROUP) === true;
	}//end isServiceAccount()

	/**
	 * Reject an unauthenticated caller.
	 *
	 * @return JSONResponse|null Null when a user is signed in, a 401 response otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	#[Override]
	public function requireUser(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return null;
	}//end requireUser()

	/**
	 * Refuse a caller who may not act on the case a new consultation is asked on.
	 *
	 * The background service account may; a blank case is left to the field validation.
	 *
	 * @param string $caseId The case the consultation is asked on.
	 *
	 * @return JSONResponse|null Null when allowed, a 401 or 403 response otherwise.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consultations-must-be-first-class-entities-linked-to-parent-cases
	 */
	#[Override]
	public function requireCaseHandler(string $caseId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$caseId = trim($caseId);
		if ($caseId === '' || $this->isServiceAccount(user: $user) === true || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === true) {
			return null;
		}

		return new JSONResponse(['error' => 'You may not ask for advice on this case'], Http::STATUS_FORBIDDEN);
	}//end requireCaseHandler()

	/**
	 * The signed-in user's UID, or an empty string when there is no session.
	 *
	 * @return string The current UID.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	#[Override]
	public function currentUid(): string {
		return (new SessionUid(userSession: $this->userSession))->uid();
	}//end currentUid()

	/**
	 * Authenticate the caller, load the consultation and authorize access.
	 *
	 * A user is authorized when they are the aanvrager (original requestor),
	 * the assignee (individual handler), or an administrator.
	 *
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return ConsultationAccess The denial response, or the resolved consultation.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	#[Override]
	public function authorize(string $consultationId): ConsultationAccess {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new ConsultationAccess(
				error: new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED),
			);
		}

		$consultation = $this->consultationService->getConsultation(consultationId: $consultationId);
		if ($consultation === null) {
			return new ConsultationAccess(
				error: new JSONResponse(['error' => 'Consultation not found'], Http::STATUS_NOT_FOUND),
			);
		}

		if ($this->isPermitted(consultation: $consultation, uid: $user->getUID()) === false) {
			return new ConsultationAccess(
				error: new JSONResponse(
					['error' => 'Access to this consultation is not permitted'],
					Http::STATUS_FORBIDDEN,
				),
			);
		}

		return new ConsultationAccess(error: null, consultation: $consultation, uid: $user->getUID());
	}//end authorize()

	/**
	 * Whether the user may act on this consultation.
	 *
	 * @param array<string, mixed> $consultation The consultation data.
	 * @param string $uid The user's UID.
	 *
	 * @return bool True when the user is the aanvrager, the assignee or an admin.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	private function isPermitted(array $consultation, string $uid): bool {
		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		$applicant = $consultation['applicant'] ?? '';
		$assignee = $consultation['assignee'] ?? '';

		return ($uid === $applicant || ($assignee !== '' && $uid === $assignee));
	}//end isPermitted()

	/**
	 * Reject a create payload whose dependsOn list would form a cycle.
	 *
	 * @param array<string, mixed> $data The decoded create payload.
	 *
	 * @return JSONResponse|null A 400 response on a cycle, null otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	#[Override]
	public function dependencyCycleError(array $data): ?JSONResponse {
		$dependsOn = $data['dependsOn'] ?? [];
		if (is_array($dependsOn) === false || empty($dependsOn) === true) {
			return null;
		}

		if ($this->consultationService->validateDependencyCycle(
			consultationId: '',
			dependsOn: $dependsOn,
		) === false
		) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Dependency cycle detected in dependsOn list'],
			Http::STATUS_BAD_REQUEST,
		);
	}//end dependencyCycleError()

	/**
	 * Parse the request body as JSON and return it as an array.
	 *
	 * @return array<string, mixed> The decoded body, or an empty array.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
	 */
	#[Override]
	public function requestBody(): array {
		// 🔴 `getContent()` IS PROTECTED ON THE CONCRETE REQUEST, AND ABSENT
		// FROM `OCP\IRequest`. `OC\AppFramework\Http\Request` declares it
		// protected and has `__get`, not `__call`, so calling it from outside
		// is `Error: Call to protected method` and this endpoint answered 500
		// for every caller. `is_callable()` is the honest test: false for a
		// protected method seen from here, true for the public one the
		// controller tests' request stub exposes. Production therefore reads
		// the stream, which is what the request body is anyway.
		$content = '';
		if (is_callable([$this->request, 'getContent']) === true) {
			$content = (string)call_user_func([$this->request, 'getContent']);
		}

		if ($content === '') {
			$content = (string)file_get_contents('php://input');
		}

		if ($content === '') {
			$content = '{}';
		}

		$decoded = json_decode((string)$content, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return [];
	}//end requestBody()
}//end class
