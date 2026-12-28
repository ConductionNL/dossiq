<?php

/**
 * Dossiq DayRange.
 *
 * A first and a last day, both included, written Y-m-d.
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
 * A range of days, first and last included.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
final readonly class DayRange {

	/**
	 * Constructor.
	 *
	 * @param string $firstDay The first day, Y-m-d.
	 * @param string $lastDay  The last day, Y-m-d.
	 */
	public function __construct(
		public string $firstDay,
		public string $lastDay,
	) {
	}//end __construct()

	/**
	 * Whether a day (or a timestamp that starts with one) falls within the range; an empty value never does.
	 *
	 * @param string $day The day, or a timestamp starting with Y-m-d.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function contains(string $day): bool {
		$day = substr(trim($day), 0, 10);

		// Y-m-d strings order the same as the days they name.
		return ($day !== '' && $day >= $this->firstDay && $day <= $this->lastDay);
	}//end contains()
}//end class
