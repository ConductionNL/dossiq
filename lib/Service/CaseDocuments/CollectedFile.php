<?php

/**
 * Dossiq CollectedFile
 *
 * One file to store on a case, with the provenance that says where it was found.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
 */


declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

/**
 * The name, bytes, MIME type and provenance of one collected file.
 *
 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
 */
final class CollectedFile {
	/**
	 * Constructor.
	 *
	 * @param string               $fileName   The file name.
	 * @param string               $content    The bytes.
	 * @param array<string, mixed> $provenance Where it was found.
	 * @param string               $mimeType   The MIME type the source gave, '' when none.
	 */
	public function __construct(
		public readonly string $fileName,
		public readonly string $content,
		public readonly array $provenance,
		public readonly string $mimeType = '',
	) {
	}//end __construct()
}//end class
