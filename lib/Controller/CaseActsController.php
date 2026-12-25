<?php

/**
 * The acts on a case that are not status moves and not statutory gestures.
 *
 *  - GET  /api/case/{caseId}/acts             what this handler may do, and why not
 *  - POST /api/case/{caseId}/finish           {reason, resultTypeId?, status?}
 *  - POST /api/case/{caseId}/abort            {reason, resultTypeId?, status?}
 *  - POST /api/case/{caseId}/hold             {reason, until}
 *  - POST /api/case/{caseId}/release-hold     {reason}
 *  - POST /api/case/{caseId}/draft            (no body)
 *  - POST /api/case/{caseId}/promote          (no body)
 *  - POST /api/case/{caseId}/incompleteness   {fields: [...]}
 *
 * 🔴 WHY A SECOND CONTROLLER RATHER THAN MORE METHODS ON
 * {@see CaseLifecycleController}. That one owns opschorten, hervatten,
 * verlengen and heropenen: four statutory gestures over the TERM, each of
 * which goes through a TermijnInstance. These nine are acts over the case's
 * own state, and three of them are gated by a role the case type declares
 * rather than by the admin group. Two different gates and two different
 * subjects in one class is how the wrong guard ends up on the wrong method.
 *
 * Archiving and taking a case back out of the archive are routed by
 * {@see CaseArchiveController}, over the same {@see CaseActCalls}.
 *
 * Every method is `#[NoAdminRequired]` and every method runs the per-case
 * guard first: without it these would be nine ways for any signed-in user to
 * act on any case by its uuid. The act's own role gate runs after, inside the
 * service, because it needs the case's type and the guard has already proved
 * the caller may touch the case at all.
 *
 * Refusals are {@see RefusedException}s and are rendered by
 * {@see TranslatesRefusals}: `{message, error}` per ADR-050, with the rule
 * slug in `error` and the sentence the throw site authored in `message`.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseActCalls;
use OCA\Dossiq\Kernel\Contracts\CaseActsOverviewInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Finish, abort, hold, draft, promote and record incompleteness, and the menu read.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CaseActsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The HTTP request.
	 * @param CaseActCalls $calls Every act on a case, behind the session check and the per-case guard.
	 * @param CaseActsOverviewInterface $overview The read the menu is drawn from.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseActCalls $calls,
		private readonly CaseActsOverviewInterface $overview,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * What this handler may do to this case, with a reason on every refusal.
	 *
	 * 🔑 A REFUSED ACT IS LISTED, NOT OMITTED. The menu shows it disabled with
	 * the reason, because an act that is simply absent teaches nobody why. So
	 * the answer carries every act, each with `allowed` and, when it is not,
	 * the sentence naming the role or the state that refuses it.
	 *
	 * Anyone who may read the case reads it; a reader who is not its handler
	 * gets every act refused with the sentence that says to claim it first.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/specs/case-access-control/spec.md#requirement-a-handling-team-member-opens-a-case-of-its-case-type-before-it-is-claimed-req-acc-11
	 */
	#[NoAdminRequired]
	public function acts(string $caseId): JSONResponse {
		$user = $this->guardReader(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		$mayAct = $this->calls->mayAct(caseId: $caseId, user: $user);

		return $this->calls->answered(
			caseId: $caseId,
			run: fn (): array => $this->refusedUnlessHandler(overview: $this->overview->overview(caseId: $caseId), mayAct: $mayAct),
		);
	}//end acts()

	/**
	 * Whether this case is ready to be archived, item by item, for the archive dialog.
	 *
	 * Read access is enough, as for the act menu: the checklist tells, the
	 * archive act itself refuses whoever may not archive.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function archiveReadiness(string $caseId): JSONResponse {
		$user = $this->guardReader(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		return $this->calls->answered(
			caseId: $caseId,
			run: fn (): array => $this->overview->archiveReadiness(caseId: $caseId),
		);
	}//end archiveReadiness()

	/**
	 * The overview as a reader who may not act sees it: every act listed, none allowed.
	 *
	 * A handling team member reads an unclaimed case of their team, but only
	 * its handler acts on it, so each act carries the sentence that says so.
	 *
	 * @param array<string, mixed> $overview The overview for the handler.
	 * @param bool $mayAct Whether the caller may act on the case.
	 *
	 * @return array<string, mixed> The overview the caller is answered.
	 *
	 * @spec openspec/specs/case-access-control/spec.md#requirement-a-handling-team-member-opens-a-case-of-its-case-type-before-it-is-claimed-req-acc-11
	 */
	private function refusedUnlessHandler(array $overview, bool $mayAct): array {
		if ($mayAct === true) {
			return $overview;
		}

		$sentence = $this->calls->translated(sentence: 'Claim this case first: only its handler acts on it.');
		foreach (['acts', 'alwaysAvailable'] as $list) {
			if (is_array($overview[$list] ?? null) === false) {
				continue;
			}

			foreach ($overview[$list] as $index => $act) {
				if (is_array($act) === true && array_key_exists('allowed', $act) === true) {
					$overview[$list][$index]['allowed'] = false;
					$overview[$list][$index]['reason'] = $sentence;
				}
			}
		}

		return $overview;
	}//end refusedUnlessHandler()

	/**
	 * Finish the case: it reached its result.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function finish(string $caseId): JSONResponse {
		return $this->deprecatedBy(action: 'finish', response: $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->finish(
				caseId: $caseId,
				reason: (string)$this->request->getParam('reason', ''),
				resultTypeId: (string)$this->request->getParam('resultTypeId', ''),
				toStatus: (string)$this->request->getParam('status', ''),
			),
		));
	}//end finish()

	/**
	 * Abort the case: an intrekking, and no besluit.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function abort(string $caseId): JSONResponse {
		return $this->deprecatedBy(action: 'abort', response: $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->abort(
				caseId: $caseId,
				reason: (string)$this->request->getParam('reason', ''),
				resultTypeId: (string)$this->request->getParam('resultTypeId', ''),
				toStatus: (string)$this->request->getParam('status', ''),
			),
		));
	}//end abort()

	/**
	 * Hold the case until a date.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function hold(string $caseId): JSONResponse {
		return $this->deprecatedBy(action: 'hold', response: $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->hold(
				caseId: $caseId,
				reason: (string)$this->request->getParam('reason', ''),
				until: (string)$this->request->getParam('until', ''),
			),
		));
	}//end hold()

	/**
	 * Take the case off hold.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function releaseHold(string $caseId): JSONResponse {
		return $this->deprecatedBy(action: 'release-hold', response: $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->releaseHold(
				caseId: $caseId,
				reason: (string)$this->request->getParam('reason', ''),
			),
		));
	}//end releaseHold()

	/**
	 * Make this case a draft: no term, no list, its author only.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function draft(string $caseId): JSONResponse {
		return $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->draft(caseId: $caseId),
		);
	}//end draft()

	/**
	 * Promote a draft into a case, binding the term.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function promote(string $caseId): JSONResponse {
		return $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->promote(caseId: $caseId),
		);
	}//end promote()

	/**
	 * Record which required fields were knowingly left empty.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function incompleteness(string $caseId): JSONResponse {
		$fields = $this->request->getParam('fields', []);
		if (is_array($fields) === false) {
			$fields = [];
		}

		return $this->deprecatedBy(
			action: 'record-incompleteness',
			response: $this->calls->guarded(
				caseId: $caseId,
				run: fn (): array => $this->calls->acts()->recordIncompleteness(caseId: $caseId, fields: $fields),
			),
		);
	}//end incompleteness()

	/**
	 * Marks a route's answer as deprecated in favour of the case's declared action.
	 *
	 * @param string       $action   The declared action that succeeds the route.
	 * @param JSONResponse $response The route's answer.
	 *
	 * @return JSONResponse The same answer with Deprecation and successor headers.
	 */
	private function deprecatedBy(string $action, JSONResponse $response): JSONResponse {
		$response->addHeader('Deprecation', 'true');
		$response->addHeader('X-Dossiq-Successor', 'x-openregister-action.'.$action);

		return $response;
	}//end deprecatedBy()

	/**
	 * The caller when they may read the case, otherwise the refusal.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return \OCP\IUser|JSONResponse The caller, or the refusal response.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function guardReader(string $caseId): \OCP\IUser|JSONResponse {
		return $this->calls->reader(caseId: $caseId);
	}//end guardReader()
}//end class
