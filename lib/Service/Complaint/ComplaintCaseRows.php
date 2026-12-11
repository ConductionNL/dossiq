<?php

/**
 * Dossiq ComplaintCaseRows.
 *
 * Complaints are cases of the shipped complaint case type (REQ-CMP-CT-01), so
 * the complaint patterns read those cases. This turns the cases and their
 * findings into the rows ComplaintPatternFigures counts: when a complaint came
 * in, its category, department and channel, its own deadline, and, once the
 * case is closed, when it closed and the verdict it reached. Pure: no I/O.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

/**
 * Reads complaint cases as the rows the complaint patterns count.
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */
class ComplaintCaseRows {
	/**
	 * The identifier of the shipped complaint case type.
	 */
	public const CASE_TYPE = 'klacht-behandeling';

	/**
	 * The case properties that hold a complaint's category and department (board DqComplaints, Gegevens).
	 */
	public const CATEGORY_PROPERTY = 'klachtCategorie';
	public const DEPARTMENT_PROPERTY = 'afdeling';

	/**
	 * The case type's finding verdicts as the opinions the figures count.
	 *
	 * @var array<string, string>
	 */
	private const OPINIONS = [
		'upheld' => 'upheld',
		'partly-upheld' => 'partly_upheld',
		'dismissed' => 'dismissed',
	];

	/**
	 * The complaint row of every case.
	 *
	 * @param list<array<string, mixed>> $cases The complaint cases.
	 *
	 * @return list<array<string, mixed>> One row per case: id, receiptDate, category, involvedDepartment,
	 *                                    receiptChannel, afhandelDeadline.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	public function complaints(array $cases): array {
		$rows = [];
		foreach ($cases as $case) {
			$rows[] = [
				'id' => self::idOf(case: $case),
				'receiptDate' => self::receiptDateOf(case: $case),
				'category' => $this->propertyOf(case: $case, name: self::CATEGORY_PROPERTY),
				'involvedDepartment' => $this->propertyOf(case: $case, name: self::DEPARTMENT_PROPERTY),
				'receiptChannel' => trim((string)($case['intakeChannel'] ?? '')),
				'afhandelDeadline' => trim((string)($case['deadline'] ?? '')),
			];
		}

		return $rows;
	}//end complaints()

	/**
	 * The disposition of every closed case: when it closed, and the latest verdict recorded on it.
	 *
	 * A case without an end date is still running and has none. A closed case
	 * without a finding closes with no opinion, so it counts as handled but not upheld.
	 *
	 * @param list<array<string, mixed>> $cases    The complaint cases.
	 * @param list<array<string, mixed>> $findings The findings recorded on cases.
	 *
	 * @return array<string, array{closureDate: string, opinion: string}> Keyed by case id.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	public function dispositions(array $cases, array $findings): array {
		$verdicts = $this->latestVerdicts(findings: $findings);
		$final = [];
		foreach ($cases as $case) {
			$id = self::idOf(case: $case);
			$closed = trim((string)($case['endDate'] ?? ''));
			if ($id === '' || $closed === '') {
				continue;
			}

			$final[$id] = [
				'closureDate' => $closed,
				'opinion' => (self::OPINIONS[$verdicts[$id] ?? ''] ?? ''),
			];
		}

		return $final;
	}//end dispositions()

	/**
	 * The latest verdict per case.
	 *
	 * @param list<array<string, mixed>> $findings The findings.
	 *
	 * @return array<string, string> The verdict key per case id.
	 */
	private function latestVerdicts(array $findings): array {
		usort($findings, static fn (array $a, array $b): int => strcmp((string)($a['recordedAt'] ?? ''), (string)($b['recordedAt'] ?? '')));

		$verdicts = [];
		foreach ($findings as $finding) {
			$case = trim((string)($finding['case'] ?? ''));
			if ($case !== '') {
				$verdicts[$case] = trim((string)($finding['verdict'] ?? ''));
			}
		}

		return $verdicts;
	}//end latestVerdicts()

	/**
	 * A case property's value as text, as the case stores it: a list of `{name, value}` answers.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $name The property's name.
	 *
	 * @return string The value, trimmed; '' when the case holds none or a non-scalar.
	 */
	private function propertyOf(array $case, string $name): string {
		foreach ((array)($case['properties'] ?? []) as $entry) {
			if (is_array($entry) === true && ($entry['name'] ?? null) === $name) {
				$value = ($entry['value'] ?? null);
				if (is_scalar($value) === false) {
					return '';
				}

				return trim((string)$value);
			}
		}

		return '';
	}//end propertyOf()

	/**
	 * A case's id: its own field, else the one OpenRegister keeps under @self.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The id; '' when it has none.
	 */
	private static function idOf(array $case): string {
		$id = ($case['id'] ?? null);
		if (is_string($id) === false || $id === '') {
			$id = ($case['@self']['id'] ?? '');
		}

		return (string)$id;
	}//end idOf()

	/**
	 * The day a complaint came in: the case's start date, else the day it was received.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The day as Y-m-d; '' when the case holds neither.
	 */
	private static function receiptDateOf(array $case): string {
		$start = trim((string)($case['startDate'] ?? ''));
		if ($start === '') {
			$start = trim((string)($case['receivedAt'] ?? ''));
		}

		return substr($start, 0, 10);
	}//end receiptDateOf()
}//end class
