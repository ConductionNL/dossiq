<?php

/**
 * Dossiq case access denial.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec exclude shared plumbing of several controller classes, covered by their own specs
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The one 403 a controller answers a caller who may not act on a case, each with its own sentence.
 *
 * @spec exclude shared plumbing of several controller classes, covered by their own specs
 */
trait DeniesCaseAccess {

	/**
	 * The 403 for a caller who may not act on this case.
	 *
	 * @param string $message What the caller may not do, as a sentence.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function caseAccessDenied(string $message): JSONResponse {
		return new JSONResponse(
			['message' => $message, 'error' => 'case-access-denied'],
			Http::STATUS_FORBIDDEN,
		);
	}//end caseAccessDenied()
}//end trait
