<?php

/**
 * Dossiq mail parties report controller.
 *
 * Answers the parties of a case's collected mail (REQ-WRR-004) for any case
 * type. Who may read it is decided here, in the body: `#[NoAdminRequired]`
 * lets any signed-in user reach the method, which then needs the
 * organisation's parties switch (REQ-WRR-001) and read access to the case.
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
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\MailPartiesReportInterface;
use OCA\Dossiq\Disclosure\DisclosureReportSwitches;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * The parties report of one case's collected mail, rendered by the report engine, with its exports.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
 */
class MailPartiesReportController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request       The request.
	 * @param DisclosureReportSwitches $switches      The organisation's report switches.
	 * @param CaseAccessQuestionInterface   $accessGuard   Whether the caller may read the case.
	 * @param MailPartiesReportInterface $partiesReport The parties of a case's collected mail.
	 * @param IUserSession      $userSession   The user session.
	 * @param IL10N             $l10n          The translations.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly DisclosureReportSwitches $switches,
		private readonly CaseAccessQuestionInterface $accessGuard,
		private readonly MailPartiesReportInterface $partiesReport,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Counts per sender, recipient and domain of the case's collected mail, plus unreadable.
	 *
	 * The figures come from the engine template `mail-parties`. `?format=` with
	 * csv, xlsx, ods, html or pdf answers the engine's file as a download, which the
	 * page offers as a plain link that carries no CSRF token.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse|DataDownloadResponse The report, or the refusal.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-collection-reported-by-sender-recipient-and-domain-req-wrr-004
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $id): JSONResponse|DataDownloadResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not-authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->switches->isOn(switch: DisclosureReportSwitches::PARTIES) === false) {
			return new JSONResponse(
				['error' => 'woo-report-off', 'message' => $this->l10n->t('Your organisation has not switched this report on.')],
				Http::STATUS_FORBIDDEN
			);
		}

		if ($this->accessGuard->allowsRead(caseId: $id, user: $user) === false) {
			return new JSONResponse(
				['error' => 'case-not-readable', 'message' => $this->l10n->t('You cannot read this case, so its report cannot be shown.')],
				Http::STATUS_FORBIDDEN
			);
		}

		return $this->fromEngine(id: $id, format: (string)$this->request->getParam('format', ''));
	}//end show()

	/**
	 * The report as the engine renders it: JSON for the screen, or a file for an export format.
	 *
	 * @param string $id     The case uuid.
	 * @param string $format '' for the screen, else one of the engine's export formats.
	 *
	 * @return JSONResponse|DataDownloadResponse The report, or the engine's refusal or failure.
	 */
	private function fromEngine(string $id, string $format): JSONResponse|DataDownloadResponse {
		if ($format !== '' && in_array($format, MailPartiesReportInterface::EXPORT_FORMATS, true) === false) {
			return $this->formatNotOffered();
		}

		try {
			if ($format === '') {
				return new JSONResponse(['case' => $id] + $this->partiesReport->forCase(caseId: $id));
			}

			$file = $this->partiesReport->export(caseId: $id, format: $format);
			return new DataDownloadResponse($file['bytes'], $file['filename'], $file['mime']);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}
	}//end fromEngine()

	/**
	 * The answer to an export format the engine does not offer.
	 *
	 * @return JSONResponse
	 */
	private function formatNotOffered(): JSONResponse {
		return new JSONResponse(
			['error' => 'format-not-offered', 'message' => $this->l10n->t('This report cannot be exported in that format.')],
			Http::STATUS_BAD_REQUEST
		);
	}//end formatNotOffered()

	/**
	 * The answer when the engine refused the caller (OpenRegister's NotAuthorizedException,
	 * code 403) or could not render. The report class logs the failure.
	 *
	 * @param Throwable $error What the engine threw.
	 *
	 * @return JSONResponse
	 */
	private function failure(Throwable $error): JSONResponse {
		if ($error->getCode() === Http::STATUS_FORBIDDEN) {
			return new JSONResponse(
				['error' => 'not-readable', 'message' => $this->l10n->t('You cannot read the mail of this case, so its report cannot be shown.')],
				Http::STATUS_FORBIDDEN
			);
		}

		return new JSONResponse(
			['error' => 'report-failed', 'message' => $this->l10n->t('The report could not be made. Try again later.')],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end failure()
}//end class
