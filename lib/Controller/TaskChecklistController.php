<?php

/**
 * A checklist run on a case, as a task
 *
 * Submits one filled-in checklist for a case and reads the runs a case has.
 * A run is an OpenRegister task (see
 * {@see \OCA\Dossiq\Service\Inspection\InspectionRunService}) at
 * `/api/cases/{id}/checklist-results`. The earlier
 * `/api/vth/cases/{id}/inspection-result(s)` stays routed to the
 * `*LegacyPath()` delegates, because the offline client replays to it.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inspection-checklists/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\InspectionRunServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Submits and reads the checklist runs of one case.
 *
 * @spec openspec/specs/inspection-checklists/spec.md
 */
class TaskChecklistController extends Controller {
	/**
	 * The answer to a checklist run the store did not take.
	 *
	 * @var ChecklistRunFailure
	 */
	private readonly ChecklistRunFailure $failures;

	/**
	 * Constructor.
	 *
	 * `IGroupManager` is deliberately NOT injected (#799). The only thing it
	 * did here was the admin bypass in front of a guard that could never
	 * refuse, and `CaseAccessQuestion` performs that same bypass itself, in one
	 * place, next to the per-case check it belongs to.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request
	 * @param IUserSession $userSession User session
	 * @param LoggerInterface $logger Logger
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed)
	 * @param InspectionRunServiceInterface $runs Checklist runs as OpenRegister tasks
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		LoggerInterface $logger,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly InspectionRunServiceInterface $runs,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->failures = new ChecklistRunFailure(logger: $logger, appName: $appName);
	}//end __construct()

	/**
	 * Submit one filled-in checklist for a case.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsHandle()`.
	 *
	 * WHAT THIS REPLACED, AND WHY THE REPLACEMENT IS A DIFFERENT KIND OF THING
	 * (#799). The previous guard read:
	 *
	 *     $params = $this->request->getParams();
	 *     if ($this->groupManager->isAdmin($user->getUID()) === false) {
	 *         $assignedUid = $params['assignedInspector'] ?? '';
	 *         if ($assignedUid !== '' && $assignedUid !== $user->getUID()) {
	 *             throw new OCSForbiddenException('Not authorized ...');
	 *         }
	 *     }
	 *
	 * `$params` is the REQUEST BODY, so the value the guard compared the
	 * caller against was supplied by the caller it was meant to constrain.
	 * There was no input for which it threw: omit `assignedInspector` and
	 * `$assignedUid` is `''`, so the `!== ''` conjunct is false and the branch
	 * is skipped; send your own uid and the second conjunct is false too.
	 * `assignedInspector` is not a property of the `inspectionResult` schema
	 * either, so nothing server-side was ever going to be compared against it.
	 *
	 * The replacement asks a question the caller cannot answer: the case is
	 * READ back through OpenRegister and the acting uid is compared against
	 * the stored `assignee`. Admin still bypasses, as it does on every other
	 * per-case surface in this app; everything else denies, including an
	 * absent OpenRegister and an unresolvable case, because
	 * `CaseAccessQuestion` fails closed at every branch.
	 *
	 * MUTATION access, not read access, and the asymmetry with `runs()`
	 * below is deliberate: submitting an inspection result writes an
	 * enforcement finding against a named address onto the case, so the
	 * narrower predicate (`assignee`) is the defensible one. Reading the
	 * results is granted to the wider `assignees` set that works the case.
	 *
	 * @param string $id UUID of the case
	 *
	 * @return JSONResponse The run
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	#[NoAdminRequired]
	public function submit(string $id): JSONResponse {
		$user = $this->submitter(caseId: $id);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$params = $this->request->getParams();
		$checklistId = (string)($params['checklistId'] ?? '');
		if ($checklistId === '') {
			return new JSONResponse(
				['message' => 'checklistId is required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$result = $this->runs->submit(
				caseId: $id,
				templateId: $checklistId,
				payload: $params,
				actor: $user->getUID()
			);
			return new JSONResponse(data: $result, statusCode: Http::STATUS_CREATED);
		} catch (Throwable $e) {
			return $this->failures->answer(caseId: $id, exception: $e);
		}
	}//end submit()

	/**
	 * The caller when they may submit on the case, or the 403 refusal.
	 *
	 * Per-object authorization, decided ENTIRELY from stored state: the
	 * case is loaded through OpenRegister and its `assignee` compared with
	 * the acting uid. Called before the payload is read at all, so no part
	 * of the request can influence it.
	 *
	 * @param string $caseId The case.
	 *
	 * @return IUser|JSONResponse
	 *
	 * @throws OCSForbiddenException When nobody is signed in.
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	private function submitter(string $caseId): IUser|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSForbiddenException('Not authenticated');
		}

		if ($this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(data: ['error' => 'Not authorized'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return $user;
	}//end submitter()

	/**
	 * Every checklist run of a case.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()`.
	 *
	 * `GET /api/cases/{id}/checklist-results` is a per-case sub-resource
	 * and `$id` is the CASE uuid, so the case-membership predicate applies
	 * directly. Inspection results carry enforcement findings against a named
	 * address, so this is a per-case read of supervision data and not a
	 * catalogue lookup like the checklist templates (which are admin CRUD and
	 * guarded as such, in ChecklistTemplateController).
	 *
	 * @param string $id UUID of the case
	 *
	 * @return JSONResponse The runs
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 */
	#[NoAdminRequired]
	public function runs(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSForbiddenException('Not authenticated');
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $id, user: $user) === false) {
			return new JSONResponse(data: ['error' => 'Not authorized'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$results = $this->runs->runsForCase(caseId: $id, actor: $user->getUID());
		return new JSONResponse(data: $results, statusCode: Http::STATUS_OK);
	}//end runs()

	/**
	 * One checklist run of a case, by its task uuid or by the uuid of the
	 * older inspection report it was carried over from.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()`, as runs().
	 *
	 * `GET /api/cases/{id}/checklist-results/{runId}` answers the run as
	 * runs() lists it, so a page that names one inspection (an enforcement
	 * advice's `inspection`) reads what that inspection established. A run
	 * that is not this case's answers 404.
	 *
	 * @param string $id    UUID of the case
	 * @param string $runId The run's task uuid, or the older report's uuid
	 *
	 * @return JSONResponse The run
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/tasks.md
	 */
	#[NoAdminRequired]
	public function run(string $id, string $runId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new OCSForbiddenException('Not authenticated');
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $id, user: $user) === false) {
			return new JSONResponse(data: ['error' => 'Not authorized'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$wanted = trim($runId);
		foreach ($this->runs->runsForCase(caseId: $id, actor: $user->getUID()) as $run) {
			$legacy = (string)($run['legacyRef'] ?? '');
			if ($wanted !== '' && ((string)($run['id'] ?? '') === $wanted || str_ends_with($legacy, '/' . $wanted) === true)) {
				return new JSONResponse(data: $run, statusCode: Http::STATUS_OK);
			}
		}

		return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
	}//end run()

	/**
	 * submit() on its old address.
	 *
	 * Deprecated alias of POST /api/cases/{id}/checklist-results; remove after the next major.
	 *
	 * @param string $id UUID of the case
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 *
	 * @contract exclude Deprecated path alias for submit(); behaviour covered by the submit() tests.
	 */
	#[NoAdminRequired]
	public function submitLegacyPath(string $id): JSONResponse {
		return $this->submit(id: $id);
	}//end submitLegacyPath()

	/**
	 * runs() on its old address.
	 *
	 * Deprecated alias of GET /api/cases/{id}/checklist-results; remove after the next major.
	 *
	 * @param string $id UUID of the case
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/inspection-checklists/spec.md
	 *
	 * @contract exclude Deprecated path alias for runs(); behaviour covered by the runs() tests.
	 */
	#[NoAdminRequired]
	public function runsLegacyPath(string $id): JSONResponse {
		return $this->runs(id: $id);
	}//end runsLegacyPath()
}//end class
