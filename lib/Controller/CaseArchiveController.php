<?php

/**
 * Archiving a case and taking it back out of the archive.
 *
 *  - POST /api/case/{caseId}/archive          {reason, notifyRequester?}
 *  - POST /api/case/{caseId}/unarchive        {reason}
 *
 * These two acts are the case's own state, like the acts
 * {@see CaseActsController} routes, and go through the same guard and answer
 * ({@see CaseActCalls}). They have a controller of their own because the
 * archive alone tells the requester afterwards: the requester notice is a
 * collaborator no other act needs. The archive checklist the dialog reads
 * stays a read of the act menu (`caseActs#archiveReadiness`).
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
use OCA\Dossiq\Kernel\Contracts\ArchiveRequesterNoticeInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Archive and unarchive a case.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CaseArchiveController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The HTTP request.
	 * @param CaseActCalls $calls Every act on a case, behind the session check and the per-case guard.
	 * @param ArchiveRequesterNoticeInterface|null $archiveNotice Tells the requester an archived case is completed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseActCalls $calls,
		private readonly ?ArchiveRequesterNoticeInterface $archiveNotice = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Archive a finished case: commit the retention its result type carries.
	 *
	 * With `notifyRequester` the requester is told afterwards that the case is
	 * completed, and the answer carries whether they were, under `notice`.
	 * A refused archive tells nobody.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function archive(string $caseId): JSONResponse {
		$notify = in_array($this->request->getParam('notifyRequester', false), [true, 'true', '1', 1], true);

		$response = $this->calls->guarded(
			caseId: $caseId,
			run: function () use ($caseId, $notify): array {
				$archived = $this->calls->acts()->archive(
					caseId: $caseId,
					reason: (string)$this->request->getParam('reason', ''),
				);
				if ($notify === true) {
					$archived['notice'] = $this->tellRequester(caseId: $caseId);
				}

				return $archived;
			},
		);
		// One release with the declared action `archive` as its successor (object-actions-declared-and-run 5.3).
		$response->addHeader('Deprecation', 'true');
		$response->addHeader('X-Dossiq-Successor', 'x-openregister-action.archive');

		return $response;
	}//end archive()

	/**
	 * Tell the requester that their archived case is completed.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, string> Whether the requester was told, and why not.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	private function tellRequester(string $caseId): array {
		if ($this->archiveNotice === null) {
			return [
				'noticeStatus' => 'not-sent',
				'noticeChannel' => '',
				'noticeReasonCode' => 'notice-not-wired',
				'noticeReason' => 'No sender is wired, so the requester was not told.',
			];
		}

		return $this->archiveNotice->tell(caseId: $caseId);
	}//end tellRequester()

	/**
	 * Take a case back out of the archive: one act, no wizard.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function unarchive(string $caseId): JSONResponse {
		return $this->calls->guarded(
			caseId: $caseId,
			run: fn (): array => $this->calls->acts()->unarchive(
				caseId: $caseId,
				reason: (string)$this->request->getParam('reason', ''),
			),
		);
	}//end unarchive()
}//end class
