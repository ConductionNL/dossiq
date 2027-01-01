<?php

/**
 * Unit tests for ScoringValue.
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#3.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use OCA\Dossiq\Service\Scoring\ScoringValue;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The values a scoring formula reads: case answers, ids, labels and prices.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Scoring\ScoringValue::class)]
class ScoringValueTest extends TestCase {

	/**
	 * A field on the case wins over a property answer of the same name;
	 * otherwise the answer is read, and an unknown field is null.
	 *
	 * @return void
	 */
	public function testACaseValueIsReadFromTheCaseOrItsAnswers(): void {
		$value = new ScoringValue();
		$case  = [
			'budget' => 5000,
			'properties' => ['skip-me', ['name' => 'budget', 'value' => 1], ['name' => 'region', 'value' => 'Noord']],
		];

		$this->assertSame(5000, $value->caseValue(case: $case, field: 'budget'));
		$this->assertSame('Noord', $value->caseValue(case: $case, field: 'region'));
		$this->assertNull($value->caseValue(case: $case, field: 'absent'));
	}//end testACaseValueIsReadFromTheCaseOrItsAnswers()

	/**
	 * An id is the id, else the uuid; an id that is not a string reads as ''.
	 *
	 * @return void
	 */
	public function testTheIdOfARow(): void {
		$value = new ScoringValue();

		$this->assertSame('a', $value->idOf(row: ['id' => 'a', 'uuid' => 'b']));
		$this->assertSame('b', $value->idOf(row: ['uuid' => 'b']));
		$this->assertSame('', $value->idOf(row: ['id' => 42]));
		$this->assertSame('', $value->idOf(row: []));
	}//end testTheIdOfARow()

	/**
	 * A submission is labelled by its reference, else its supplier, else its id.
	 *
	 * @return void
	 */
	public function testASubmissionsLabel(): void {
		$value = new ScoringValue();

		$this->assertSame('REF-1', $value->labelOf(submission: ['submissionRef' => ' REF-1 ', 'supplier' => 'Acme', 'id' => 's-1']));
		$this->assertSame('Acme', $value->labelOf(submission: ['submissionRef' => '  ', 'supplier' => 'Acme', 'id' => 's-1']));
		$this->assertSame('s-1', $value->labelOf(submission: ['id' => 's-1']));
	}//end testASubmissionsLabel()

	/**
	 * The lowest positive price, read from numbers and numeric strings.
	 *
	 * @return void
	 */
	public function testTheLowestPositivePrice(): void {
		$value = new ScoringValue();

		$this->assertSame(
			80.5,
			$value->lowestPriceOf(submissions: [['priceAmount' => 100], ['priceAmount' => ' 80.5 '], ['priceAmount' => 0], ['priceAmount' => 'n/a'], []])
		);
		$this->assertNull($value->lowestPriceOf(submissions: [['priceAmount' => -1]]));
	}//end testTheLowestPositivePrice()
}//end class
