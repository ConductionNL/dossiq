<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionCapacitySuggestion;
use PHPUnit\Framework\TestCase;

/**
 * A plan that asks more hours than it has proposes moving low-risk inspections to next year, as board DqSupervisionPlan.
 */
class SupervisionCapacitySuggestionTest extends TestCase {

	/**
	 * Zuiddrecht's 2026 categories: only Environment has low-risk objects (20 every two years, 10 visits of 10 hours).
	 *
	 * @return list<array<string, mixed>> The categories.
	 */
	private function categories(): array {
		$row = static fn (string $profile, int $objects, float $visits): array => [
			'profile' => $profile, 'objects' => $objects, 'visitsPerYear' => $visits,
		];

		return [
			['name' => 'Hospitality', 'hoursPerInspection' => 8, 'riskFrequency' => [$row('high', 10, 2), $row('medium', 20, 1)]],
			['name' => 'Construction', 'hoursPerInspection' => 12, 'riskFrequency' => [$row('high', 15, 2), $row('medium', 30, 1)]],
			['name' => 'Environment', 'hoursPerInspection' => 10, 'riskFrequency' => [$row('high', 10, 2), $row('low', 20, 0.5)]],
		];
	}//end categories()

	/**
	 * 80 hours short: eight low-risk inspections of ten hours move to the first quarter of 2027.
	 *
	 * @return void
	 */
	public function testAShortPlanMovesTheFewestLowRiskInspections(): void {
		$suggestion = (new SupervisionCapacitySuggestion())->suggest(categories: $this->categories(), capacity: 1460.0, demand: 1540.0, year: 2026);

		$this->assertSame(expected: [['move' => 8, 'toYear' => 2027, 'capacityHours' => 1460.0, 'shortHours' => 80.0]], actual: $suggestion);
	}//end testAShortPlanMovesTheFewestLowRiskInspections()

	/**
	 * A plan that fits proposes nothing, and so does one that moving every low-risk inspection cannot save
	 * (140 hours short, 100 low-risk hours).
	 *
	 * @return void
	 */
	public function testNothingIsProposedWhenItFitsOrCannotBeMadeToFit(): void {
		$suggest = new SupervisionCapacitySuggestion();

		$this->assertSame(expected: [], actual: $suggest->suggest(categories: $this->categories(), capacity: 1600.0, demand: 1540.0, year: 2026));
		$this->assertSame(expected: [], actual: $suggest->suggest(categories: $this->categories(), capacity: 1300.0, demand: 1540.0, year: 2026));
		$this->assertSame(expected: [], actual: $suggest->suggest(categories: $this->categories(), capacity: 0.0, demand: 1540.0, year: 2026));
	}//end testNothingIsProposedWhenItFitsOrCannotBeMadeToFit()

	/**
	 * The longest low-risk inspections move first, so the fewest move: 30 hours short is two of 12 hours and one of 10.
	 *
	 * @return void
	 */
	public function testTheLongestLowRiskInspectionsMoveFirst(): void {
		$categories = [
			['hoursPerInspection' => 10, 'riskFrequency' => [['profile' => 'low', 'objects' => 4, 'visitsPerYear' => 1]]],
			['hoursPerInspection' => 12, 'riskFrequency' => [['profile' => 'low', 'objects' => 2, 'visitsPerYear' => 1]]],
		];

		$suggestion = (new SupervisionCapacitySuggestion())->suggest(categories: $categories, capacity: 100.0, demand: 130.0, year: 2026);

		$this->assertSame(expected: 3, actual: $suggestion[0]['move']);
	}//end testTheLongestLowRiskInspectionsMoveFirst()
}//end class
