<?php

/**
 * Dossiq case resident thread controller: the Contact tab's conversation.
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
 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Portal\CaseResidentThread;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Answers the conversation with the resident on one case, for a reader of the case only.
 *
 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
 */
class CaseResidentThreadController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request         The request.
	 * @param CaseAccessGuardInterface $caseAccessGuard The per-case access check.
	 * @param IUserSession             $userSession     The session.
	 * @param CaseResidentThread       $thread          The thread reader.
	 * @param IL10N                    $l10n            The translations.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseAccessGuardInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly CaseResidentThread $thread,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The contact moments and portal messages of the case: `{results: [...]}`.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse The thread, or the refusal.
	 *
	 * @spec openspec/changes/portal-conversation-live-pass/tasks.md#task-1.1
	 */
	#[NoAdminRequired]
	public function index(string $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not-authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->hasCaseReadAccess(caseId: $id, user: $user) === false) {
			return new JSONResponse(
				['error' => 'no-case-access', 'message' => $this->l10n->t('You do not have access to this case')],
				Http::STATUS_FORBIDDEN
			);
		}

		return new JSONResponse(['results' => $this->thread->forCase(caseId: $id)]);
	}//end index()
}//end class
