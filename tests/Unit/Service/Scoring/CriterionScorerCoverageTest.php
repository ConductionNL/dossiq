<?php

/**
 * CriterionScorer keyless and unlabelled criterion tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use OCA\Dossiq\Service\Scoring\CriterionScorer;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A criterion without a key is ignored; one without a label is named by its key.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Scoring\CriterionScorer::class)]
#[UsesClass(\OCA\Dossiq\Service\Scoring\ScoringValue::class)]
class CriterionScorerCoverageTest extends TestCase {

	/**
	 * The scorer.
	 *
	 * @return CriterionScorer
	 */
	private function scorer(): CriterionScorer {
		return new CriterionScorer(l10n: $this->createMock(originalClassName: IL10N::class));
	}//end scorer()

	/**
	 * The inputs skip a keyless criterion and label an unlabelled one by its key.
	 *
	 * @return void
	 */
	public function testInputsSkipKeylessAndNameUnlabelled(): void {
		$inputs = $this->scorer()->inputs(
			criteria: [
				['key' => '  ', 'label' => 'Ghost', 'order' => 1],
				['key' => 'price', 'label' => '', 'order' => 2],
			]
		);

		$this->assertSame(expected: ['price' => 'price'], actual: $inputs);
	}//end testInputsSkipKeylessAndNameUnlabelled()

	/**
	 * A keyless criterion neither needs a score nor counts towards the total.
	 *
	 * @return void
	 */
	public function testAKeylessCriterionIsNotScored(): void {
		$result = $this->scorer()->score(
			criteria: [
				['label' => 'Ghost', 'weight' => 0.9],
				['key' => 'price', 'weight' => 0.5],
			],
			scores: ['price' => 6]
		);

		$this->assertSame(expected: ['entered' => ['price' => 6.0], 'total' => 6.0], actual: $result);
	}//end testAKeylessCriterionIsNotScored()
}//end class
