<?php

/**
 * Dossiq CountingMode.
 *
 * The words a term counts its days in, apart from the calendar that does the counting.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

/**
 * The two modes a term can count in.
 *
 * A caller that only names the mode, and never reads the calendar, depends on this
 * class and not on {@see WorkingDayRoll}.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class CountingMode {

	/**
	 * Calendar days: the default, because an Awb beslistermijn counts them.
	 */
	public const CALENDAR_DAYS = 'calendarDays';

	/**
	 * Working days: a service norm, an internal handling term or a KCC callback counts
	 * the days the organisation actually works.
	 */
	public const WORKING_DAYS = 'workingDays';
}//end class
