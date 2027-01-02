<?php

/**
 * Contract of WorkingDayCalculator
 *
 * The working-day arithmetic that other components call, so they depend on
 * this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

use DateTimeImmutable;

/**
 * Contract of WorkingDayCalculator.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WorkingDaysInterface {

	/**
	 * Add a number of working days to a date; the start itself is never counted.
	 *
	 * @param DateTimeImmutable $start The starting date-time.
	 * @param int               $days  The number of working days to add.
	 *
	 * @return DateTimeImmutable The resulting date-time.
	 *
	 * @throws \RuntimeException When the calendar has no working day in a year.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function addWorkingDays(DateTimeImmutable $start, int $days): DateTimeImmutable;

	/**
	 * Count the working days in an inclusive date range.
	 *
	 * @param DateTimeImmutable $start The range start, counted itself.
	 * @param DateTimeImmutable $end   The range end, counted itself.
	 *
	 * @return int The number of working days, or zero when the end falls before the start.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function countWorkingDays(DateTimeImmutable $start, DateTimeImmutable $end): int;
}//end interface
