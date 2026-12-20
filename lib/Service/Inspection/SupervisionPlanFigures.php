<?php

/**
 * The totals of a supervision plan's period and hours.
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

/**
 * Sum a supervision plan's category rows into the board's figures.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */
class SupervisionPlanFigures {

	/**
	 * The counts of the period shown.
	 *
	 * @param list<array<string, mixed>> $shown The category rows of the period shown.
	 *
	 * @return array<string, mixed> `scheduled`, `breakdown`, `completed`, `cancelled`, `remaining` and `completion`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function periodTotals(array $shown): array {
		$scheduled = array_sum(array_column($shown, 'planned'));
		$completed = array_sum(array_column($shown, 'completed'));
		$cancelled = array_sum(array_column($shown, 'cancelled'));

		return [
			'scheduled'  => $scheduled,
			'breakdown'  => $this->breakdown(rows: $shown),
			'completed'  => $completed,
			'cancelled'  => $cancelled,
			'remaining'  => max(0, (int)$scheduled - (int)$completed - (int)$cancelled),
			'completion' => $this->percent(part: $completed, whole: $scheduled),
		];
	}//end periodTotals()

	/**
	 * The plan per category in one line, as the board's Scheduled card reads it ("40 hospitality · 60 construction").
	 *
	 * @param list<array<string, mixed>> $rows The category rows.
	 *
	 * @return string The line, '' without categories.
	 */
	private function breakdown(array $rows): string {
		$parts = [];
		foreach ($rows as $row) {
			$parts[] = $row['planned'].' '.mb_strtolower((string)$row['name']);
		}

		return implode(' · ', $parts);
	}//end breakdown()

	/**
	 * The plan's capacity against the year's demand.
	 *
	 * @param array<string, mixed>       $plan The plan.
	 * @param list<array<string, mixed>> $rows The year's category rows.
	 *
	 * @return array{capacityHours: float, demandHours: float, shortHours: float} The hours.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function hours(array $plan, array $rows): array {
		$capacity = (float)($plan['capacityHours'] ?? 0);
		$demand   = (float)array_sum(array_column($rows, 'demandHours'));

		return ['capacityHours' => $capacity, 'demandHours' => $demand, 'shortHours' => max(0.0, $demand - $capacity)];
	}//end hours()

	/**
	 * A whole percentage, 0 when there is nothing to divide by.
	 *
	 * @param int $part  The part.
	 * @param int $whole The whole.
	 *
	 * @return int The percentage.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function percent(int $part, int $whole): int {
		if ($whole <= 0) {
			return 0;
		}

		return (int)round(100 * $part / $whole);
	}//end percent()
}//end class
