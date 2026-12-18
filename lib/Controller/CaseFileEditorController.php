<?php
/**
 * Opening a file on a case in the instance's editor.
 *
 * A case's files live in the openregister account's home, outside every
 * person's Files app, so an editor opened by file id finds nothing for the
 * person who asks. This endpoint checks the case and the file the way a
 * change to the case is checked, then shares that one file with the caller
 * (read and update, nothing else) through OpenRegister's own sharing handler
 * and answers with the Files app link that opens it in the editor.
 *
 * Every check runs before the share: the case must allow the caller to change
 * it, the file must sit in the case's own folder, OpenRegister's restriction
 * guard must let the caller read it, and when a document record names the
 * file, every case of that document must allow the write.
 *
 * The share is accepted for the caller before the link goes out. A share that
 * is still pending (the caller does not take shares by default, or the
 * instance forces acceptance) is not mounted in the caller's files, so the
 * editor looks the file id up there and answers "File not found".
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Controller\Support\EditShare;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Opens one case file in the editor for the caller.
 *
 * The checks on the file (on the case, not restricted, writable on every case of
 * its document) are CaseFileChecks; the share and the editor link are EditShare.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class CaseFileEditorController extends Controller {

	/**
	 * The account that owns every OpenRegister object folder.
	 */
	public const STORE_USER = CaseFileChecks::STORE_USER;

	/**
	 * OpenRegister's sharing handler, named as a string: OpenRegister is an optional dependency.
	 */
	public const SHARING_HANDLER = EditShare::SHARING_HANDLER;

	/**
	 * The grant the sharing handler takes.
	 */
	public const SHARE_GRANT = EditShare::SHARE_GRANT;

	/**
	 * OpenRegister's verdict on a restricted file.
	 */
	public const RESTRICTION_GUARD = CaseFileChecks::RESTRICTION_GUARD;

	/**
	 * Read and update: enough to edit, not to delete, rename or reshare.
	 */
	public const EDIT_PERMISSIONS = EditShare::EDIT_PERMISSIONS;

	/**
	 * The office editor app, and the document types it edits in its own page.
	 */
	public const OFFICE_APP = EditShare::OFFICE_APP;

	public const OFFICE_MIME = EditShare::OFFICE_MIME;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request         Inbound request.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization.
	 * @param IUserSession             $userSession     The caller.
	 * @param CaseFileChecks           $fileChecks      Whether the file is on the case and the caller may edit it.
	 * @param EditShare                $editShare       Shares the file for editing and builds the editor link.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly CaseFileChecks $fileChecks,
		private readonly EditShare $editShare,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Make one case file editable for the caller and answer with the link that opens it.
	 *
	 * @param string $caseId The case the file is on.
	 * @param int    $fileId The Nextcloud file id.
	 *
	 * @return JSONResponse `{url}`, or why the file cannot be opened.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[NoAdminRequired]
	public function open(string $caseId, int $fileId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$caseId = trim($caseId);
		if ($caseId === '') {
			return new JSONResponse(['error' => 'A case id is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not change this case, so its files cannot be edited.'], Http::STATUS_FORBIDDEN);
		}

		$node = $this->fileChecks->caseFile(caseId: $caseId, fileId: $fileId);
		if ($node === null) {
			return new JSONResponse(['error' => 'This file is not on this case.'], Http::STATUS_NOT_FOUND);
		}

		$refusal = $this->fileChecks->fileRefusal(user: $user, fileId: $fileId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->editShare->share(user: $user, node: $node);
	}//end open()
}//end class
