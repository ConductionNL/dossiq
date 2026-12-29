<?php

/**
 * Dossiq LeadTimeClock
 *
 * One clock to bind on a case: which case, which kind, how many days from
 * which start, counted how, and what else to write on the instance.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\Term\WorkingDayRoll;

/**
 * The clock CaseTermsService::bindLeadTime() binds.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class LeadTimeClock {
	/**
	 * Constructor.
	 *
	 * @param string               $caseId The case UUID.
	 * @param string               $kind   The kind this clock carries.
	 * @param int                  $days   The declared lead time in days, 0 when undeclared.
	 * @param DateTimeImmutable    $start  When it starts.
	 * @param array<string, mixed> $extra  Extra fields to write on the instance.
	 * @param string               $mode   Which days it counts: `calendarDays` (the default, what a
	 *                                     phase term and a remedy declare) or `workingDays` (the
	 *                                     planned end and the internal target).
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $kind,
		public readonly int $days,
		public readonly DateTimeImmutable $start,
		public readonly array $extra = [],
		public readonly string $mode = WorkingDayRoll::MODE_CALENDAR_DAYS,
	) {
	}//end __construct()
}//end class
