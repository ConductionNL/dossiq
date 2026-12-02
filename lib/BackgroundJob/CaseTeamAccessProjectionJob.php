<?php
/**
 * Keeps the handling team rules on the case schema in step with the case types.
 *
 * A saved case type re-projects its handling teams onto the case schema's
 * access rules through CaseTeamAccessListener. OpenRegister withholds the
 * object lifecycle events while a system operation runs (an example-set
 * install, a package install), so a case type written that way never reached
 * the listener: the Zuiddrecht set gave woo-verzoek its team Woo en informatie
 * and the case's Toegang card still read Behandelaars. This sweep writes the
 * rules again; the projector writes only when they differ.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec openspec/changes/case-access-card-lists-team-and-group-grants/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Re-projects the handling team rules every quarter of an hour.
 *
 * @spec openspec/changes/case-access-card-lists-team-and-group-grants/tasks.md
 */
class CaseTeamAccessProjectionJob extends TimedJob {
	/**
	 * Seconds between runs.
	 *
	 * @var int
	 */
	public const INTERVAL = 900;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                     $time      The time factory.
	 * @param CaseTeamAccessProjectorInterface $projector Writes the rules onto the case schema.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly CaseTeamAccessProjectorInterface $projector,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
	}//end __construct()

	/**
	 * Write the handling team rules again when they differ from the case types.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-access-card-lists-team-and-group-grants/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The job list hands every job an argument; this one takes none.
	 */
	protected function run($argument): void {
		$this->projector->reapply();
	}//end run()
}//end class
