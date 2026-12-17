<?php

/**
 * Asking the holder for a case, and answering.
 *
 * The pull, beside the push. `CaseHandoverController` moves a case away from
 * the person who has it; this one asks the person who has it for it, and the
 * answer is theirs to give.
 *
 * 🔴 THE TWO GUARDS ARE DIFFERENT ON PURPOSE. Asking needs READ access: the
 * asker does not hold the case, so requiring mutation access would refuse
 * exactly the people the request exists for. Answering needs MUTATION access,
 * because an accept moves the case, and letting anyone who can read a case
 * accept a request on it would be a way to take somebody's work off them
 * without ever handing it over (ADR-005 Rule 3).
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Controller\Support\TranslatesRefusals;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTakeoverRequestInterface;
use OCA\Dossiq\Service\Custody\CustodyNames;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Ask, accept, refuse, and read what was asked.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseTakeoverController extends Controller {

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param string              $appName     The app name.
	 * @param IRequest            $request     The request.
	 * @param CaseTakeoverRequestInterface $takeovers   The pull and its answers.
	 * @param CaseAccessQuestionInterface     $accessGuard Per-case authorization, failing closed.
	 * @param IUserSession        $userSession The session.
	 * @param LoggerInterface     $logger      The logger.
	 * @param CustodyNames        $names       Display names of the units and people a request names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseTakeoverRequestInterface $takeovers,
		private readonly CaseAccessQuestionInterface $accessGuard,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly CustodyNames $names,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Ask the holder for a case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse The request, or the refusal.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	#[NoAdminRequired]
	public function ask(string $caseId): JSONResponse {
		$user = $this->guardedCaller()->reader(caseId: $caseId);
		if ($user === null) {
			return $this->guardedCaller()->notYours();
		}

		$reason = trim((string)$this->request->getParam('reason', ''));
		if ($reason === '') {
			return new JSONResponse(
				['message' => 'Say why you should have the case.', 'error' => 'takeover-reason-missing'],
				Http::STATUS_BAD_REQUEST,
			);
		}

		try {
			return new JSONResponse(
				$this->takeovers->request(caseId: $caseId, requestedBy: $user->getUID(), reason: $reason)
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'takeover ask', e: $e);
		}
	}//end ask()

	/**
	 * Accept: the case goes to the asker.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $takeoverId The request's uuid.
	 *
	 * @return JSONResponse The answered request, or the refusal.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	#[NoAdminRequired]
	public function accept(string $caseId, string $takeoverId): JSONResponse {
		$user = $this->guardedCaller()->writer(caseId: $caseId);
		if ($user === null) {
			return $this->guardedCaller()->notYours();
		}

		try {
			return new JSONResponse(
				$this->takeovers->accept(takeoverId: $takeoverId, acceptedBy: $user->getUID(), caseId: $caseId)
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'takeover accept', e: $e);
		}
	}//end accept()

	/**
	 * Refuse: the case stays, and the reason is recorded.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $takeoverId The request's uuid.
	 *
	 * @return JSONResponse The answered request, or the refusal.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	#[NoAdminRequired]
	public function refuse(string $caseId, string $takeoverId): JSONResponse {
		$user = $this->guardedCaller()->writer(caseId: $caseId);
		if ($user === null) {
			return $this->guardedCaller()->notYours();
		}

		$reason = trim((string)$this->request->getParam('reason', ''));
		if ($reason === '') {
			return new JSONResponse(
				['message' => 'A refusal without a reason is not an answer.', 'error' => 'takeover-reason-missing'],
				Http::STATUS_BAD_REQUEST,
			);
		}

		try {
			return new JSONResponse(
				$this->takeovers->refuse(takeoverId: $takeoverId, reason: $reason, refusedBy: $user->getUID(), caseId: $caseId)
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'takeover refuse', e: $e);
		}
	}//end refuse()

	/**
	 * Every request made on a case, newest first.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse The requests, or the refusal.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-colleague-may-ask-the-holder-for-a-case-req-cus-02
	 */
	#[NoAdminRequired]
	public function onCase(string $caseId): JSONResponse {
		if ($this->guardedCaller()->reader(caseId: $caseId) === null) {
			return $this->guardedCaller()->notYours();
		}

		$requests = $this->names->withNames(rows: $this->takeovers->onCase(caseId: $caseId));

		return new JSONResponse(['caseId' => $caseId, 'requests' => $requests, 'total' => count($requests)]);
	}//end onCase()

	/**
	 * Who may read or write on the case, and the refusal when they may not.
	 *
	 * @return CaseCaller
	 */
	private function guardedCaller(): CaseCaller {
		return new CaseCaller(userSession: $this->userSession, accessGuard: $this->accessGuard);
	}//end guardedCaller()
}//end class
