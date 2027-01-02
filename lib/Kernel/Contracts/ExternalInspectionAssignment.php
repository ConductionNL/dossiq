<?php

/**
 * One external inspection run to assign: the case, the checklist, the inspector and the request body.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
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

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * One external inspection run to assign: the case, the checklist, the inspector and the request body.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class ExternalInspectionAssignment {
	/**
	 * Constructor.
	 *
	 * @param string               $caseId       The case uuid
	 * @param string               $templateId   The template uuid, or the uuid of the older checklist it was folded from
	 * @param string               $inspectorRef The external inspector's portal subject reference
	 * @param array<string, mixed> $payload      The request body (`inspection`, `dueAt`)
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $templateId,
		public readonly string $inspectorRef,
		public readonly array $payload,
	) {
	}//end __construct()
}//end class
