<?php

/**
 * Tests for CriterionScorer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use OCA\Dossiq\Service\Scoring\CriterionScorer;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Scoring per award criterion, on the board tender's criteria.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class CriterionScorerTest extends TestCase {

	/**
	 * The board tender's criteria, as shipped.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function criteria(): array {
		$rows = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/packages/aanbesteding/examples/26-award-criteria.json'), true)['rows'];

		return array_values(array_filter($rows, static fn (array $row): bool => $row['tender'] === 'd3d3ce16-beec-55ad-a111-8b354098add2'));
	}//end criteria()

	/**
	 * The scorer, with a translator that fills in the arguments.
	 *
	 * @return CriterionScorer
	 */
	private function scorer(): CriterionScorer {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		return new CriterionScorer(l10n: $l10n);
	}//end scorer()

	/**
	 * The evaluator reads each criterion with its weight, in the tender's order.
	 *
	 * @return void
	 */
	public function testTheInputsAreTheCriteriaInOrderWithTheirWeight(): void {
		$this->assertSame(
			['prijs' => 'Prijs (40%)', 'planVanAanpak' => 'Plan van aanpak (30%)', 'duurzaamheid' => 'Duurzaamheid (20%)', 'socialReturn' => 'Social return (10%)'],
			$this->scorer()->inputs(criteria: array_reverse(self::criteria()))
		);
	}//end testTheInputsAreTheCriteriaInOrderWithTheirWeight()

	/**
	 * Sanne Mulder's scores for Groenwerk Zuid give the board's 8.3.
	 *
	 * @return void
	 */
	public function testTheTotalWeighsTheScoresByTheCriteria(): void {
		$result = $this->scorer()->score(
			criteria: self::criteria(),
			scores: ['prijs' => '8.8', 'planVanAanpak' => 7.8, 'duurzaamheid' => 7.5, 'socialReturn' => 9.4, 'other' => 1]
		);

		$this->assertSame(['prijs' => 8.8, 'planVanAanpak' => 7.8, 'duurzaamheid' => 7.5, 'socialReturn' => 9.4], $result['entered']);
		$this->assertSame(8.3, $result['total']);
	}//end testTheTotalWeighsTheScoresByTheCriteria()

	/**
	 * A missing score or one outside 0 to 10 is refused, naming the criterion.
	 *
	 * @return void
	 */
	public function testAMissingOrOutOfRangeScoreIsRefused(): void {
		$scores = ['prijs' => 8, 'planVanAanpak' => 7, 'duurzaamheid' => 7];
		$this->assertSame(['refusal' => 'Enter a score from 0 to 10 for Social return.'], $this->scorer()->score(criteria: self::criteria(), scores: $scores));

		$scores['socialReturn'] = 11;
		$this->assertSame(['refusal' => 'Enter a score from 0 to 10 for Social return.'], $this->scorer()->score(criteria: self::criteria(), scores: $scores));

		$scores['socialReturn'] = -1;
		$this->assertSame(['refusal' => 'Enter a score from 0 to 10 for Social return.'], $this->scorer()->score(criteria: self::criteria(), scores: $scores));
	}//end testAMissingOrOutOfRangeScoreIsRefused()

	/**
	 * Criteria without weight give no total.
	 *
	 * @return void
	 */
	public function testCriteriaWithoutWeightGiveNoTotal(): void {
		$result = $this->scorer()->score(criteria: [['key' => 'kwaliteit', 'label' => 'Kwaliteit']], scores: ['kwaliteit' => 7]);

		$this->assertArrayHasKey('refusal', $result);
	}//end testCriteriaWithoutWeightGiveNoTotal()
}//end class
