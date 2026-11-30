<?php

/**
 * The board's example tender carries the bids, scores and questions board DqAanbesteding draws
 *
 * "Groenonderhoud 2027 tot 2030" is the tender the board draws: five bids on the
 * tender itself (one lot, no sub-cases) from five suppliers, two of three
 * evaluators who have scored on four weighted criteria, and the twelve
 * questions of the memorandum of information. The averages of the two
 * evaluators are the board's matrix, and the totals rank the bids as it does.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class AanbestedingBoardTenderExampleTest extends TestCase {

	/**
	 * The package directory.
	 */
	private const DIR = __DIR__ . '/../../../lib/Settings/packages/aanbesteding';

	/**
	 * The criterion weights the board's matrix names.
	 */
	private const WEIGHTS = ['prijs' => 0.4, 'planVanAanpak' => 0.3, 'duurzaamheid' => 0.2, 'socialReturn' => 0.1];

	/**
	 * The board's matrix: per bidder the average per criterion and the total, in rank order.
	 */
	private const MATRIX = [
		'Groenwerk Zuid B.V.' => [8.6, 8.0, 7.5, 9.0, 8.2],
		'Hoveniersbedrijf De Linde' => [9.0, 7.5, 6.5, 7.0, 7.9],
		'Stadsgroen Coöperatie' => [7.8, 8.0, 7.5, 8.0, 7.8],
		'Van Dijk Groenvoorziening' => [7.4, 7.5, 7.0, 6.0, 7.2],
		'Terra Buitenruimte' => [6.9, 6.5, 6.0, 5.0, 6.4],
	];

	/**
	 * One file of the package, decoded.
	 *
	 * @param string $path The path in the package.
	 *
	 * @return array<string, mixed>
	 */
	private static function json(string $path): array {
		return json_decode((string)file_get_contents(self::DIR . '/' . $path), true, 512, JSON_THROW_ON_ERROR);
	}//end json()

	/**
	 * The board's tender case.
	 *
	 * @return array<string, mixed>
	 */
	private static function tender(): array {
		return self::json('examples/21-board-case.json')['rows'][0];
	}//end tender()

	/**
	 * Five bids on the tender case itself, one per supplier the board names.
	 *
	 * @return void
	 */
	public function testFiveBidsAreRegisteredOnTheBoardTender(): void {
		$tender    = self::tender();
		$suppliers = array_column(self::json('examples/31-board-suppliers.json')['rows'], 'legalName', 'id');
		$bids      = self::json('examples/51-board-bids.json');

		$this->assertSame(['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'bid'], $bids['schema']);
		$this->assertCount(5, $bids['rows']);
		$names = [];
		foreach ($bids['rows'] as $bid) {
			$this->assertSame($tender['id'], $bid['tender']);
			$this->assertSame($tender['id'], $bid['case'], 'the board tender has no lots, so the bid attaches to the tender');
			$this->assertArrayNotHasKey('lot', $bid);
			$this->assertArrayHasKey($bid['supplier'], $suppliers);
			$this->assertSame('admissible', $bid['state']);
			$names[] = $suppliers[$bid['supplier']];
		}

		$this->assertSame(array_keys(self::MATRIX), $names);
	}//end testFiveBidsAreRegisteredOnTheBoardTender()

	/**
	 * Two evaluators scored every bid; their averages are the board's matrix and the totals its ranking.
	 *
	 * @return void
	 */
	public function testTheTwoEvaluatorsAverageToTheBoardsMatrix(): void {
		$tender      = self::tender();
		$suppliers   = array_column(self::json('examples/31-board-suppliers.json')['rows'], 'legalName', 'id');
		$bidSupplier = array_column(self::json('examples/51-board-bids.json')['rows'], 'supplier', 'id');
		$evaluations = self::json('examples/61-board-evaluations.json');

		$this->assertSame(['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'evaluation'], $evaluations['schema']);
		$this->assertCount(10, $evaluations['rows']);

		$perBidder = [];
		foreach ($evaluations['rows'] as $evaluation) {
			$this->assertSame($tender['id'], $evaluation['tender']);
			$this->assertSame('submitted', $evaluation['state']);
			$this->assertSame(array_keys(self::WEIGHTS), array_keys($evaluation['criterionScores']));
			$total = 0.0;
			foreach (self::WEIGHTS as $criterion => $weight) {
				$total += ($weight * $evaluation['criterionScores'][$criterion]);
			}

			$this->assertEqualsWithDelta($total, $evaluation['weightedTotal'], 0.005);
			$perBidder[$suppliers[$bidSupplier[$evaluation['bid']]]][$evaluation['evaluator']] = $evaluation;
		}

		foreach (self::MATRIX as $bidder => $row) {
			$this->assertSame(['Sanne Mulder', 'Joris Vink'], array_keys($perBidder[$bidder]));
			$criteria = array_keys(self::WEIGHTS);
			foreach ($criteria as $index => $criterion) {
				$average = (($perBidder[$bidder]['Sanne Mulder']['criterionScores'][$criterion] + $perBidder[$bidder]['Joris Vink']['criterionScores'][$criterion]) / 2);
				$this->assertEqualsWithDelta($row[$index], $average, 0.001, $bidder . ' ' . $criterion);
			}

			$averageTotal = (($perBidder[$bidder]['Sanne Mulder']['weightedTotal'] + $perBidder[$bidder]['Joris Vink']['weightedTotal']) / 2);
			$this->assertSame($row[4], round($averageTotal, 1), $bidder . ' total');
		}
	}//end testTheTwoEvaluatorsAverageToTheBoardsMatrix()

	/**
	 * The memorandum of information answers twelve questions, asked after publication and before the closing.
	 *
	 * @return void
	 */
	public function testTwelveQuestionsArePublishedInTheMemorandum(): void {
		$tender    = self::tender();
		$questions = self::json('examples/46-board-questions.json');

		$this->assertSame(['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'tenderQuestion'], $questions['schema']);
		$this->assertCount(12, $questions['rows']);
		foreach ($questions['rows'] as $question) {
			$this->assertSame($tender['id'], $question['tender']);
			$this->assertSame('published', $question['state']);
			$this->assertNotSame('', $question['answer']);
			$this->assertMatchesRegularExpression('/^\{\{datetime:-\d+ \d\d:\d\d\}\}$/', $question['submittedAt']);
		}

		$ids = array_column($questions['rows'], 'id');
		$this->assertSame($ids, array_values(array_unique($ids)));
	}//end testTwelveQuestionsArePublishedInTheMemorandum()
}//end class
