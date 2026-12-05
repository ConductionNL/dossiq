<?php

/**
 * Reading a saved mail file on a case as the message it is.
 *
 * `.eml` and `.msg` land on cases all the time, forwarded by a handler or
 * dropped from a mailbox, and until now a case held them as opaque
 * attachments: a `.msg` cannot be read without Outlook, and a `.eml` reads as
 * headers to anyone who opens it.
 *
 * THE FILE IS RESOLVED AS THE CALLER, not as an admin. `getUserFolder($uid)`
 * plus `getFirstNodeById()` answers null for a node this caller cannot reach,
 * which is the same guard `ScanVerdictController` uses and for the same
 * reason: a 404 rather than a verdict on an unreachable id, so the endpoint
 * is not an existence oracle for the instance's file ids.
 *
 * THE CASE GUARD IS MUTATION, not read. Reading a file as a message WRITES a
 * message onto the case, so it refuses what a change to the case would refuse
 * rather than what reading it would.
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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SavedMailImportInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Reads one saved mail file on a case as a message.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class SavedMailController extends Controller {

	/**
	 * How many bytes of one saved message this endpoint will read.
	 *
	 * A saved mail file with a video attached is still a mail file, and
	 * reading twenty megabytes into a string to find a subject line is a way
	 * to take the instance down from a row action. The cap is generous for a
	 * message and firm about the shape of the failure.
	 */
	private const MAX_BYTES = 20971520;

	/**
	 * Constructor.
	 *
	 * @param IRequest        $request         Inbound request.
	 * @param SavedMailImportInterface $import          Hands the bytes to integriq's reader.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization.
	 * @param SavedMailFiles  $files           The file as the caller reaches it, and its bytes.
	 * @param IUserSession    $userSession     The caller.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		IRequest $request,
		private readonly SavedMailImportInterface $import,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly SavedMailFiles $files,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Read one file on a case as a message.
	 *
	 * @param string $caseId The case the file is on.
	 * @param int    $fileId The Nextcloud file id.
	 *
	 * @return JSONResponse What was read, or why it could not be.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[NoAdminRequired]
	public function read(string $caseId, int $fileId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->readRefusal(caseId: $caseId, user: $user);
		if ($refusal !== null) {
			return $refusal;
		}

		$node = $this->files->nodeFor(uid: $user->getUID(), fileId: $fileId);
		if ($node === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		$read = new SavedMailRead();
		$read->caseId = $caseId;
		$read->fileId = $fileId;
		$read->node = $node;
		return $this->importFile(read: $read);
	}//end read()

	/**
	 * Refuse a read without a case (400) or on a case the caller may not change (403).
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The caller.
	 *
	 * @return JSONResponse|null The refusal, or null when the file may be read onto the case.
	 */
	private function readRefusal(string $caseId, IUser $user): ?JSONResponse {
		if (trim($caseId) === '') {
			return new JSONResponse(['error' => 'A case id is required'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->caseAccessGuard->allowsHandle(caseId: trim($caseId), user: $user) === false) {
			return new JSONResponse(['error' => 'Not authorized'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end readRefusal()

	/**
	 * Read the file and import it as a message on the case.
	 *
	 * 200 for a KEPT outcome as well as an IMPORTED one, because both are
	 * real answers to what the handler asked. A 500 for "integriq is not
	 * installed" would be this app reporting its own failure rather than
	 * the file's, and the sentence is what the handler needs either way.
	 *
	 * @param SavedMailRead $read The case and the file.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function importFile(SavedMailRead $read): JSONResponse {
		if ($read->node->getSize() > self::MAX_BYTES) {
			return new JSONResponse(
				[
					'outcome' => SavedMailImportInterface::OUTCOME_KEPT,
					'reason' => 'This file is too large to read as a message. It is unchanged on this case.',
				]
			);
		}

		$raw = $this->files->contentOf(node: $read->node, caseId: $read->caseId, fileId: $read->fileId);
		if ($raw === null) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(
			$this->import->import(
				caseId: trim($read->caseId),
				fileName: $read->node->getName(),
				raw: $raw
			)
		);
	}//end importFile()
}//end class
