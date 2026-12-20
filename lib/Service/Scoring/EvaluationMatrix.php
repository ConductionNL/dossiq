<?php

/**
 * Dossiq EvaluationMatrix.
 *
 * The evaluation matrix of a tender (board DqTender, Beoordelingsmatrix): per
 * admissible bid the average of the submitted scores per award criterion, the
 * average total and the rank. It reads the tender's award criteria, bids and
 * evaluations and writes nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Scoring
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Scoring;

use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;

/**
 * Averages a tender's submitted evaluations per bid and criterion.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Scoring
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class EvaluationMatrix {

	/**
	 * The evaluation states whose scores count: handed in, and later.
	 *
	 * @var array<int, string>
	 */
	public const COUNTED_STATES = ['submitted', 'calibrated', 'finalised'];

	/**
	 * The tender's answer that holds the day the tender closes for bids.
	 *
	 * @var string
	 */
	public const CLOSING_FIELD = 'sluiting';

	/**
	 * Dutch month abbreviations, for a closing day written as text ("13 okt 2026, 12:00").
	 *
	 * @var array<string, int>
	 */
	private const MONTHS = [
		'jan' => 1, 'feb' => 2, 'mrt' => 3, 'maa' => 3, 'apr' => 4, 'mei' => 5, 'jun' => 6,
		'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'dec' => 12,
	];

	/**
	 * Constructor.
	 *
	 * @param ScoringRecords            $records The tender's records.
	 * @param CaseObjectReaderInterface $cases   Reads the tender case.
	 * @param ScoringValue              $value   Reads values off records.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function __construct(
		private readonly ScoringRecords $records,
		private readonly CaseObjectReaderInterface $cases,
		private readonly ScoringValue $value = new ScoringValue(),
	) {
	}//end __construct()

	/**
	 * The matrix of a tender.
	 *
	 * @param string $caseId The tender case uuid.
	 *
	 * @return array<string, mixed> `formula` ({key, title} or null), `criteria` ({key, label, weight} in order),
	 *                              `evaluators` (who handed in scores), `expectedEvaluators` (the case's
	 *                              holders of a role that scores submissions, null when none is declared),
	 *                              `awaitingEvaluators` (how many of those have not scored yet, null likewise),
	 *                              `received` (bids in on or before the closing day, withdrawn ones left
	 *                              out), `late` (bids in after it), `unassessed` (bids still waiting for
	 *                              the check on exclusion grounds and suitability), `closesAt` (the closing day as the
	 *                              tender holds it, or null), `closesOn` (that day as Y-m-d, or null)
	 *                              and `rows` (ranked). The counts serve the tender's "Wat nu?" checklist.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function forCase(string $caseId): array {
		$case        = ($this->cases->fetchCaseById(caseUuid: $caseId) ?? []);
		$criteria    = $this->criteria(caseId: $caseId);
		$all         = $this->records->submissionsOf(caseId: $caseId);
		$submissions = self::inStates(rows: $all, states: ScoringRecords::SCORABLE_STATES);
		$counted     = self::inStates(rows: $this->records->evaluationsOf(caseId: $caseId, submissions: $submissions), states: self::COUNTED_STATES);

		return [
			'formula' => $this->formula(case: $case),
			'criteria' => $criteria,
			...$this->evaluatorCounts(caseId: $caseId, counted: $counted),
			...self::tally(submissions: $all),
			...$this->closing(case: $case),
			'rows' => $this->ranked(rows: $this->rowsOf(submissions: $submissions, scored: ['criteria' => $criteria, 'evaluations' => $counted])),
		];
	}//end forCase()

	/**
	 * The rows whose `state` is one of these.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows.
	 * @param list<string>                     $states The states to keep.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function inStates(array $rows, array $states): array {
		return array_values(
			array_filter($rows, static fn (array $row): bool => in_array((string)($row['state'] ?? ''), $states, true))
		);
	}//end inStates()

	/**
	 * Who handed in scores, how many are expected, and how many of those have not scored yet.
	 *
	 * @param string                           $caseId  The tender case uuid.
	 * @param array<int, array<string, mixed>> $counted The counted evaluations.
	 *
	 * @return array{evaluators: int, expectedEvaluators: int|null, awaitingEvaluators: int|null}
	 */
	private function evaluatorCounts(string $caseId, array $counted): array {
		$evaluators = count(array_unique(array_map(static fn (array $e): string => (string)($e['evaluator'] ?? ''), $counted)));
		$expected   = $this->expectedEvaluators(caseId: $caseId);
		$awaiting   = null;
		if ($expected !== null) {
			$awaiting = max(0, ($expected - $evaluators));
		}

		return ['evaluators' => $evaluators, 'expectedEvaluators' => $expected, 'awaitingEvaluators' => $awaiting];
	}//end evaluatorCounts()

	/**
	 * The bids in on time, in late and still unassessed, withdrawn ones left out.
	 *
	 * @param array<int, array<string, mixed>> $submissions Every bid of the tender.
	 *
	 * @return array{received: int, late: int, unassessed: int}
	 */
	private static function tally(array $submissions): array {
		$inTender = array_filter($submissions, static fn (array $row): bool => (string)($row['state'] ?? '') !== 'withdrawn');
		$late     = count(array_filter($inTender, static fn (array $row): bool => (string)($row['timeliness'] ?? '') === 'late'));

		return [
			'received' => (count($inTender) - $late),
			'late' => $late,
			'unassessed' => count(self::inStates(rows: $inTender, states: ['received'])),
		];
	}//end tally()

	/**
	 * The closing day as the tender holds it, and as Y-m-d; null for either it does not have.
	 *
	 * @param array<string, mixed> $case The tender case.
	 *
	 * @return array{closesAt: string|null, closesOn: string|null}
	 */
	private function closing(array $case): array {
		$closesAt = trim((string)$this->value->caseValue(case: $case, field: self::CLOSING_FIELD));
		if ($closesAt === '') {
			return ['closesAt' => null, 'closesOn' => $this->closingDay(text: '')];
		}

		return ['closesAt' => $closesAt, 'closesOn' => $this->closingDay(text: $closesAt)];
	}//end closing()

	/**
	 * One row per scorable bid.
	 *
	 * @param list<array<string, mixed>>                                                         $submissions The scorable bids.
	 * @param array{criteria: list<array<string, mixed>>, evaluations: list<array<string, mixed>>} $scored      Columns, evaluations.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rowsOf(array $submissions, array $scored): array {
		$names = $this->records->supplierNames(
			ids: array_map(static fn (array $submission): string => (string)($submission['supplier'] ?? ''), $submissions)
		);

		$rows = [];
		foreach ($submissions as $submission) {
			$rows[] = $this->row(submission: $submission, criteria: $scored['criteria'], evaluations: $scored['evaluations'], names: $names);
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The closing day as Y-m-d, from a date ("2026-10-13", "2026-10-13T12:00")
	 * or the Dutch text a tender may hold ("13 okt 2026, 12:00"). Null when it
	 * reads as neither.
	 *
	 * @param string $text The tender's closing answer.
	 *
	 * @return string|null The day.
	 */
	private function closingDay(string $text): ?string {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $iso) === 1) {
			return $this->validDay(year: (int)$iso[1], month: (int)$iso[2], day: (int)$iso[3]);
		}

		if (preg_match('/^(\d{1,2})\s+([a-z]{3})[a-z.]*\s+(\d{4})/i', trim($text), $dutch) === 1) {
			$month = (self::MONTHS[strtolower($dutch[2])] ?? 0);
			return $this->validDay(year: (int)$dutch[3], month: $month, day: (int)$dutch[1]);
		}

		return null;
	}//end closingDay()

	/**
	 * A calendar day as Y-m-d, or null when it does not exist.
	 *
	 * @param int $year  The year.
	 * @param int $month The month.
	 * @param int $day   The day.
	 *
	 * @return string|null The day.
	 */
	private function validDay(int $year, int $month, int $day): ?string {
		if (checkdate($month, $day, $year) === false) {
			return null;
		}

		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}//end validDay()

	/**
	 * How many evaluators the tender waits for: its holders of a role whose
	 * type scores submissions. Null when the case has none, so the matrix
	 * names only who scored.
	 *
	 * @param string $caseId The tender case uuid.
	 *
	 * @return int|null The count.
	 */
	private function expectedEvaluators(string $caseId): ?int {
		$count = count($this->records->scoringParticipants(caseId: $caseId));
		if ($count === 0) {
			return null;
		}

		return $count;
	}//end expectedEvaluators()

	/**
	 * The tender's criteria as the matrix columns.
	 *
	 * @param string $caseId The tender case uuid.
	 *
	 * @return array<int, array{key: string, label: string, weight: float|null}> The columns in order.
	 */
	private function criteria(string $caseId): array {
		$criteria = $this->records->criteriaOf(caseId: $caseId);
		usort($criteria, static fn (array $a, array $b): int => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));

		$columns = [];
		foreach ($criteria as $criterion) {
			$key   = trim((string)$criterion['key']);
			$label = trim((string)($criterion['label'] ?? ''));
			if ($label === '') {
				$label = $key;
			}

			$columns[] = [
				'key' => $key,
				'label' => $label,
				'weight' => $this->value->numberOf(value: ($criterion['weight'] ?? null)),
			];
		}

		return $columns;
	}//end criteria()

	/**
	 * One bid's row: its averages per criterion and its average total.
	 *
	 * @param array<string, mixed>             $submission  The bid.
	 * @param array<int, array<string, mixed>> $criteria    The columns.
	 * @param array<int, array<string, mixed>> $evaluations The counted evaluations of the tender.
	 * @param array<string, string>            $names       Supplier names by uuid.
	 *
	 * @return array<string, mixed> The row; `total` is unrounded until ranked() rounds it.
	 */
	private function row(array $submission, array $criteria, array $evaluations, array $names): array {
		$id     = $this->value->idOf(row: $submission);
		$mine   = array_values(array_filter($evaluations, static fn (array $e): bool => (string)($e['bid'] ?? '') === $id));
		$scores = [];
		foreach ($criteria as $criterion) {
			$scores[$criterion['key']] = $this->average(
				values: array_map(static fn (array $e): mixed => (((array)($e['criterionScores'] ?? []))[$criterion['key']] ?? null), $mine)
			);
		}

		return [
			'id' => $id,
			'name' => ($names[(string)($submission['supplier'] ?? '')] ?? $this->value->labelOf(submission: $submission)),
			'reference' => (string)($submission['submissionRef'] ?? ''),
			'price' => $this->value->numberOf(value: ($submission['priceAmount'] ?? null)),
			'scores' => $scores,
			'total' => $this->average(values: array_map(static fn (array $e): mixed => ($e['weightedTotal'] ?? null), $mine), precision: null),
			'evaluations' => count($mine),
			'rank' => null,
		];
	}//end row()

	/**
	 * The rows highest total first, each with its rank and its total rounded.
	 * A bid nobody has scored yet has no rank and goes last.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>> The ranked rows.
	 */
	private function ranked(array $rows): array {
		usort(
			$rows,
			static function (array $a, array $b): int {
				if ($a['total'] === null || $b['total'] === null) {
					return (($a['total'] === null) <=> ($b['total'] === null));
				}

				return ($b['total'] <=> $a['total']);
			}
		);

		$rank = 0;
		foreach ($rows as $index => $row) {
			if ($row['total'] !== null) {
				$rank++;
				$rows[$index]['rank']  = $rank;
				$rows[$index]['total'] = round($row['total'], 1);
			}
		}

		return $rows;
	}//end ranked()

	/**
	 * The average of the numbers among the values, or null when there are none.
	 *
	 * @param array<int, mixed> $values    The values.
	 * @param int|null          $precision Decimals to round to; null leaves it unrounded.
	 *
	 * @return float|null The average.
	 */
	private function average(array $values, ?int $precision = 1): ?float {
		$numbers = array_values(
			array_filter(
				array_map(fn (mixed $v): ?float => $this->value->numberOf(value: $v), $values),
				static fn (?float $n): bool => $n !== null
			)
		);
		if ($numbers === []) {
			return null;
		}

		$average = ((float)array_sum($numbers) / (float)count($numbers));
		if ($precision === null) {
			return $average;
		}

		return round($average, $precision);
	}//end average()

	/**
	 * The scoring formula the tender names, for the matrix's footnote.
	 *
	 * @param array<string, mixed> $case The tender case.
	 *
	 * @return array{key: string, title: string}|null The formula, or null when the tender names none.
	 */
	private function formula(array $case): ?array {
		$key = trim((string)$this->value->caseValue(case: $case, field: ScoringSheet::FORMULA_FIELD));
		if ($key === '') {
			return null;
		}

		$record = $this->records->formulaRecord(key: $key);

		return ['key' => $key, 'title' => (string)($record['title'] ?? $key)];
	}//end formula()
}//end class
