<?php

/**
 * The case a WOO decision is raised on: its id, its register, the composed record and the line it is named by.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

/**
 * The case a WOO decision is raised on: its id, its register and the composed record.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class DisclosureDecisionSubject {
	/**
	 * Constructor.
	 *
	 * @param string $caseId The case UUID
	 * @param string $register The register the case lives in
	 * @param array<string, mixed> $record The composed case title and assessment tally
	 * @param string $label The line a resident reads under the decision's title
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $register,
		public readonly array $record,
		public readonly string $label = '',
	) {
	}//end __construct()
}//end class
