<?php

/**
 * What to move when a supervision plan asks more hours than it has.
 *
 * Board DqSupervisionPlan proposes, under the frequency by risk, to move
 * low-risk inspections to the first quarter of the next year until the rest
 * of the plan fits the capacity, so every high-risk object keeps its
 * frequency. This class works that number out from the plan's own categories
 * and writes nothing: the proposal is shown, not taken.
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
 * Propose how many low-risk inspections to move to next year so the plan fits its capacity.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionCapacitySuggestion {

	/**
	 * The risk profile whose inspections may move.
	 */
	private const MOVABLE_PROFILE = 'low';

	/**
	 * The proposal, as a list of at most one row: none while the plan fits, or while moving every
	 * low-risk inspection would still not make it fit.
	 *
	 * @param list<array<string, mixed>> $categories The plan's categories with `riskFrequency` and `hoursPerInspection`.
	 * @param float                      $capacity   The plan's capacity in hours.
	 * @param float                      $demand     The hours the risk frequency asks.
	 * @param int                        $year       The plan's year.
	 *
	 * @return list<array{move: int, toYear: int, capacityHours: float, shortHours: float}> The proposal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function suggest(array $categories, float $capacity, float $demand, int $year): array {
		$short = ($demand - $capacity);
		if ($short <= 0.0 || $capacity <= 0.0) {
			return [];
		}

		$move    = 0;
		$covered = 0.0;
		foreach ($this->movable(categories: $categories) as [$visits, $hours]) {
			$take     = min($visits, (int)ceil(($short - $covered) / $hours));
			$move    += $take;
			$covered += ((float)$take * $hours);
			if ($covered >= $short) {
				return [['move' => $move, 'toYear' => ($year + 1), 'capacityHours' => $capacity, 'shortHours' => $short]];
			}
		}

		return [];
	}//end suggest()

	/**
	 * Per category with low-risk visits: how many there are and the hours one takes, the
	 * longest first, so the fewest inspections move.
	 *
	 * @param list<array<string, mixed>> $categories The plan's categories.
	 *
	 * @return list<array{0: int, 1: float}> Visits and hours per inspection.
	 */
	private function movable(array $categories): array {
		$movable = [];
		foreach ($categories as $category) {
			$hours  = (float)($category['hoursPerInspection'] ?? 0);
			$visits = $this->lowRiskVisits(category: $category);
			if ($hours > 0.0 && $visits > 0) {
				$movable[] = [$visits, $hours];
			}
		}

		usort($movable, static fn (array $left, array $right): int => ($right[1] <=> $left[1]));

		return $movable;
	}//end movable()

	/**
	 * The low-risk visits a category plans in a year.
	 *
	 * @param array<string, mixed> $category The category.
	 *
	 * @return int The visits.
	 */
	private function lowRiskVisits(array $category): int {
		$visits = 0;
		foreach ((array)($category['riskFrequency'] ?? []) as $row) {
			if (is_array($row) === true && ($row['profile'] ?? '') === self::MOVABLE_PROFILE) {
				$visits += (int)ceil((float)max(0, (int)($row['objects'] ?? 0)) * max(0.0, (float)($row['visitsPerYear'] ?? 0)));
			}
		}

		return $visits;
	}//end lowRiskVisits()
}//end class
