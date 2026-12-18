<?php

/**
 * The case page's meeting panel: the case's latest multidisciplinary meeting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 * @author   Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\CaseMeeting\CaseMeetingPanel;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GET /api/cases/{caseId}/case-meeting: the latest meeting of a case the user may read.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
 */
class CaseMeetingController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request     The request.
	 * @param IUserSession             $userSession The signed-in user.
	 * @param CaseAccessQuestionInterface $guard       Whether the user may read the case.
	 * @param CaseMeetingPanel         $panel       The panel.
	 * @param LoggerInterface          $logger      Where a failed read is logged.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $guard,
		private readonly CaseMeetingPanel $panel,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The meeting panel of a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The panel; 403 for a case the user may not read.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md#5.2
	 */
	#[NoAdminRequired]
	public function show(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->guard->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['ok' => false, 'reason' => 'access_denied'], Http::STATUS_FORBIDDEN);
		}

		try {
			return new JSONResponse($this->panel->describe(caseId: $caseId));
		} catch (Throwable $e) {
			$this->logger->warning('CaseMeeting: the meeting could not be read', ['caseId' => $caseId, 'exception' => $e->getMessage()]);

			return new JSONResponse(['ok' => false, 'reason' => 'meeting_unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end show()
}//end class
