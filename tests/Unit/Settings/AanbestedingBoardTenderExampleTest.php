<?php

/**
 * The board's example tender carries the bids, scores and questions board DqTender draws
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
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
		return json_decode(json: (string)file_get_contents(filename: self::DIR . '/' . $path), associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
	}//end json()

	/**
	 * The board's tender case.
	 *
	 * @return array<string, mixed>
	 */
	private static function tender(): array {
		return self::json(path: 'examples/21-board-case.json')['rows'][0];
	}//end tender()

	/**
	 * Five bids on the tender case itself, one per supplier the board names.
	 *
	 * @return void
	 */
	public function testFiveBidsAreRegisteredOnTheBoardTender(): void {
		$tender    = self::tender();
		$suppliers = array_column(array: self::json(path: 'examples/31-board-suppliers.json')['rows'], column_key: 'legalName', index_key: 'id');
		$bids      = self::json(path: 'examples/51-board-bids.json');

		$this->assertSame(expected: ['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'bid'], actual: $bids['schema']);
		$this->assertCount(expectedCount: 5, haystack: $bids['rows']);
		$names = [];
		foreach ($bids['rows'] as $bid) {
			$this->assertSame(expected: $tender['id'], actual: $bid['tender']);
			$this->assertSame(
				expected: $tender['id'],
				actual: $bid['case'],
				message: 'the board tender has no lots, so the bid attaches to the tender'
			);
			$this->assertArrayNotHasKey(key: 'lot', array: $bid);
			$this->assertArrayHasKey(key: $bid['supplier'], array: $suppliers);
			$this->assertSame(expected: 'admissible', actual: $bid['state']);
			$names[] = $suppliers[$bid['supplier']];
		}

		$this->assertSame(expected: array_keys(array: self::MATRIX), actual: $names);
	}//end testFiveBidsAreRegisteredOnTheBoardTender()

	/**
	 * Two evaluators scored every bid; their averages are the board's matrix and the totals its ranking.
	 *
	 * @return void
	 */
	public function testTheTwoEvaluatorsAverageToTheBoardsMatrix(): void {
		$tender      = self::tender();
		$suppliers   = array_column(array: self::json(path: 'examples/31-board-suppliers.json')['rows'], column_key: 'legalName', index_key: 'id');
		$bidSupplier = array_column(array: self::json(path: 'examples/51-board-bids.json')['rows'], column_key: 'supplier', index_key: 'id');
		$evaluations = self::json(path: 'examples/61-board-evaluations.json');

		$this->assertSame(expected: ['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'evaluation'], actual: $evaluations['schema']);
		$this->assertCount(expectedCount: 10, haystack: $evaluations['rows']);

		$perBidder = [];
		foreach ($evaluations['rows'] as $evaluation) {
			$this->assertSame(expected: $tender['id'], actual: $evaluation['tender']);
			$this->assertSame(expected: 'submitted', actual: $evaluation['state']);
			$this->assertSame(expected: array_keys(array: self::WEIGHTS), actual: array_keys(array: $evaluation['criterionScores']));
			$total = 0.0;
			foreach (self::WEIGHTS as $criterion => $weight) {
				$total += ($weight * $evaluation['criterionScores'][$criterion]);
			}

			$this->assertEqualsWithDelta(expected: $total, actual: $evaluation['weightedTotal'], delta: 0.005);
			$perBidder[$suppliers[$bidSupplier[$evaluation['bid']]]][$evaluation['evaluator']] = $evaluation;
		}

		foreach (self::MATRIX as $bidder => $row) {
			$sanne = $perBidder[$bidder]['Sanne Mulder'];
			$joris = $perBidder[$bidder]['Joris Vink'];
			$this->assertSame(expected: ['Sanne Mulder', 'Joris Vink'], actual: array_keys(array: $perBidder[$bidder]));
			foreach (array_keys(array: self::WEIGHTS) as $index => $criterion) {
				$average = (($sanne['criterionScores'][$criterion] + $joris['criterionScores'][$criterion]) / 2);
				$this->assertEqualsWithDelta(expected: $row[$index], actual: $average, delta: 0.001, message: $bidder . ' ' . $criterion);
			}

			$averageTotal = (($sanne['weightedTotal'] + $joris['weightedTotal']) / 2);
			$this->assertSame(expected: $row[4], actual: round(num: $averageTotal, precision: 1), message: $bidder . ' total');
		}
	}//end testTheTwoEvaluatorsAverageToTheBoardsMatrix()

	/**
	 * The memorandum of information answers twelve questions, asked after publication and before the closing.
	 *
	 * @return void
	 */
	public function testTwelveQuestionsArePublishedInTheMemorandum(): void {
		$tender    = self::tender();
		$questions = self::json(path: 'examples/46-board-questions.json');

		$this->assertSame(expected: ['app' => 'dossiq', 'register' => 'dossiq', 'slug' => 'tenderQuestion'], actual: $questions['schema']);
		$this->assertCount(expectedCount: 12, haystack: $questions['rows']);
		foreach ($questions['rows'] as $question) {
			$this->assertSame(expected: $tender['id'], actual: $question['tender']);
			$this->assertSame(expected: 'published', actual: $question['state']);
			$this->assertNotSame(expected: '', actual: $question['answer']);
			$this->assertMatchesRegularExpression(pattern: '/^\{\{datetime:-\d+ \d\d:\d\d\}\}$/', string: $question['submittedAt']);
		}

		$ids = array_column(array: $questions['rows'], column_key: 'id');
		$this->assertSame(expected: $ids, actual: array_values(array: array_unique(array: $ids)));
	}//end testTwelveQuestionsArePublishedInTheMemorandum()

	/**
	 * The tender names the board's formula, relative price on the board's ten-point scale, so its bids can be scored and awarded.
	 *
	 * @return void
	 */
	public function testTheTenderNamesTheBoardsFormula(): void {
		$answers = array_column(array: self::tender()['properties'], column_key: 'value', index_key: 'name');

		$this->assertSame(expected: 'relative-price', actual: $answers['scoringFormula']);
		$this->assertSame(expected: '10', actual: $answers['maxPoints']);
	}//end testTheTenderNamesTheBoardsFormula()

	/**
	 * The board's Wie: the buyer who handles the tender and three evaluators, in the package's own role types,
	 * and the tender's side column lists the Who card.
	 *
	 * @return void
	 */
	public function testTheBoardsPeopleAreOnTheTender(): void {
		$caseType  = self::json(path: 'case-type.json');
		$roleTypes = array_column(array: $caseType['roleTypes'], column_key: 'name', index_key: 'id');
		$people    = self::json(path: 'examples/62-board-people.json');

		$this->assertSame(expected: 'role_schema', actual: $people['schema']);
		$this->assertSame(
			expected: ['Pieter Jansen', 'Sanne Mulder', 'Joris Vink', 'Anneke Koster'],
			actual: array_column(array: $people['rows'], column_key: 'name')
		);
		foreach ($people['rows'] as $person) {
			$this->assertSame(expected: self::tender()['id'], actual: $person['case']);
			$this->assertArrayHasKey(key: $person['roleType'], array: $roleTypes);
			$this->assertNotSame(expected: '', actual: $person['participant']);
		}

		$this->assertContains(needle: 'side-social-people', haystack: $caseType['caseType'][0]['sideCards']);
	}//end testTheBoardsPeopleAreOnTheTender()
}//end class
