<?php

/**
 * A supervision plan narrowed to one quarter, for the board's Jaar | Kwartaal choice.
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
 * Keep a quarter's inspections, and make each category's plan the inspections scheduled in it.
 *
 * A category stores one number for the whole year, so a quarter's plan is read off the
 * inspections: those whose `scheduledAt` falls in the quarter. One without a date belongs
 * to no quarter.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionPlanQuarter {

	/**
	 * The categories and inspections of the period: all of them for the year, one quarter's for `quarter`.
	 *
	 * @param list<array<string, mixed>> $categories  The categories.
	 * @param list<array<string, mixed>> $inspections The inspections, each naming its category in `planCategory`.
	 * @param string                     $period      SupervisionPlanProgress::QUARTER, or anything else for the year.
	 * @param int                        $quarter     The quarter, 1 to 4.
	 *
	 * @return array{period: string, categories: list<array<string, mixed>>, inspections: list<array<string, mixed>>}
	 *         The period read (`quarter` or `year`); for a quarter the categories with `planned` set to their
	 *         inspections in it, and those inspections; for the year both unchanged.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function narrow(array $categories, array $inspections, string $period, int $quarter): array {
		if ($period !== SupervisionPlanProgress::QUARTER) {
			return ['period' => SupervisionPlanProgress::YEAR, 'categories' => $categories, 'inspections' => $inspections];
		}

		$kept    = [];
		$counted = [];
		foreach ($inspections as $inspection) {
			if (self::quarterOf(date: (string)($inspection['scheduledAt'] ?? '')) !== $quarter) {
				continue;
			}

			$kept[] = $inspection;
			$category = (string)($inspection['planCategory'] ?? '');
			$counted[$category] = (($counted[$category] ?? 0) + 1);
		}

		$progress = new SupervisionPlanProgress();
		foreach ($categories as $index => $category) {
			$categories[$index]['planned'] = ($counted[$progress->idOf(record: $category)] ?? 0);
		}

		return ['period' => SupervisionPlanProgress::QUARTER, 'categories' => $categories, 'inspections' => $kept];
	}//end narrow()

	/**
	 * The quarter (1 to 4) of an ISO date, null when it is not one.
	 *
	 * @param string $date The date.
	 *
	 * @return int|null The quarter.
	 */
	private static function quarterOf(string $date): ?int {
		if (preg_match('/^\d{4}-(\d{2})/', $date, $match) !== 1) {
			return null;
		}

		$month = (int)$match[1];
		if ($month < 1 || $month > 12) {
			return null;
		}

		return intdiv($month - 1, 3) + 1;
	}//end quarterOf()
}//end class
