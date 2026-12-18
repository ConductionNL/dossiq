<?php

/**
 * Dossiq QuarterParam.
 *
 * Reads the quarter a `YYYY-Qn` request parameter names.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Complaint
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use DateTimeImmutable;

/**
 * The quarter a request parameter names. A stateless reader: callers build it with `new` where they ask.
 *
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class QuarterParam {
	/**
	 * The quarter a `YYYY-Qn` parameter names, or the last full quarter before
	 * `$now` when the parameter is empty.
	 *
	 * @param string                 $param The parameter, e.g. `2026-Q3`, or ''.
	 * @param DateTimeImmutable|null $now   The moment the last full quarter is counted from; now when null.
	 *
	 * @return QuarterPeriod|null Null when the parameter is not `YYYY-Qn`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function period(string $param, ?DateTimeImmutable $now = null): ?QuarterPeriod {
		$param = trim($param);
		$now = ($now ?? new DateTimeImmutable());
		if ($param === '') {
			$current = new QuarterPeriod(year: (int)$now->format('Y'), quarter: intdiv(((int)$now->format('n') - 1), 3) + 1);

			return $current->previous();
		}

		if (preg_match('/^(\d{4})-Q([1-4])$/', $param, $match) !== 1) {
			return null;
		}

		return new QuarterPeriod(year: (int)$match[1], quarter: (int)$match[2]);
	}//end period()
}//end class
