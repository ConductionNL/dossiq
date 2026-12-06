<?php

/**
 * A risk profile's next visits in the reader's language.
 *
 * Writes the rows of SupervisionNextVisits as board DqSupervisionPlan's
 * "Next inspection" cell reads them: "12 in November, 9 in December",
 * "41 in 2026, 77 in 2027", "18 in 2026, 188 in 2027 and 2028".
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

use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;

/**
 * Word the next visits of each risk profile row.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionNextVisitWords {

	/**
	 * Constructor.
	 *
	 * @param IL10N        $l10n  The reader's language.
	 * @param BillingWords $words Month names and lists in the reader's language.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly BillingWords $words,
	) {
	}//end __construct()

	/**
	 * The risk profile rows, each with its `nextInspections` line.
	 *
	 * @param list<array<string, mixed>> $rows The progress answer's `riskProfiles`.
	 *
	 * @return list<array<string, mixed>> The rows; `nextInspections` is '' where nothing comes up.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function addTo(array $rows): array {
		return array_map(
			fn (array $row): array => $row + ['nextInspections' => $this->line(visits: (array)($row['nextVisits'] ?? []))],
			$rows
		);
	}//end addTo()

	/**
	 * One profile's next visits as one line.
	 *
	 * @param array<int, mixed> $visits The rows of SupervisionNextVisits::of().
	 *
	 * @return string The line.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function line(array $visits): string {
		$parts = [];
		foreach ($visits as $visit) {
			if (is_array($visit) === false) {
				continue;
			}

			$parts[] = $this->l10n->t('%1$s in %2$s', [(int)($visit['count'] ?? 0), $this->whenOf(visit: $visit)]);
		}

		return implode(', ', $parts);
	}//end line()

	/**
	 * The month's name, or the years joined as a list.
	 *
	 * @param array<string, mixed> $visit One row.
	 *
	 * @return string When.
	 */
	private function whenOf(array $visit): string {
		if (isset($visit['month']) === true) {
			return $this->words->monthName(month: (string)$visit['month']);
		}

		return $this->words->listOf(names: array_map('strval', (array)($visit['years'] ?? [])));
	}//end whenOf()
}//end class
