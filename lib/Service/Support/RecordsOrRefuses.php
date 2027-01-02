<?php

/**
 * Dossiq support: run a register write and refuse when it did not record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Support
 * @package  OCA\Dossiq\Service\Support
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

namespace OCA\Dossiq\Service\Support;

use OCA\Dossiq\Exception\RefusedException;
use Throwable;

/**
 * The write every store makes: the record comes back, or the caller gets a refusal.
 */
trait RecordsOrRefuses {

	/**
	 * Run a write; a failure or an empty answer becomes the refusal the caller names.
	 *
	 * @param callable(): (array<string, mixed>|null)  $write   Runs the write, answers the stored row or null.
	 * @param callable(Throwable|null): RefusedException $refusal Builds the refusal from the failure, or null.
	 *
	 * @return array<string, mixed> The stored row.
	 *
	 * @throws RefusedException When the write failed or answered nothing.
	 */
	private function recorded(callable $write, callable $refusal): array {
		try {
			$saved = $write();
		} catch (Throwable $e) {
			throw $refusal($e);
		}

		if ($saved === null) {
			throw $refusal(null);
		}

		return $saved;
	}//end recorded()
}//end trait
