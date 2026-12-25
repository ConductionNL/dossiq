<?php

/**
 * Dossiq case resident thread controller: the Contact tab's conversation.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 * @spec     openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Portal\CaseResidentThread;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Answers the conversation with the resident on one case, for a reader of the case only.
 *
 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
 */
class CaseResidentThreadController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The request.
	 * @param IL10N              $l10n    The translations.
	 * @param CaseResidentThread $thread  The thread, read for the signed-in reader.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IL10N $l10n,
		private readonly CaseResidentThread $thread,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The contact moments and portal messages of the case: `{results: [...]}`, or 403.
	 *
	 * @param string $id The case UUID.
	 *
	 * @return JSONResponse The thread, or the refusal.
	 *
	 * @no-admin-idor-exempt The guard is in CaseResidentThread::forReader(), which answers null (so 403) unless
	 *   CaseAccessGuard::allowsRead() lets the signed-in caller read this case.
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-conversation-live-pass/tasks.md#task-1.1
	 */
	#[NoAdminRequired]
	public function thread(string $id): JSONResponse {
		$rows = $this->thread->forReader(caseId: $id);
		if (is_array($rows) === true) {
			return new JSONResponse(['results' => $rows]);
		}

		$refusal = $this->l10n->t('You do not have access to this case');

		return new JSONResponse(['error' => 'no-case-access', 'message' => $refusal], Http::STATUS_FORBIDDEN);
	}//end thread()
}//end class
