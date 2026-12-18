<?php

/**
 * Dossiq document assessment controller
 *
 * GET /api/cases/{id}/document-assessments/outstanding answers which
 * documents of a case still wait for an assessment, with their titles, for
 * the assess dialog on the case page. GET /api/cases/{id}/document-assessments
 * answers every document under review with its assessment. Both need read
 * access to the case.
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
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-case-answers-which-documents-still-wait-for-an-assessment-req-das-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\AssessedDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OutstandingDocumentsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Answers the documents under review on a case, all of them or the
 * outstanding ones, to a user who may read it.
 *
 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-case-answers-which-documents-still-wait-for-an-assessment-req-das-001
 */
class DocumentAssessmentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request     The request.
	 * @param OutstandingDocumentsInterface $outstanding Names the documents that wait for an assessment.
	 * @param AssessedDocumentsInterface    $assessed    Lists every document under review with its assessment.
	 * @param CaseAccessQuestionInterface      $guard       Case read access.
	 * @param IUserSession         $userSession The caller.
	 * @param IL10N                $l10n        Translates the refusal the dialog shows.
	 */
	public function __construct(
		IRequest $request,
		private readonly OutstandingDocumentsInterface $outstanding,
		private readonly AssessedDocumentsInterface $assessed,
		private readonly CaseAccessQuestionInterface $guard,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The documents of one case that still wait for an assessment.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse `{count, documents: [{id, title}]}`, or 401, 403 or 503 with `error` and `message`.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-case-answers-which-documents-still-wait-for-an-assessment-req-das-001
	 */
	#[NoAdminRequired]
	public function outstanding(string $id): JSONResponse {
		$refusal = $this->refusal(caseId: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse($this->outstanding->forCase(caseId: $id));
		} catch (Throwable $e) {
			return $this->unavailable();
		}
	}//end outstanding()

	/**
	 * Every document under review on one case, with its assessment.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse `{count, outstanding, documents: [{id, title, outstanding, assessment}]}`, or 401, 403 or 503 with `error` and `message`.
	 *
	 * @spec openspec/changes/archive/2026-11-30-woo-case-screens-and-objections/specs/document-assessment/spec.md#requirement-a-case-answers-every-document-with-its-assessment-req-das-004
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$refusal = $this->refusal(caseId: $id);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return new JSONResponse($this->assessed->forCase(caseId: $id));
		} catch (Throwable $e) {
			return $this->unavailable();
		}
	}//end index()

	/**
	 * The answer that refuses the caller this case, or null when they may read it.
	 *
	 * 401 without a signed-in user, 403 without read access to the case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse|null The refusal, or null to go on.
	 */
	private function refusal(string $caseId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not_authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->guard->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(
				['error' => 'forbidden', 'message' => $this->l10n->t('You do not have access to this case.')],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end refusal()

	/**
	 * The answer when OpenRegister cannot be read: 503, never an empty list.
	 *
	 * @return JSONResponse The 503.
	 */
	private function unavailable(): JSONResponse {
		return new JSONResponse(
			['error' => 'unavailable', 'message' => $this->l10n->t('OpenRegister is not available.')],
			Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end unavailable()
}//end class
