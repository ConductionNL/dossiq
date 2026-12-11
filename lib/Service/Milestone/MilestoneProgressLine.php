<?php

/**
 * Dossiq milestone progress line.
 *
 * The compact counter a case row shows (board DqZaken, "Mijlpalen op de rij"):
 * "reached/total" and the name of the last milestone reached, only a check
 * mark once every milestone is reached, and nothing when the case type has no
 * milestones or none is reached yet.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Milestone
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Milestone;

/**
 * Turns a case's milestone progress into the line its row shows.
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */
final class MilestoneProgressLine {

	/**
	 * The line for one case's progress.
	 *
	 * @param array<string, mixed> $progress The progress MilestoneService answers
	 *                                       (milestones in definition order, reached, total).
	 *
	 * @return string "2/6 Documents complete", "6/6 ✓", or the empty string.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function lineFor(array $progress): string {
		$total = (int) ($progress['total'] ?? 0);
		$reached = (int) ($progress['reached'] ?? 0);
		if ($total <= 0 || $reached <= 0) {
			return '';
		}

		if ($reached >= $total) {
			return $total . '/' . $total . ' ✓';
		}

		$last = $this->lastReachedLabel(milestones: (array) ($progress['milestones'] ?? []));

		return trim($reached . '/' . $total . ' ' . $last);
	}//end lineFor()

	/**
	 * The label of the last milestone reached, in definition order.
	 *
	 * @param array<int, mixed> $milestones The milestone rows.
	 *
	 * @return string The label, or the empty string.
	 */
	private function lastReachedLabel(array $milestones): string {
		$label = '';
		foreach ($milestones as $milestone) {
			if (is_array($milestone) === true && ($milestone['reached'] ?? false) === true) {
				$label = (string) ($milestone['label'] ?? '');
			}
		}

		return $label;
	}//end lastReachedLabel()
}//end class
