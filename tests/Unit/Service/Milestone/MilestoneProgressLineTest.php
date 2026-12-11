<?php

/**
 * Tests for the milestone progress line a case row shows (dossiq#5322).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Milestone;

use OCA\Dossiq\Service\Milestone\MilestoneProgressLine;
use PHPUnit\Framework\TestCase;

class MilestoneProgressLineTest extends TestCase {

	/**
	 * A progress answer with the given milestones reached, in definition order.
	 *
	 * @param array<int, bool> $reached Whether each milestone is reached.
	 *
	 * @return array<string, mixed> The progress.
	 */
	private function progress(array $reached): array {
		$labels = ['Received', 'Documents complete', 'Advice requested', 'Advice received', 'Decision drafted', 'Decision sent'];
		$milestones = [];
		foreach ($reached as $index => $isReached) {
			$milestones[] = ['label' => $labels[$index], 'reached' => $isReached];
		}

		return ['milestones' => $milestones, 'reached' => count(array_filter($reached)), 'total' => count($reached)];
	}//end progress()

	public function testItNamesTheLastMilestoneReached(): void {
		$this->assertSame('2/6 Documents complete', (new MilestoneProgressLine())->lineFor(progress: $this->progress([true, true, false, false, false, false])));
		$this->assertSame('4/6 Advice received', (new MilestoneProgressLine())->lineFor(progress: $this->progress([true, true, true, true, false, false])));
	}//end testItNamesTheLastMilestoneReached()

	public function testAllReachedShowsOnlyTheCheckMark(): void {
		$this->assertSame('6/6 ✓', (new MilestoneProgressLine())->lineFor(progress: $this->progress([true, true, true, true, true, true])));
	}//end testAllReachedShowsOnlyTheCheckMark()

	public function testNoMilestonesOrNoneReachedShowsNothing(): void {
		$this->assertSame('', (new MilestoneProgressLine())->lineFor(progress: ['milestones' => [], 'reached' => 0, 'total' => 0]));
		$this->assertSame('', (new MilestoneProgressLine())->lineFor(progress: $this->progress([false, false, false, false, false, false])));
	}//end testNoMilestonesOrNoneReachedShowsNothing()
}//end class
