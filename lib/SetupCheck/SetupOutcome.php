<?php

/**
 * Dossiq setup checks: what a check reports, built in one place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category SetupCheck
 * @package  OCA\Dossiq\SetupCheck
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\SetupCheck;

use OCP\SetupCheck\SetupResult;

/**
 * What a setup check reports in the administration overview: all is well, or a warning.
 *
 * Nextcloud's `SetupResult` has a PRIVATE constructor and static named
 * constructors, so every check that answered it carried its own StaticAccess
 * suppression. The checks ask this instance instead, and the static calls live
 * here, behind the one suppression left. Each method hands its sentence
 * through unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `SetupResult`'s constructor is private:
 * its named constructors are the only way OCP offers to build one. This class
 * is the single place dossiq's setup checks call them.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class SetupOutcome {

	/**
	 * The check holds.
	 *
	 * @param string $description What the administrator reads.
	 *
	 * @return SetupResult The success result.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function success(string $description): SetupResult {
		return SetupResult::success(description: $description);
	}//end success()

	/**
	 * The check does not hold, and the administrator should act.
	 *
	 * @param string $description What the administrator reads.
	 *
	 * @return SetupResult The warning result.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function warning(string $description): SetupResult {
		return SetupResult::warning(description: $description);
	}//end warning()
}//end class
