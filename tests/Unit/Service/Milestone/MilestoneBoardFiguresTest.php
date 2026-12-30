<?php

/**
 * Milestone board figures count waiting cases per milestone, how many are late, and mark where they pile up.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneBoardFigures;
use PHPUnit\Framework\TestCase;

class MilestoneBoardFiguresTest extends TestCase {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function waiting(): array {
		return [
			['milestoneIdentifier' => 'm1', 'milestoneLabel' => 'Intake', 'daysOverdue' => 0],
			['milestoneIdentifier' => 'm2', 'milestoneLabel' => 'Besluit', 'daysOverdue' => 3],
			['milestoneIdentifier' => 'm2', 'milestoneLabel' => 'Besluit', 'daysOverdue' => 9],
			['milestoneIdentifier' => 'm1', 'milestoneLabel' => 'Intake', 'daysOverdue' => 1],
		];
	}

	public function testTheTotalsSplitWaitingCasesIntoOnScheduleAndLate(): void {
		$figures = (new MilestoneBoardFigures())->compute($this->waiting());

		$this->assertSame(4, $figures['cases']);
		$this->assertSame(1, $figures['onSchedule']);
		$this->assertSame(3, $figures['late']);
		$this->assertSame(25, $figures['onTimePercent']);
	}

	public function testEachMilestoneGetsABarAndTheMostLateOneMarksThePileUp(): void {
		$figures = (new MilestoneBoardFigures())->compute($this->waiting());

		$this->assertSame(
			[
				['identifier' => 'm1', 'label' => 'Intake', 'count' => 2, 'late' => 1, 'pileUp' => false],
				['identifier' => 'm2', 'label' => 'Besluit', 'count' => 2, 'late' => 2, 'pileUp' => true],
			],
			$figures['milestones']
		);
	}

	public function testNoLateCaseMeansNoPileUp(): void {
		$figures = (new MilestoneBoardFigures())->compute([['milestoneIdentifier' => 'm1', 'daysOverdue' => 0]]);

		$this->assertFalse($figures['milestones'][0]['pileUp']);
		$this->assertSame('m1', $figures['milestones'][0]['label']);
		$this->assertSame(100, $figures['onTimePercent']);
	}

	public function testNothingWaitingGivesNoPercentage(): void {
		$figures = (new MilestoneBoardFigures())->compute([]);

		$this->assertNull($figures['onTimePercent']);
		$this->assertSame([], $figures['milestones']);
		$this->assertSame(0, $figures['cases']);
	}
}
