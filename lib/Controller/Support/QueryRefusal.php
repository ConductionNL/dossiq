<?php

/**
 * Dossiq QueryRefusal
 *
 * Answers a malformed report query with the first check it fails.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T02
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The 400 a report query earns for the first check it fails, or none.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T02
 */
final class QueryRefusal {

	/**
	 * The refusal for the first failed check, or null when every check reads.
	 *
	 * @param array<string, bool> $checks Each check's message, and whether the query passes it, in order.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T02
	 */
	public function firstFailed(array $checks): ?JSONResponse {
		foreach ($checks as $message => $reads) {
			if ($reads === false) {
				return new JSONResponse(['message' => (string)$message], Http::STATUS_BAD_REQUEST);
			}
		}

		return null;
	}//end firstFailed()
}//end class
