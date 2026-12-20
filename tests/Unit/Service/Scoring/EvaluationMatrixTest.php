<?php

/**
 * Tests for EvaluationMatrix.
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

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Service\Scoring\EvaluationMatrix;
use OCA\Dossiq\Service\Scoring\ScoringRecords;
use PHPUnit\Framework\TestCase;

/**
 * The board tender's evaluation matrix, from the shipped example records.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class EvaluationMatrixTest extends TestCase {

	private const BOARD_TENDER = 'd3d3ce16-beec-55ad-a111-8b354098add2';

	private const EXAMPLES = __DIR__ . '/../../../../lib/Settings/packages/aanbesteding/examples/';

	/**
	 * The example rows of one file.
	 *
	 * @param string $file The example file.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private static function rows(string $file): array {
		return json_decode((string)file_get_contents(self::EXAMPLES . $file), true)['rows'];
	}//end rows()

	/**
	 * The matrix over the given evaluations of the board tender.
	 *
	 * @param array<int, array<string, mixed>> $evaluations  The evaluations the register answers.
	 * @param array<int, string>               $participants The case's holders of a scoring role.
	 * @param array<int, array<string, mixed>> $extraBids    Bids beside the board's five.
	 * @param array<int, array<string, mixed>> $properties   The tender's answers.
	 *
	 * @return array<string, mixed> The matrix.
	 */
	private function matrix(array $evaluations, array $participants=[], array $extraBids=[], array $properties=[]): array {
		$tender   = self::BOARD_TENDER;
		$board    = array_filter(self::rows(file: '51-board-bids.json'), static fn (array $b): bool => $b['case'] === $tender);
		$bids     = array_merge(array_values($board), $extraBids);
		$criteria = array_values(array_filter(self::rows(file: '26-award-criteria.json'), static fn (array $c): bool => $c['tender'] === $tender));
		$names    = [];
		foreach (self::rows(file: '31-board-suppliers.json') as $supplier) {
			$names[$supplier['id']] = $supplier['legalName'];
		}

		$records = $this->createMock(ScoringRecords::class);
		$records->method('criteriaOf')->with($tender)->willReturn(array_reverse($criteria));
		$records->method('submissionsOf')->with($tender)->willReturn($bids);
		$records->method('evaluationsOf')->willReturn($evaluations);
		$records->method('supplierNames')->willReturn($names);
		$records->method('formulaRecord')->with('relative-price')->willReturn(['key' => 'relative-price', 'title' => 'Relative price']);
		$records->method('scoringParticipants')->with($tender)->willReturn($participants);

		$cases = $this->createMock(CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willReturn(['properties' => array_merge([['name' => 'scoringFormula', 'value' => 'relative-price']], $properties)]);

		return (new EvaluationMatrix(records: $records, cases: $cases))->forCase(caseId: $tender);
	}//end matrix()

	/**
	 * The board's Beoordelingsmatrix: per bidder the average per criterion,
	 * the total and the rank, the criteria in their order.
	 *
	 * @return void
	 */
	public function testTheBoardTenderReadsAsTheBoardsMatrix(): void {
		$matrix = $this->matrix(evaluations: self::rows(file: '61-board-evaluations.json'));

		$this->assertSame(['prijs', 'planVanAanpak', 'duurzaamheid', 'socialReturn'], array_column($matrix['criteria'], 'key'));
		$this->assertSame([0.4, 0.3, 0.2, 0.1], array_column($matrix['criteria'], 'weight'));
		$this->assertSame(2, $matrix['evaluators']);
		$this->assertNull($matrix['expectedEvaluators']);
		$this->assertNull($matrix['awaitingEvaluators']);
		$this->assertSame(['key' => 'relative-price', 'title' => 'Relative price'], $matrix['formula']);

		$read = array_map(
			static fn (array $row): array => [$row['name'], $row['price'], array_values($row['scores']), $row['total'], $row['rank']],
			$matrix['rows']
		);
		$this->assertSame(
			[
				['Groenwerk Zuid B.V.', 1712000.0, [8.6, 8.0, 7.5, 9.0], 8.2, 1],
				['Hoveniersbedrijf De Linde', 1655000.0, [9.0, 7.5, 6.5, 7.0], 7.9, 2],
				['Stadsgroen Coöperatie', 1798000.0, [7.8, 8.0, 7.5, 8.0], 7.8, 3],
				['Van Dijk Groenvoorziening', 1840000.0, [7.4, 7.5, 7.0, 6.0], 7.2, 4],
				['Terra Buitenruimte', 1912000.0, [6.9, 6.5, 6.0, 5.0], 6.4, 5],
			],
			$read
		);
	}//end testTheBoardTenderReadsAsTheBoardsMatrix()

	/**
	 * The board's 'Gemiddelde van 2 van 3 beoordelaars': the tender waits for
	 * its holders of a role that scores submissions, the three Beoordelaars of
	 * the board's Wie, two of whom have scored.
	 *
	 * @return void
	 */
	public function testTheMatrixCountsTheCasesEvaluatorsItWaitsFor(): void {
		$scorers = [];
		foreach (json_decode((string)file_get_contents(self::EXAMPLES . '../case-type.json'), true)['roleTypes'] as $type) {
			if (($type['scoresSubmissions'] ?? false) === true) {
				$scorers[] = $type['id'];
			}
		}

		$participants = array_column(
			array_filter(self::rows(file: '62-board-people.json'), static fn (array $role): bool => in_array($role['roleType'], $scorers, true)),
			'participant'
		);

		$this->assertSame(['sanne', 'joris', 'anneke'], array_values($participants));

		$matrix = $this->matrix(evaluations: self::rows(file: '61-board-evaluations.json'), participants: $participants);
		$this->assertSame(2, $matrix['evaluators']);
		$this->assertSame(3, $matrix['expectedEvaluators']);
		$this->assertSame(1, $matrix['awaitingEvaluators']);
	}//end testTheMatrixCountsTheCasesEvaluatorsItWaitsFor()

	/**
	 * A draft or withdrawn evaluation counts for nothing, and a bid nobody
	 * has scored has no rank and goes last.
	 *
	 * @return void
	 */
	public function testOnlyHandedInScoresCountAndAnUnscoredBidHasNoRank(): void {
		$evaluations = self::rows(file: '61-board-evaluations.json');
		foreach ($evaluations as $index => $evaluation) {
			if ($evaluation['evaluator'] === 'Joris Vink') {
				$evaluations[$index]['state'] = 'draft';
			}

			if ($evaluation['bid'] === '82c7117d-dfb3-50b1-815e-f4df7fb39b3a') {
				$evaluations[$index]['state'] = 'withdrawn';
			}
		}

		$matrix = $this->matrix(evaluations: $evaluations);
		$last   = $matrix['rows'][4];

		$this->assertSame(1, $matrix['evaluators']);
		$this->assertSame('Groenwerk Zuid B.V.', $last['name']);
		$this->assertNull($last['rank']);
		$this->assertNull($last['total']);
		$this->assertSame(['prijs' => null, 'planVanAanpak' => null, 'duurzaamheid' => null, 'socialReturn' => null], $last['scores']);
		$this->assertSame(0, $last['evaluations']);
		$this->assertSame([1, 2, 3, 4], array_column(array_slice($matrix['rows'], 0, 4), 'rank'));
	}//end testOnlyHandedInScoresCountAndAnUnscoredBidHasNoRank()

	/**
	 * A calibrated or finalised evaluation counts like a submitted one.
	 *
	 * @return void
	 */
	public function testCalibratedAndFinalisedScoresCount(): void {
		$evaluations = self::rows(file: '61-board-evaluations.json');
		foreach ($evaluations as $index => $evaluation) {
			$evaluations[$index]['state'] = ['calibrated', 'finalised'][(int)($evaluation['evaluator'] === 'Joris Vink')];
		}

		$matrix = $this->matrix(evaluations: $evaluations);

		$this->assertSame(2, $matrix['evaluators']);
		$this->assertSame([1, 2, 3, 4, 5], array_column($matrix['rows'], 'rank'));
	}//end testCalibratedAndFinalisedScoresCount()

	/**
	 * Board DqTender's 'Wat nu?' counts: the bids in before the closing day
	 * (a withdrawn one left out, a late one counted apart), and the day itself.
	 *
	 * @return void
	 */
	public function testTheMatrixCountsTheBidsReceivedBeforeTheClosingDay(): void {
		$late      = ['id' => 'late-1', 'case' => self::BOARD_TENDER, 'state' => 'received', 'timeliness' => 'late'];
		$withdrawn = ['id' => 'gone-1', 'case' => self::BOARD_TENDER, 'state' => 'withdrawn', 'timeliness' => 'on-time'];

		$matrix = $this->matrix(
			evaluations: self::rows(file: '61-board-evaluations.json'),
			extraBids: [$late, $withdrawn],
			properties: [['name' => EvaluationMatrix::CLOSING_FIELD, 'value' => '2026-10-13']]
		);

		$this->assertSame(5, $matrix['received']);
		$this->assertSame(1, $matrix['late']);
		$this->assertSame(1, $matrix['unassessed']);
		$this->assertSame('2026-10-13', $matrix['closesAt']);
		$this->assertSame('2026-10-13', $matrix['closesOn']);
		$this->assertCount(5, $matrix['rows']);
	}//end testTheMatrixCountsTheBidsReceivedBeforeTheClosingDay()

	/**
	 * A tender without a closing day answers none.
	 *
	 * @return void
	 */
	public function testATenderWithoutAClosingDayAnswersNone(): void {
		$matrix = $this->matrix(evaluations: []);
		$this->assertNull($matrix['closesAt']);
		$this->assertNull($matrix['closesOn']);
	}//end testATenderWithoutAClosingDayAnswersNone()

	/**
	 * The board tender holds its closing day as text ("13 okt 2026, 12:00");
	 * the matrix reads the day out of it, and out of a date-time.
	 *
	 * @return void
	 */
	public function testTheClosingDayIsReadFromDutchTextAndFromADateTime(): void {
		$read = fn (string $value): ?string => $this->matrix(
			evaluations: [],
			properties: [['name' => EvaluationMatrix::CLOSING_FIELD, 'value' => $value]]
		)['closesOn'];

		$this->assertSame('2026-10-13', $read('13 okt 2026, 12:00'));
		$this->assertSame('2026-03-02', $read('2 mrt. 2026'));
		$this->assertSame('2026-10-13', $read('2026-10-13T12:00:00+02:00'));
		$this->assertNull($read('volgende week'));
		$this->assertNull($read('31 feb 2026'));
	}//end testTheClosingDayIsReadFromDutchTextAndFromADateTime()

	/**
	 * A criterion without a label reads under its key, and a tender that names no formula has no footnote.
	 *
	 * @return void
	 */
	public function testAnUnlabelledCriterionReadsItsKeyAndNoFormulaHasNoFootnote(): void {
		$records = $this->createMock(originalClassName: ScoringRecords::class);
		$records->method('criteriaOf')->willReturn(value: [
			['key' => 'prijs', 'label' => 'Prijs', 'weight' => 40, 'order' => 2],
			['key' => ' kwaliteit ', 'label' => '  ', 'weight' => 60, 'order' => 1],
		]);
		$records->method('submissionsOf')->willReturn(value: []);
		$records->method('evaluationsOf')->willReturn(value: []);
		$records->method('supplierNames')->willReturn(value: []);
		$records->expects($this->never())->method('formulaRecord');
		$cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willReturn(value: ['properties' => []]);

		$matrix = (new EvaluationMatrix(records: $records, cases: $cases))->forCase(caseId: self::BOARD_TENDER);

		$this->assertNull(actual: $matrix['formula']);
		$this->assertSame(
			expected: [['kwaliteit', 'kwaliteit'], ['prijs', 'Prijs']],
			actual: array_map(static fn (array $column): array => [$column['key'], $column['label']], $matrix['criteria'])
		);
	}//end testAnUnlabelledCriterionReadsItsKeyAndNoFormulaHasNoFootnote()
}//end class
