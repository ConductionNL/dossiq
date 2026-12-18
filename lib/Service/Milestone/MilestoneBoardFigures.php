<?php

/**
 * Dossiq MilestoneBoardFigures.
 *
 * The figures of the Dashboard's "Milestone progress" widget (board DqDashboard,
 * "Mijlpaalvoortgang"; dossiq#5291): how many open cases wait at each
 * milestone, how many of those are past that milestone's deadline, the cases on
 * schedule and late, the on-time percentage, and the milestone where late cases
 * pile up. Pure: it counts the rows the stalled-case detector answers per case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Milestone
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
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Milestone;

/**
 * Counts open cases per milestone, on schedule against late.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */
class MilestoneBoardFigures {
	/**
	 * The figures over the milestones the open cases wait at.
	 *
	 * A row is what the case waits on: its first unreached milestone, with
	 * `daysOverdue` above zero once that milestone's deadline has passed. Bars
	 * keep the order the milestones first appear in, which is their order in
	 * the case type, so the funnel reads from the first milestone to the last.
	 *
	 * @param list<array<string, mixed>> $waiting One row per open case that waits at a milestone:
	 *                                            milestoneIdentifier, milestoneLabel, daysOverdue.
	 *
	 * @return array{cases: int, onSchedule: int, late: int, onTimePercent: int|null, milestones: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
	 */
	public function compute(array $waiting): array {
		$bars = [];
		$late = 0;
		foreach ($waiting as $row) {
			$key = (string)($row['milestoneIdentifier'] ?? '');
			if (isset($bars[$key]) === false) {
				$bars[$key] = ['identifier' => $key, 'label' => (string)($row['milestoneLabel'] ?? $key), 'count' => 0, 'late' => 0, 'pileUp' => false];
			}

			$bars[$key]['count']++;
			if ((int)($row['daysOverdue'] ?? 0) > 0) {
				$bars[$key]['late']++;
				$late++;
			}
		}

		$bars = self::markPileUp(bars: array_values($bars));
		$cases = count($waiting);

		return [
			'cases' => $cases,
			'onSchedule' => ($cases - $late),
			'late' => $late,
			'onTimePercent' => self::percentOf(part: ($cases - $late), whole: $cases),
			'milestones' => $bars,
		];
	}//end compute()

	/**
	 * Marks the milestone with the most late cases as the pile-up; none when no case is late.
	 *
	 * @param list<array<string, mixed>> $bars The bars.
	 *
	 * @return list<array<string, mixed>> The bars, one marked.
	 */
	private static function markPileUp(array $bars): array {
		$most = 0;
		$at = null;
		foreach ($bars as $index => $bar) {
			if ($bar['late'] > $most) {
				$most = $bar['late'];
				$at = $index;
			}
		}

		if ($at !== null) {
			$bars[$at]['pileUp'] = true;
		}

		return $bars;
	}//end markPileUp()

	/**
	 * A whole percentage, or null when there is nothing to divide.
	 *
	 * @param int $part  The part.
	 * @param int $whole The whole.
	 *
	 * @return int|null The percentage.
	 */
	private static function percentOf(int $part, int $whole): ?int {
		if ($whole === 0) {
			return null;
		}

		return (int)round(($part * 100) / $whole);
	}//end percentOf()
}//end class
