<?php

/**
 * Places the intake obligations of one case off the request.
 *
 * A case a resident files from the portal is created inside OpenRegister's
 * anonymous app scope (portaliq writes as `app:portaliq` for its
 * organisation), where no listener can raise itself to the system scope: a
 * narrower scope always wins. So the obligation the form asked for cannot be
 * written while that request runs. The listener queues this job instead; it
 * reads the case and places what is still missing a minute or so later.
 * Placing is idempotent per entry.
 *
 * It runs with no user, inside the system scope IntakeObligations opens, and
 * NOT as the background service account: the case belongs to the portal's
 * organisation, and a named user outside it does not see the case at all.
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
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Obligations\IntakeObligationCase;
use OCA\Dossiq\Service\Obligations\IntakeObligations;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Override;

/**
 * Places the obligations a case was opened with, once, off the request.
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
 */
class IntakeObligationPlaceJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory         $time        The clock.
	 * @param IntakeObligations    $obligations Places the obligations.
	 * @param IntakeObligationCase $cases       Reads the case.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IntakeObligations $obligations,
		private readonly IntakeObligationCase $cases,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Place what the case still waits on.
	 *
	 * @param mixed $argument `{caseId}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
	 */
	#[Override]
	protected function run($argument): void {
		$caseId = '';
		if (is_array($argument) === true) {
			$caseId = trim((string)($argument['caseId'] ?? ''));
		}

		if ($caseId === '') {
			return;
		}

		$case = $this->cases->asSystem(operation: fn (): ?array => $this->cases->read(caseId: $caseId), fallback: null);
		if (is_array($case) === true) {
			$this->obligations->placeFor(case: $case);
		}
	}//end run()
}//end class
