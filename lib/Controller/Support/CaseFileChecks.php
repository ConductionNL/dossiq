<?php

/**
 * Dossiq CaseFileChecks
 *
 * Whether a file is on a case, and whether the caller may edit it.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\DocumentWriteGateInterface;
use OCA\Dossiq\Kernel\Contracts\FileDocumentLookupInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Finds a case file in the store and refuses one the caller may not read or write.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class CaseFileChecks {

	/**
	 * The account that owns every OpenRegister object folder.
	 */
	public const STORE_USER = 'openregister';

	/**
	 * OpenRegister's verdict on a restricted file.
	 */
	public const RESTRICTION_GUARD = 'OCA\\OpenRegister\\Files\\Service\\File\\FileRestrictionGuardInterface';

	/**
	 * Constructor.
	 *
	 * @param IRootFolder                 $rootFolder Resolves the file in the store.
	 * @param DocumentWriteGateInterface  $writeGate  The write rule of a document on several cases.
	 * @param FileDocumentLookupInterface $documents  Which document record names a file.
	 * @param ContainerInterface          $container  Resolves OpenRegister's restriction guard.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly DocumentWriteGateInterface $writeGate,
		private readonly FileDocumentLookupInterface $documents,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The file in the store, or null when it is not in the case's own folder.
	 *
	 * The store keeps an object's files in a folder named after the object's
	 * uuid under its register's folder, so a file is on the case when that
	 * folder is one of its ancestors.
	 *
	 * @param string $caseId The case.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function caseFile(string $caseId, int $fileId): ?File {
		if ($fileId <= 0) {
			return null;
		}

		try {
			$node = $this->rootFolder->getUserFolder(self::STORE_USER)->getFirstNodeById($fileId);
		} catch (Throwable $e) {
			return null;
		}

		if ($node instanceof File === false || str_contains($node->getPath(), '/' . $caseId . '/') === false) {
			return null;
		}

		return $node;
	}//end caseFile()

	/**
	 * Refuse a file the caller may not read (a restriction) or write (another case of its document).
	 *
	 * @param IUser $user   The caller.
	 * @param int   $fileId The file id.
	 *
	 * @return JSONResponse|null The refusal, or null when the file may be edited.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function fileRefusal(IUser $user, int $fileId): ?JSONResponse {
		$refusal = $this->readRefusal(fileId: $fileId);
		if ($refusal !== null) {
			return $refusal;
		}

		$documentId = $this->documents->recordIdOfFile(fileId: $fileId);
		if ($documentId === '') {
			return null;
		}

		return $this->writeGate->refusedWrite(user: $user, documentId: $documentId);
	}//end fileRefusal()

	/**
	 * Refuse a file the caller may not read: a restriction they are not a reader of.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse|null The refusal, or null when the file may be read.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function readRefusal(int $fileId): ?JSONResponse {
		try {
			$guard = $this->container->get(self::RESTRICTION_GUARD);
		} catch (Throwable $e) {
			return new JSONResponse(['error' => 'OpenRegister is not available.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		if ($guard->mayRead($fileId) !== true) {
			return new JSONResponse(['error' => 'This file is restricted, and you are not one of its readers.'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end readRefusal()
}//end class
