<?php

/**
 * The portal theme a case type files its cases under.
 *
 * A case type names it in `portalTheme`; a type that issues a permit already
 * names one in `issuesPermit.theme`, which counts when `portalTheme` is empty.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * Reads a case type's portal theme.
 *
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
 */
class CaseTypeTheme {
	/**
	 * A case type's portal theme: its `portalTheme`, else the theme of the permit it issues, or null.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
	 */
	public function themeOf(array $caseType): ?string {
		$candidates = [($caseType[PortalThemes::FIELD] ?? null)];
		$issues = ($caseType['issuesPermit'] ?? null);
		if (is_array($issues) === true) {
			$candidates[] = ($issues['theme'] ?? null);
		}

		foreach ($candidates as $theme) {
			if (is_string($theme) === true && trim($theme) !== '') {
				return trim($theme);
			}
		}

		return null;
	}//end themeOf()
}//end class
