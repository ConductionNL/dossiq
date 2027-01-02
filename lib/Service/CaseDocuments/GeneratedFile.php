<?php

/**
 * Dossiq GeneratedFile
 *
 * One generated file Filinq stored, with its title, type and what the request passed through.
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
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

/**
 * One generated file Filinq stored, with its title, type and what the request passed through.
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */
final class GeneratedFile {
	/**
	 * Constructor.
	 *
	 * @param int                  $fileId   The file Filinq stored.
	 * @param string               $title    The document's title.
	 * @param string               $mime     The file's type.
	 * @param array<string, mixed> $metadata What the request passed through.
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $title,
		public readonly string $mime,
		public readonly array $metadata,
	) {
	}//end __construct()
}//end class
