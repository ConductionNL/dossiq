<?php

/**
 * A visit rate in words' parts, for the supervision plan's frequency by risk.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

/**
 * Say a visit rate as every N months, every N years or yearly.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionVisitRate {

	/**
	 * A visit rate's words' parts: every N months, every N years, or yearly.
	 *
	 * @param float $visitsPerYear The visits per year.
	 *
	 * @return array<string, int|bool> One of `everyMonths`, `everyYears` or `yearly`; none for no visits.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function inWords(float $visitsPerYear): array {
		if ($visitsPerYear <= 0.0) {
			return [];
		}

		if (abs($visitsPerYear - 1.0) < 0.001) {
			return ['yearly' => true];
		}

		if ($visitsPerYear > 1.0) {
			return ['everyMonths' => max(1, (int)round(12.0 / $visitsPerYear))];
		}

		return ['everyYears' => max(2, (int)round(1.0 / $visitsPerYear))];
	}//end inWords()
}//end class
