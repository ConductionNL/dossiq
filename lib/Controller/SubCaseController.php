<?php

/**
 * Dossiq sub-case Controller
 *
 * Thin REST surface in front of {@see SubCaseService}. Used by the case
 * detail view (parent + sub-case list) and the case list page (badge counts).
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
 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\BackgroundJob\SubCaseUnlinkJob;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * REST controller for sub-case operations.
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */
class SubCaseController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request Inbound request.
	 * @param SubCaseServiceInterface $subCaseService Backend service.
	 * @param IUserSession $userSession Current user session.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 * @param IJobList|null $jobList Queues a large unlink (#793). Nullable so no construction site breaks;
	 *                               absent, every unlink runs in the request as before.
	 */
	public function __construct(
		IRequest $request,
		private readonly SubCaseServiceInterface $subCaseService,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly ?IJobList $jobList = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List sub-cases of a parent.
	 *
	 * @param string $caseId Parent case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function list(string $caseId): JSONResponse {
		$refusal = $this->readRefusal(caseId: $caseId);
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(
			[
				'results' => $this->subCaseService->listSubCases(parentCaseUuid: $caseId),
			]
		);
	}//end list()

	/**
	 * Return the parent case object.
	 *
	 * @param string $caseId Parent case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function parent(string $caseId): JSONResponse {
		// Authorised on the CHILD case the caller names, not on the parent it
		// resolves to: the parent is the answer, so guarding on it would be
		// circular and would still let an unrelated caller walk the hierarchy.
		$refusal = $this->readRefusal(caseId: $caseId);
		if ($refusal !== null) {
			return $refusal;
		}

		$parent = $this->subCaseService->getParentCase(childCaseUuid: $caseId);
		if ($parent === null) {
			return new JSONResponse(['message' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($parent);
	}//end parent()

	/**
	 * Batch sub-case counts for a list page.
	 *
	 * Accepts `ids` as a comma-separated query parameter or POST body.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse Map keyed by parent UUID.
	 *
	 * @spec openspec/changes/archive/2026-06-13-deelzaak-support/tasks.md#T03
	 */
	public function counts(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$raw = $this->request->getParam('ids', '');
		$ids = [];
		if (is_array($raw) === true) {
			$ids = $raw;
		}

		if (is_array($raw) === false && $raw !== '') {
			$ids = explode(',', (string)$raw);
		}

		$ids = array_values(array_filter(array_map('trim', $ids), static fn ($value): bool => $value !== ''));
		if ($ids === []) {
			return new JSONResponse(['message' => 'ids parameter is required'], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['counts' => $this->subCaseService->getSubCaseCounts(parentUuids: $ids)]);
	}//end counts()

	/**
	 * Pre-flight validate a sub-case creation request.
	 *
	 * Expects JSON body `{ parentCaseUuid, childCaseTypeId }`.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function validate(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$parent = (string)$this->request->getParam('parentCaseUuid', '');
		$child = (string)$this->request->getParam('childCaseTypeId', '');
		if ($parent === '' || $child === '') {
			return new JSONResponse(
				[
					'message' => 'parentCaseUuid and childCaseTypeId are required',
				],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->mayReadParent(parent: $parent, user: $user) === false) {
			return new JSONResponse(['message' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$result = $this->subCaseService->validateCreate(
			parentCaseUuid: $parent,
			childCaseTypeId: $child,
		);

		return $this->answered(result: $result, okStatus: Http::STATUS_OK);
	}//end validate()

	/**
	 * Create a sub-case as a derivation of its parent.
	 *
	 * Expects JSON body `{parentCaseUuid, childCaseTypeId, object}`.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()` on the parent,
	 * for the same reason `validate()` carries one. It is load-bearing twice
	 * here: without it this endpoint would hang an arbitrary case off an
	 * arbitrary parent AND copy that parent's confidentiality and handler onto
	 * it, which is a disclosure rather than an oracle.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	public function create(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$params = $this->createParams();
		if ($params === null) {
			return new JSONResponse(['message' => 'parentCaseUuid, childCaseTypeId and object are required'], Http::STATUS_BAD_REQUEST);
		}

		[$parent, $child, $object] = $params;
		if ($this->mayReadParent(parent: $parent, user: $user) === false) {
			return new JSONResponse(['message' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$result = $this->subCaseService->createSubCase(parentCaseUuid: $parent, childCaseTypeId: $child, childData: $object);

		return $this->answered(result: $result, okStatus: Http::STATUS_CREATED);
	}//end create()

	/**
	 * The parent case, the child case type and the object the request names.
	 *
	 * @return array{0: string, 1: string, 2: array}|null The three, or null when one is missing.
	 */
	private function createParams(): array|null {
		$parent = (string)$this->request->getParam('parentCaseUuid', '');
		$child  = (string)$this->request->getParam('childCaseTypeId', '');
		$object = $this->request->getParam('object', []);
		// An absent `object` reads as [], which passed and failed later as 409 create_failed.
		if ($parent === '' || $child === '' || is_array($object) === false || $object === []) {
			return null;
		}

		return [$parent, $child, $object];
	}//end createParams()

	/**
	 * Refuse a caller who is not signed in or may not read the case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may read the case.
	 */
	private function readRefusal(string $caseId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end readRefusal()

	/**
	 * Whether the caller may read the parent a sub-case would hang off.
	 *
	 * Without this check `validate` is an existence-and-type oracle over every
	 * case on the instance: it answers whether an arbitrary parent uuid exists
	 * and whether a given child type may hang off it. `create` would also copy
	 * that parent's confidentiality and handler onto the new case.
	 *
	 * @param string $parent The parent case uuid.
	 * @param IUser  $user   The caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function mayReadParent(string $parent, IUser $user): bool {
		return $this->caseAccessGuard->allowsRead(caseId: $parent, user: $user) === true;
	}//end mayReadParent()

	/**
	 * The answer for the service's outcome: 409 for a refusal, $okStatus otherwise.
	 *
	 * @param array<string, mixed> $result   The service's outcome.
	 * @param int                  $okStatus The status of a success.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	private function answered(array $result, int $okStatus): JSONResponse {
		if ($result['ok'] === false) {
			return new JSONResponse($result, Http::STATUS_CONFLICT);
		}

		return new JSONResponse($result, $okStatus);
	}//end answered()

	/**
	 * Unlink every sub-case from the given parent.
	 *
	 * Used by the "delete parent with children" confirmation flow so the
	 * sub-cases survive deletion as orphans.
	 *
	 * The response now reports `unlinked`, `failed`, `total` and `complete`
	 * rather than a bare count. A partial unlink used to return `200 OK` with a
	 * count that under-reported silently, and the caller went on to delete the
	 * parent — orphaning the remaining children under a dead reference. The
	 * caller MUST check `complete` before deleting the parent (procest#793).
	 *
	 * A parent with more than SubCaseUnlinkJob::SYNC_LIMIT sub-cases is not
	 * detached in the request: the unlink is queued and the answer is 202 with
	 * `queued: true` and the number waiting (#793). The parent cannot be
	 * deleted until the job has detached them all.
	 *
	 * @param string $caseId Parent case UUID.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	public function unlink(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// Mass-detaches every sub-case of the named parent. Mutation access,
		// not read access: this is the most destructive endpoint in the file.
		if ($this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		// #793: a parent with more sub-cases than a request should save one by
		// one is detached by a queued job, as the background service account.
		// Deleting the parent meanwhile is refused while a sub-case names it
		// (CaseDeleteGuardListener), so nothing is orphaned by the wait.
		$waiting = count($this->subCaseService->listSubCases(parentCaseUuid: $caseId));
		if ($this->jobList !== null && $waiting > SubCaseUnlinkJob::SYNC_LIMIT) {
			$this->jobList->add(SubCaseUnlinkJob::class, ['parentCaseId' => $caseId, 'requestedBy' => $user->getUID()]);
			return new JSONResponse(
				['queued' => true, 'unlinked' => 0, 'failed' => 0, 'total' => $waiting, 'complete' => false],
				Http::STATUS_ACCEPTED
			);
		}

		$result = $this->subCaseService->unlinkSubCases(parentCaseUuid: $caseId);

		// A partial unlink is not a success. 207 keeps the body readable to the
		// existing caller while making the incomplete case distinguishable from
		// a clean one by status code alone.
		$status = Http::STATUS_OK;
		if ($result['complete'] === false) {
			$status = Http::STATUS_MULTI_STATUS;
		}

		return new JSONResponse($result, $status);
	}//end unlink()
}//end class
