<?php

/**
 * Dossiq Case Rebind Controller.
 *
 * Changing the case TYPE of a running case, which is a different act from
 * moving it along its own version chain: {@see CaseVersionController} owns
 * that, and the difference is that a version move can derive its landing
 * status by name while a rebind cannot derive anything at all.
 *
 * 🔴 `#[NoAdminRequired]` WITH THE GUARD IN THE SERVICE, NOT IN THE UI. The
 * manifest hides the action from anybody outside `dossiq-coordinators`, and a
 * hidden button is not an authorization: this endpoint answers curl. So
 * {@see \OCA\Dossiq\Service\CaseRebindService::rebind()} checks the same group
 * itself and refuses 403 naming the rule, and this controller adds the
 * per-case check on top, because being a coordinator is not the same as being
 * allowed near this particular case (ADR-005 Rule 3, gate 12).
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
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\FindsCaseWriter;
use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRebindServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads what a rebind would cost, and performs it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
class CaseRebindController extends Controller {
	use FindsCaseWriter;

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param string            $appName     The app name.
	 * @param IRequest          $request     The request.
	 * @param CaseRebindServiceInterface $rebind      The act itself.
	 * @param CaseAccessQuestionInterface   $accessGuard Per-case authorization, failing closed.
	 * @param IUserSession      $userSession The session.
	 * @param LoggerInterface   $logger      The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseRebindServiceInterface $rebind,
		private readonly CaseAccessQuestionInterface $accessGuard,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Whether the caller may rebind a case at all.
	 *
	 * Its own endpoint because a manifest `visibleWhen` predicate fetches a URL
	 * and compares one field, and it carries no case id: the question it asks is
	 * about the CALLER, which is exactly the group check D-3 describes. The
	 * per-case half is asked by the endpoints that write.
	 *
	 * @return JSONResponse Whether they may.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-coordinator-may-rebind-a-running-case-with-a-mapping-and-a-reason-req-zv-07
	 */
	#[NoAdminRequired]
	public function permission(): JSONResponse {
		$user = $this->userSession->getUser();

		$uid = '';
		if ($user !== null) {
			$uid = $user->getUID();
		}

		return new JSONResponse(
			['mayRebind' => $this->rebind->mayRebind(uid: $uid)]
		);
	}//end permission()

	/**
	 * The case types this case could be rebound to, and what one would ask for.
	 *
	 * One endpoint for the picker and the preview, for the reason
	 * {@see CaseVersionController::options()} keeps one: the dialog asks both
	 * questions about the same case, and a second round trip would let the two
	 * answers come from different moments.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse The options, with the preview when a target is named.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-coordinator-may-rebind-a-running-case-with-a-mapping-and-a-reason-req-zv-07
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	#[NoAdminRequired]
	public function options(string $caseId): JSONResponse {
		$user = $this->writerOf(caseId: $caseId);
		if ($user === null) {
			return $this->notYours();
		}

		if ($this->rebind->mayRebind(uid: $user->getUID()) === false) {
			return $this->notACoordinator();
		}

		try {
			return new JSONResponse($this->rebindOptionsOf(caseId: $caseId));
		} catch (RefusedException $e) {
			return $this->refused(op: 'rebind-options', e: $e);
		} catch (Throwable $e) {
			return $this->broke(op: 'rebind-options', e: $e);
		}
	}//end options()

	/**
	 * The rebind options of a case, with a preview when the request names a target case type.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array The options, and the preview when a target was named.
	 *
	 * @throws RefusedException When the rebind is refused.
	 * @throws Throwable When reading the options fails.
	 */
	private function rebindOptionsOf(string $caseId): array {
		$answer = $this->rebind->options(caseId: $caseId);

		$target = trim((string)$this->request->getParam('target', ''));
		if ($target !== '') {
			$answer['preview'] = $this->rebind->preview(
				caseId: $caseId,
				targetCaseTypeId: $target,
				targetStatusId: trim((string)$this->request->getParam('status', '')),
				remap: $this->arrayParam(name: 'remap'),
				properties: $this->arrayParam(name: 'properties'),
			);
		}

		return $answer;
	}//end rebindOptionsOf()

	/**
	 * Rebind this case onto another case type.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse What was applied, or the refusal naming the rule.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-coordinator-may-rebind-a-running-case-with-a-mapping-and-a-reason-req-zv-07
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	#[NoAdminRequired]
	public function rebind(string $caseId): JSONResponse {
		$user = $this->writerOf(caseId: $caseId);
		if ($user === null) {
			return $this->notYours();
		}

		try {
			return new JSONResponse(
				$this->rebind->rebind(request: $this->rebindRequest(caseId: $caseId, actorUid: $user->getUID()))
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'rebind', e: $e);
		} catch (Throwable $e) {
			return $this->broke(op: 'rebind', e: $e);
		}
	}//end rebind()

	/**
	 * The rebind as the request asks it, by this actor.
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $actorUid Who rebinds.
	 *
	 * @return array<string, mixed> The rebind request.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-coordinator-may-rebind-a-running-case-with-a-mapping-and-a-reason-req-zv-07
	 */
	private function rebindRequest(string $caseId, string $actorUid): array {
		return [
			'caseId' => $caseId,
			'targetCaseTypeId' => trim((string)$this->request->getParam('target', '')),
			'targetStatusId' => trim((string)$this->request->getParam('status', '')),
			'reason' => (string)$this->request->getParam('reason', ''),
			'properties' => $this->arrayParam(name: 'properties'),
			'actorUid' => $actorUid,
			'remap' => $this->arrayParam(name: 'remap'),
			'confirmDropped' => array_values($this->arrayParam(name: 'confirmDropped')),
		];
	}//end rebindRequest()

	/**
	 * One request parameter that must be a map or a list, or [] when it is not.
	 *
	 * @param string $name The parameter.
	 *
	 * @return array<mixed, mixed> The value.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function arrayParam(string $name): array {
		$value = $this->request->getParam($name, []);
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayParam()

	/**
	 * The answer a caller who may not touch this case gets.
	 *
	 * @return JSONResponse The 403.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function notYours(): JSONResponse {
		return new JSONResponse(
			['message' => 'You cannot change the type of this case.', 'error' => 'case-access-denied'],
			Http::STATUS_FORBIDDEN,
		);
	}//end notYours()

	/**
	 * The answer a handler outside the coordinators gets.
	 *
	 * Named separately from {@see notYours()} because they are different facts:
	 * one says this case is not yours, the other says this ACT is not yours on
	 * any case, and a handler told the first would go looking for a case they
	 * do own and be refused again.
	 *
	 * @return JSONResponse The 403.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-coordinator-may-rebind-a-running-case-with-a-mapping-and-a-reason-req-zv-07
	 */
	private function notACoordinator(): JSONResponse {
		return new JSONResponse(
			[
				'message' => 'Only a case coordinator may change the type of a running case.',
				'error' => 'rebind-is-for-coordinators',
			],
			Http::STATUS_FORBIDDEN,
		);
	}//end notACoordinator()

	/**
	 * A failure that is not a refusal, logged and answered as one.
	 *
	 * @param string    $op The endpoint, for the log line.
	 * @param Throwable $e  The failure.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function broke(string $op, Throwable $e): JSONResponse {
		$this->logger->error('CaseRebindController: ' . $op . ' failed', ['exception' => $e->getMessage()]);

		return new JSONResponse(
			['message' => 'The case was not rebound.', 'error' => 'rebind-failed'],
			Http::STATUS_INTERNAL_SERVER_ERROR,
		);
	}//end broke()
}//end class
