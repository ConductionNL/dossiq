<?php

/**
 * Dossiq case finding follow-up controller.
 *
 * What follows a recorded finding, when its case type declares it: the
 * approval by the role the type names, and the letter the type declares.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\Finding\FindingApproval;
use OCA\Dossiq\Service\Finding\FindingLetter;
use OCA\Dossiq\Service\Finding\FindingRefused;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Approve a finding and write the letter that answers it.
 *
 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
 */
class CaseFindingFollowUpController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                      $appName     The app name.
	 * @param IRequest                    $request     The request.
	 * @param FindingApproval             $approval    Approves a finding.
	 * @param FindingLetter               $letter      Writes the letter for a finding.
	 * @param IUserSession                $userSession The user session.
	 * @param CaseAccessQuestionInterface $caseAccess  Per-case authorization guard.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FindingApproval $approval,
		private readonly FindingLetter $letter,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccess,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Approve a finding. A case the user may not read answers 403 before
	 * anything is read; so does a person who does not hold the role the case
	 * type names. A finding with nothing to approve, or approved already,
	 * answers 400 with the reason.
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $findingId The finding UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	#[NoAdminRequired]
	public function approve(string $caseId, string $findingId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not read this case.'], Http::STATUS_FORBIDDEN);
		}

		try {
			$finding = $this->approval->approve(
				caseId: $caseId,
				findingId: trim($findingId),
				approver: ['uid' => $user->getUID(), 'name' => (string)$user->getDisplayName()]
			);
		} catch (FindingRefused $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The verdict could not be approved. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($finding);
	}//end approve()

	/**
	 * Write the letter the case type declares for a finding and file it on
	 * the case. A case the user may not change answers 403 before anything
	 * is read; a letter that is not due, or that Filinq could not make,
	 * answers 400 with the reason.
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $findingId The finding UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/complaint-reply-letter/specs/complaint-reply-letter/spec.md
	 */
	#[NoAdminRequired]
	public function letter(string $caseId, string $findingId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		try {
			$finding = $this->letter->write(caseId: $caseId, findingId: trim($findingId));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The letter could not be made. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($finding, Http::STATUS_CREATED);
	}//end letter()
}//end class
