<?php

/**
 * Where a supervision plan ends at the pace so far.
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

use DateTimeImmutable;

/**
 * Project a plan's year-end from the inspections completed so far.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionPlanForecast {

	/**
	 * Where the plan ends at the pace so far, for the board's forecast notice under the quarter tiles.
	 *
	 * Only a plan of the running year that falls short has a forecast, as the board draws the notice
	 * only then. The pace is the inspections completed per month gone by; the projection is that pace
	 * over the twelve months. The row carries `offTrack` and the inspections a month still needed
	 * (`neededPerMonth`, from this month to December).
	 *
	 * @param int                    $target    The inspections in the plan.
	 * @param int                    $completed The inspections completed.
	 * @param int                    $year      The plan's year.
	 * @param DateTimeImmutable|null $today     The day; now when null.
	 *
	 * @return list<array<string, mixed>> One row, or none on track, outside the plan's year or without a target.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function project(int $target, int $completed, int $year, ?DateTimeImmutable $today): array {
		$today = ($today ?? new DateTimeImmutable());
		if ($target <= 0 || $year !== (int)$today->format('Y')) {
			return [];
		}

		$monthsGone = max(1, ((int)$today->format('n') - 1));
		$pace       = round($completed / $monthsGone, 1);
		$projected  = min($target, (int)round((float)$completed / (float)$monthsGone * 12.0));
		if ($projected >= $target) {
			return [];
		}

		$monthsLeft = (13 - (int)$today->format('n'));
		$needed     = (int)ceil(max(0, $target - $completed) / $monthsLeft);

		return [['pace' => $pace, 'projected' => $projected, 'target' => $target, 'offTrack' => true, 'neededPerMonth' => $needed]];
	}//end project()
}//end class
