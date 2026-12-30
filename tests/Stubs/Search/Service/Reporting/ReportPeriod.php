<?php

/**
 * Stub of OpenRegister's report engine, declaring only the public shape dossiq calls.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * A report period.
 */
class ReportPeriod {

	/**
	 * Constructor.
	 *
	 * @param string $from First day
	 * @param string $to   Last day
	 */
	public function __construct(public readonly string $from, public readonly string $to) {
	}//end __construct()
}//end class
