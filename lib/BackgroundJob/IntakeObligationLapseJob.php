<?php

/**
 * Lapses the intake obligations whose due date has passed.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Obligations\IntakeObligations;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;

/**
 * Daily: marks a passed intake obligation expired and applies its kind's rule.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
 */
class IntakeObligationLapseJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory      $time        The clock.
	 * @param IntakeObligations $obligations Lapses the overdue entries.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IntakeObligations $obligations,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Lapse every overdue intake obligation.
	 *
	 * Runs with no user, inside the system scope IntakeObligations::lapse()
	 * opens, and not as the background service account: a case filed from the
	 * portal belongs to the portal's organisation, and a named user outside it
	 * does not see the case (seen live, cosign-waits-on-the-case T04).
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-refused-or-lapsed-intake-obligation-follows-its-kinds-rule
	 */
	#[Override]
	protected function run($argument): void {
		$this->obligations->lapse();
	}//end run()
}//end class
