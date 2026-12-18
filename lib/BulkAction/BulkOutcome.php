<?php

/**
 * Dossiq bulk-action support: the four outcomes of one case, built in one place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BulkAction
 * @package  OCA\Dossiq\BulkAction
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

namespace OCA\Dossiq\BulkAction;

use OCA\OpenRegister\BulkAction\BulkActionResult;

/**
 * What one case of a bulk job came to: applied, skipped, refused or failed.
 *
 * OpenRegister's `BulkActionResult` has a PRIVATE constructor and four static
 * named constructors, so every action that answered it carried its own
 * StaticAccess suppression. The actions ask this instance instead, and the one
 * static call per outcome lives here, behind the one suppression left.
 * Each method hands its argument through unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `BulkActionResult`'s constructor is
 * private: its four static named constructors are the only way to build one,
 * by OpenRegister's design. This class is the single place dossiq calls them.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class BulkOutcome {

	/**
	 * The case was changed, or would be on a dry run.
	 *
	 * @param string|null $reason What the change left undone, if anything.
	 *
	 * @return BulkActionResult The applied outcome.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function applied(?string $reason = null): BulkActionResult {
		return BulkActionResult::applied(reason: $reason);
	}//end applied()

	/**
	 * The case needed nothing, or could not be addressed.
	 *
	 * @param string $reason The code that says why.
	 *
	 * @return BulkActionResult The skipped outcome.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function skipped(string $reason): BulkActionResult {
		return BulkActionResult::skipped(reason: $reason);
	}//end skipped()

	/**
	 * A rule of the case refused the change.
	 *
	 * @param string $rule The rule's sentence.
	 *
	 * @return BulkActionResult The refused outcome.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function refused(string $rule): BulkActionResult {
		return BulkActionResult::refused(rule: $rule);
	}//end refused()

	/**
	 * The change broke off with an error.
	 *
	 * @param string $message The error.
	 *
	 * @return BulkActionResult The failed outcome.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function failed(string $message): BulkActionResult {
		return BulkActionResult::failed(message: $message);
	}//end failed()
}//end class
