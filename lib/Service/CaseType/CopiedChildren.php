<?php

/**
 * Dossiq CopiedChildren
 *
 * A freshly created case type and the maps from the old status and template ids to the copies.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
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
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

/**
 * A freshly created case type and the maps from the old status and template ids to the copies.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
final class CopiedChildren {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>  $caseType    The freshly created case type.
	 * @param array<string, string> $statusMap   Old status id => new status id.
	 * @param array<string, string> $templateMap Old template id => new template id.
	 */
	public function __construct(
		public readonly array $caseType,
		public readonly array $statusMap,
		public readonly array $templateMap,
	) {
	}//end __construct()
}//end class
