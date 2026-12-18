<?php

/**
 * Dossiq case folder names
 *
 * The names of the files in a case's folder, read in one folder listing: what
 * a new file of the same name would land on.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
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

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Service\SettingsService;

/**
 * The file names in a case's folder.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseFolderNames {

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService OpenRegister's file service and the configured register.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * The names of the files in a case's folder.
	 *
	 * NULL MEANS "COULD NOT TELL", NOT "NONE": OpenRegister's file service is
	 * absent, and a caller that numbers a new file to keep it from replacing
	 * one falls back to another source. A folder that cannot be read throws,
	 * as the dossier read it replaces did.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array<int, string>|null The file names, [] when the case has no folder yet, null without OpenRegister's file service.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function namesOf(string $caseId): ?array {
		$fileService = $this->settingsService->getFileService();
		if ($fileService === null || method_exists($fileService, 'getObjectFolder') === false) {
			return null;
		}

		$folder = $fileService->getObjectFolder(objectEntity: $caseId, registerId: $this->settingsService->getConfigValue('register'));
		$names = [];
		foreach (($folder?->getDirectoryListing() ?? []) as $node) {
			$names[] = $node->getName();
		}

		return $names;
	}//end namesOf()
}//end class
