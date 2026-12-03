<?php

/**
 * Making a document on a case from its type's starting file.
 *
 * `GET` lists the document types of the case's case type that name a starting
 * file; `POST` copies one onto the case as a new document of that type, shares
 * that one file with the caller for editing, and answers with the link that
 * opens it in the instance's editor, as opening an existing case file does.
 *
 * Listing takes read access to the case; making a document takes the access
 * that changing the case takes.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Controller\Support\EditShare;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Service\CaseDocuments\StartingDocuments;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists and makes the starting documents of a case.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseStartingDocumentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request         The request.
	 * @param CaseAccessGuardInterface $caseAccessGuard Per-case authorization (fails closed).
	 * @param IUserSession             $userSession     The signed-in handler.
	 * @param StartingDocuments        $starting        The case type's starting documents.
	 * @param CaseFileChecks           $fileChecks      Finds the new file in the case's folder.
	 * @param EditShare                $editShare       Shares the file for editing and answers the editor link.
	 * @param LoggerInterface          $logger          Logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseAccessGuardInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly StartingDocuments $starting,
		private readonly CaseFileChecks $fileChecks,
		private readonly EditShare $editShare,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The document types this case can start a document from.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return JSONResponse `{documentTypes: [{id, name, description}]}`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $caseId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if (trim($caseId) === '' || $this->caseAccessGuard->hasCaseReadAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['documentTypes' => $this->starting->forCase(caseId: $caseId)]);
	}//end index()

	/**
	 * Make a document of this type on the case and answer with the link that opens it.
	 *
	 * @param string $caseId         The case uuid.
	 * @param string $documentTypeId The document type to start from.
	 *
	 * @return JSONResponse `{fileId, url}`, or why no document was made.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function create(string $caseId, string $documentTypeId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$caseId = trim($caseId);
		if ($caseId === '' || $this->caseAccessGuard->hasCaseMutationAccess(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'You may not change this case, so no document can be made on it.'], Http::STATUS_FORBIDDEN);
		}

		try {
			$fileId = $this->starting->file(caseId: $caseId, documentTypeId: trim($documentTypeId));
		} catch (Throwable $e) {
			$this->logger->warning(
				'CaseStartingDocumentController: the starting document could not be filed',
				['case' => $caseId, 'documentType' => $documentTypeId, 'error' => $e->getMessage()]
			);
			return new JSONResponse(['error' => 'The document could not be made on this case.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($fileId <= 0) {
			return new JSONResponse(['error' => 'This case type offers no starting document of that type.'], Http::STATUS_NOT_FOUND);
		}

		$node = $this->fileChecks->caseFile(caseId: $caseId, fileId: $fileId);
		if ($node === null) {
			return new JSONResponse(['error' => 'The document was made but could not be found on the case.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $this->editShare->share(user: $user, node: $node);
	}//end create()
}//end class
