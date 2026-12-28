<?php

/**
 * Dossiq EndedRoleAssignments.
 *
 * The roles whose assignment ended on a given day or within a range of days, so
 * the daily sweep can hand their open escalations to whoever holds the role now.
 * Pure: no I/O.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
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
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

/**
 * Picks the roles whose assignment's last day was a given day, or fell within a range of days.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class EndedRoleAssignments {

	/**
	 * The roles of the assignments whose `validUntil` is the given day, each once.
	 *
	 * @param list<array<string, mixed>> $assignments The role assignments.
	 * @param string                     $day         The day, Y-m-d.
	 *
	 * @return list<string> The role ids, in the order first seen.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function rolesEndedOn(array $assignments, string $day): array {
		return $this->rolesEndedBetween(assignments: $assignments, firstDay: $day, lastDay: $day);
	}//end rolesEndedOn()

	/**
	 * The roles of the assignments whose `validUntil` falls on or between two days, each once.
	 *
	 * A sweep that missed some nights asks for the whole range it has not covered yet.
	 *
	 * @param list<array<string, mixed>> $assignments The role assignments.
	 * @param string                     $firstDay    The first day of the range, Y-m-d.
	 * @param string                     $lastDay     The last day of the range, Y-m-d.
	 *
	 * @return list<string> The role ids, in the order first seen.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function rolesEndedBetween(array $assignments, string $firstDay, string $lastDay): array {
		$roles = [];
		foreach ($assignments as $assignment) {
			$roleId = trim((string)($assignment['roleId'] ?? ''));
			$until  = substr(trim((string)($assignment['validUntil'] ?? '')), 0, 10);
			// Y-m-d strings order the same as the days they name.
			if ($roleId !== '' && $until !== '' && $until >= $firstDay && $until <= $lastDay) {
				$roles[$roleId] = true;
			}
		}

		return array_keys($roles);
	}//end rolesEndedBetween()
}//end class
