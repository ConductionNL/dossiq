<?php

/**
 * CaseFolderNames: the file names in a case's folder.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\CaseFolderNames;
use OCA\Dossiq\Service\SettingsService;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The names a new file in a case's folder could land on.
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\CaseFolderNames::class)]
class CaseFolderNamesTest extends TestCase {
	/**
	 * The names over a file service that answers this folder.
	 *
	 * @param Folder|null $folder         The case's folder, null when it has none.
	 * @param bool        $hasFileService Whether OpenRegister's file service is there.
	 *
	 * @return CaseFolderNames The names.
	 */
	private function names(?Folder $folder, bool $hasFileService = true): CaseFolderNames {
		$fileService = null;
		if ($hasFileService === true) {
			$fileService = new class ($folder) {
				/**
				 * Constructor.
				 *
				 * @param Folder|null $folder The folder it answers.
				 */
				public function __construct(private readonly ?Folder $folder) {
				}

				/**
				 * The object's folder.
				 *
				 * @param string          $objectEntity The object.
				 * @param int|string|null $registerId   The register.
				 *
				 * @return Folder|null The folder.
				 */
				public function getObjectFolder(string $objectEntity, int|string|null $registerId = null): ?Folder {
					return $this->folder;
				}
			};
		}

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getFileService')->willReturn($fileService);
		$settings->method('getConfigValue')->willReturn('dossiq');

		return new CaseFolderNames(settingsService: $settings);
	}//end names()

	/**
	 * The folder's file names, as listed.
	 *
	 * @return void
	 */
	public function testTheNamesAreTheFolderListing(): void {
		$nodes = [];
		foreach (['Note MVZ-2026-4021.docx', 'Brief.pdf'] as $name) {
			$node = $this->createMock(originalClassName: File::class);
			$node->method('getName')->willReturn($name);
			$nodes[] = $node;
		}

		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getDirectoryListing')->willReturn($nodes);

		$this->assertSame(expected: ['Note MVZ-2026-4021.docx', 'Brief.pdf'], actual: $this->names(folder: $folder)->namesOf(caseId: 'case-1'));
	}//end testTheNamesAreTheFolderListing()

	/**
	 * A case without a folder holds no names; without the file service nobody can tell.
	 *
	 * @return void
	 */
	public function testNoFolderIsEmptyAndNoFileServiceIsUnknown(): void {
		$this->assertSame(expected: [], actual: $this->names(folder: null)->namesOf(caseId: 'case-1'));
		$this->assertNull(actual: $this->names(folder: null, hasFileService: false)->namesOf(caseId: 'case-1'));
	}//end testNoFolderIsEmptyAndNoFileServiceIsUnknown()
}//end class
