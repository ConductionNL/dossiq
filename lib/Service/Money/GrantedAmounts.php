<?php

/**
 * The amount a grant's decisions grant its executions.
 *
 * An execution names the decision it carries out; an application with one
 * decision grants every execution that decision's amount.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

/**
 * Read the granted amount of an execution, or of all of an application's executions.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
final class GrantedAmounts {

	/**
	 * The amount an execution's decision grants: its own decision's, else the application's only one.
	 *
	 * @param array<string, mixed> $execution The execution.
	 * @param array<string, float> $granted   The application's granted amounts by decision id.
	 *
	 * @return float|null The amount, or null when no decision names one.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	public function ofExecution(array $execution, array $granted): ?float {
		$amount = ($granted[(string)($execution['subsidyDecision'] ?? '')] ?? null);
		if ($amount === null && count($granted) === 1) {
			$amount = array_values($granted)[0];
		}

		return $amount;
	}//end ofExecution()

	/**
	 * A running sum with the amounts granted to the executions added; null while none is granted anything.
	 *
	 * @param float|null                 $sum        The sum so far, or null.
	 * @param list<array<string, mixed>> $executions The executions.
	 * @param array<string, float>       $granted    Their application's granted amounts by decision id.
	 *
	 * @return float|null The sum, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
	 */
	public function add(?float $sum, array $executions, array $granted): ?float {
		foreach ($executions as $execution) {
			$amount = $this->ofExecution(execution: $execution, granted: $granted);
			if ($amount !== null) {
				$sum = ($sum ?? 0.0) + $amount;
			}
		}

		return $sum;
	}//end add()
}//end class
