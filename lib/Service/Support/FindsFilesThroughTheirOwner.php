<?php

/**
 * Dossiq FindsFilesThroughTheirOwner trait
 *
 * `IRootFolder::getFirstNodeById()` only sees the mounts already set up in
 * the request, and falls back to the CURRENT user's mounts. A case's files
 * belong to the OpenRegister user, so the first one asked for in a request
 * came back null; the ones after it were found only because that fallback
 * had set the owner's mount up by then (live, NC 34: three files uploaded,
 * two in the case ZIP). A file the root cannot see is therefore looked up
 * in the folder of the user who owns its mount, as the mount cache names.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\IRootFolder;

/**
 * One file by its Nextcloud id: from the root, else through its owner's folder.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */
trait FindsFilesThroughTheirOwner {

	/**
	 * The file with this id, or null when neither the root nor its owner's folder knows it.
	 *
	 * @param IRootFolder|null     $rootFolder The root folder, or null when it is unavailable.
	 * @param IUserMountCache|null $mountCache Names the owner of a file the root cannot see yet.
	 * @param int                  $fileId     The Nextcloud file id, 0 when there is none.
	 *
	 * @return File|null The file.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	protected function ownedFileById(?IRootFolder $rootFolder, ?IUserMountCache $mountCache, int $fileId): ?File {
		if ($fileId <= 0 || $rootFolder === null) {
			return null;
		}

		$node = $rootFolder->getFirstNodeById($fileId);
		if ($node instanceof File === true) {
			return $node;
		}

		if ($mountCache === null) {
			return null;
		}

		foreach ($mountCache->getMountsForFileId($fileId) as $mount) {
			$owned = $rootFolder->getUserFolder($mount->getUser()->getUID())->getFirstNodeById($fileId);
			if ($owned instanceof File === true) {
				return $owned;
			}
		}

		return null;
	}//end ownedFileById()
}//end trait
