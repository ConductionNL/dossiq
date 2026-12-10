<?php

/**
 * Dossiq MilestoneBoard.
 *
 * The Dashboard's "Milestone progress" widget (board DqDashboard,
 * "Mijlpaalvoortgang"; dossiq#5291): the open cases the reader may read, each
 * at the milestone it waits on, counted per milestone and as on schedule
 * against late. What a case waits on and whether that milestone is late is the
 * stalled-case detector's answer, so the widget and the daily bottleneck job
 * agree on it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Milestone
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
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Milestone;

use OCA\Dossiq\Kernel\Contracts\MilestoneBoardInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Override;

/**
 * The milestone figures over the reader's open cases.
 *
 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
 */
class MilestoneBoard implements MilestoneBoardInterface {
	use SearchesObjects;

	/**
	 * At most this many open cases are read, as the stalled-case report reads them.
	 */
	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param SettingsService       $settingsService The app settings, for the object service and the case schema.
	 * @param StalledCaseDetector   $detector        Answers what an open case waits on and whether it is late.
	 * @param MilestoneBoardFigures $figures         Counts the answers.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly StalledCaseDetector $detector,
		private readonly MilestoneBoardFigures $figures = new MilestoneBoardFigures(),
	) {
	}//end __construct()

	/**
	 * The milestone figures over the open cases the reader may read.
	 *
	 * A case of a case type without milestones waits at none and is not
	 * counted, so an instance without milestone definitions answers zero cases
	 * and no milestones, which the widget shows as its empty state.
	 *
	 * @return array<string, mixed> `cases`, `onSchedule`, `late`, `onTimePercent` and `milestones`.
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md#requirement-dashboard-must-show-milestone-based-kpis
	 */
	#[Override]
	public function board(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$caseSchema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $caseSchema === '') {
			return $this->figures->compute(waiting: []);
		}

		$cases = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $caseSchema,
			filters: ['isFinalStatus' => false, 'isDraft' => false, '_limit' => self::LIMIT]
		);

		$waiting = [];
		foreach ($cases as $case) {
			$row = $this->detector->waitingOn(case: $case);
			if ($row !== null) {
				$waiting[] = $row;
			}
		}

		return $this->figures->compute(waiting: $waiting);
	}//end board()
}//end class
