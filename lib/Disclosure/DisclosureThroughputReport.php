<?php

/**
 * Dossiq Woo review reports: throughput per reviewer per day.
 *
 * @category Woo
 * @package  OCA\Dossiq\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Disclosure;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureThroughputReportInterface;
use OCA\Dossiq\Service\Csv\CsvWriter;
use OCA\Dossiq\Service\Support\ObjectSearch;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUserManager;
use Throwable;
use Override;

/**
 * Counts the Woo document assessments per reviewer per day, split by verdict.
 *
 * OpenRegister's multi-field grouping (`adhoc-aggregation-suite`) is not
 * merged on its `development`, so this groups a paged search of the
 * assessments in PHP. The search is the caller's own, scoped search: RBAC and
 * the active organisation apply, so one organisation never counts another's
 * reviewers. The day is the day of `assessedAt` in the instance's configured
 * zone, read through CaseDateNormaliser (the one class that resolves a zone),
 * so an assessment at 23:30 UTC on a CET instance counts on the next day.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
 */
class DisclosureThroughputReport implements DisclosureThroughputReportInterface {

	use SearchesObjects;

	/**
	 * The verdicts, in the order the report shows them.
	 */
	public const VERDICTS = ['openbaar', 'deels_openbaar', 'niet_openbaar'];

	/**
	 * Rows per page of the search.
	 */
	private const PAGE = 500;

	/**
	 * The most pages one report reads; past it the answer says it was cut short.
	 */
	private const MAX_PAGES = 40;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The settings and OpenRegister access.
	 * @param CaseDateNormaliserInterface $caseDates Reads a moment as a day in the instance's zone.
	 * @param IUserManager $userManager The user manager, for display names.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseDateNormaliserInterface $caseDates,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The throughput of one Woo case.
	 *
	 * @param string       $caseId  The Woo case UUID.
	 * @param list<string> $without Cases that are gone; their assessments are left out.
	 *
	 * @return array{rows: list<array<string, int|string>>, cases: list<string>, truncated: bool} The report.
	 *
	 * @throws RefusedException When OpenRegister or the assessment schema is not available.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	#[Override]
	public function forCase(string $caseId, array $without = []): array {
		return $this->report(filters: ['caseRef' => $caseId], period: new ReportPeriod(from: null, to: null), without: $without);
	}//end forCase()

	/**
	 * The throughput across Woo cases over a period of days, both ends included.
	 *
	 * @param string $from The first day, Y-m-d.
	 * @param string $to The last day, Y-m-d.
	 * @param list<string> $without Cases that are gone; their assessments are left out.
	 *
	 * @return array{rows: list<array<string, int|string>>, cases: list<string>, truncated: bool} The report.
	 *
	 * @throws RefusedException When a day is not a date, or OpenRegister is not available.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	#[Override]
	public function forPeriod(string $from, string $to, array $without = []): array {
		foreach ([$from, $to] as $day) {
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
				throw new RefusedException(
					rule: 'woo-throughput-period',
					sentence: 'Give the period as two dates, from and to.',
					status: RefusedException::STATUS_UNPROCESSABLE,
				);
			}
		}

		return $this->report(filters: [], period: new ReportPeriod(from: $from, to: $to), without: $without);
	}//end forPeriod()

	/**
	 * The rows as CSV, with a header line.
	 *
	 * @param list<array<string, int|string>> $rows The report rows.
	 *
	 * @return string The CSV text.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	#[Override]
	public function toCsv(array $rows): string {
		$columns = array_merge(['reviewer', 'displayName', 'day'], self::VERDICTS, ['total']);
		$lines = [(new CsvWriter())->line(cells: $columns)];
		foreach ($rows as $row) {
			$cells = [];
			foreach ($columns as $column) {
				$cells[] = (string)($row[$column] ?? '');
			}

			$lines[] = (new CsvWriter())->line(cells: $cells);
		}

		return implode("\r\n", $lines) . "\r\n";
	}//end toCsv()

	/**
	 * Read the assessments and group them.
	 *
	 * @param array<string, mixed> $filters The object filters.
	 * @param ReportPeriod         $period  The days counted.
	 * @param list<string>         $without Cases that are gone; their assessments count nowhere.
	 *
	 * @return array{rows: list<array<string, int|string>>, cases: list<string>, truncated: bool} The report.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	private function report(array $filters, ReportPeriod $period, array $without): array {
		$tally = [];
		$cases = [];
		$gone = array_fill_keys($without, true);
		$read = $this->readAssessments(filters: $filters);
		foreach ($read['rows'] as $assessment) {
			$counted = $this->countable(assessment: $assessment, period: $period);
			if ($counted === null || isset($gone[(string)($assessment['caseRef'] ?? '')]) === true) {
				continue;
			}

			$this->tallyOne(tally: $tally, counted: $counted);
			$cases[(string)($assessment['caseRef'] ?? '')] = true;
		}

		unset($cases['']);
		ksort($tally);
		$rows = [];
		foreach ($tally as $group) {
			$rows[] = ['reviewer' => $group['reviewer'], 'displayName' => $this->displayName(userId: $group['reviewer']), 'day' => $group['day']]
				+ $group['counts'] + ['total' => array_sum($group['counts'])];
		}

		return ['rows' => $rows, 'cases' => array_map('strval', array_keys($cases)), 'truncated' => $read['truncated']];
	}//end report()

	/**
	 * Count one assessment under its reviewer and day.
	 *
	 * @param array<string, array{reviewer: string, day: string, counts: array<string, int>}> $tally The tally so far.
	 * @param array{0: string, 1: string, 2: string} $counted The reviewer, day and verdict.
	 *
	 * @return void
	 */
	private function tallyOne(array &$tally, array $counted): void {
		[$reviewer, $day, $verdict] = $counted;
		$key = $reviewer . "\0" . $day;
		if (isset($tally[$key]) === false) {
			$tally[$key] = ['reviewer' => $reviewer, 'day' => $day, 'counts' => array_fill_keys(self::VERDICTS, 0)];
		}

		$tally[$key]['counts'][$verdict] = ((int)($tally[$key]['counts'][$verdict] ?? 0) + 1);
	}//end tallyOne()

	/**
	 * The reviewer, day and verdict an assessment counts under, or null when it counts nowhere.
	 *
	 * @param array<string, mixed> $assessment The assessment.
	 * @param ReportPeriod         $period     The days counted.
	 *
	 * @return array{0: string, 1: string, 2: string}|null The reviewer, day and verdict.
	 */
	private function countable(array $assessment, ReportPeriod $period): ?array {
		$counted = $this->assessedAs(assessment: $assessment);
		if ($counted === null || $period->contains(day: $counted[1]) === false) {
			return null;
		}

		return $counted;
	}//end countable()

	/**
	 * The reviewer, day and verdict of an assessment, or null when one is missing or the verdict unknown.
	 *
	 * @param array<string, mixed> $assessment The assessment.
	 *
	 * @return array{0: string, 1: string, 2: string}|null The reviewer, day and verdict.
	 */
	private function assessedAs(array $assessment): ?array {
		$reviewer = trim((string)($assessment['assessedBy'] ?? ''));
		$verdict = (string)($assessment['classification'] ?? '');
		$day = $this->caseDates->toCalendarDateOrNull(value: (string)($assessment['assessedAt'] ?? ''));
		if ($reviewer === '' || $day === null || in_array($verdict, self::VERDICTS, true) === false) {
			return null;
		}

		return [$reviewer, $day, $verdict];
	}//end assessedAs()

	/**
	 * Page through the assessments the caller may read.
	 *
	 * @param array<string, mixed> $filters The object filters.
	 *
	 * @return array{rows: list<array<string, mixed>>, truncated: bool} The rows, and whether the page cap cut them short.
	 *
	 * @throws RefusedException When OpenRegister or the assessment schema is not available.
	 */
	private function readAssessments(array $filters): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('woo_assessment_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			throw $this->unavailable(previous: null);
		}

		return $this->pagedAssessments(
			search: new ObjectSearch(objectService: $objectService, register: $register, schema: $schema, filters: $filters, scope: [])
		);
	}//end readAssessments()

	/**
	 * Page through the assessments in the register, up to the page cap.
	 *
	 * @param ObjectSearch $search The object service, register, assessment schema and object filters.
	 *
	 * @return array{rows: list<array<string, mixed>>, truncated: bool} The rows, and whether the page cap cut them short.
	 *
	 * @throws RefusedException When OpenRegister cannot be read.
	 */
	private function pagedAssessments(ObjectSearch $search): array {
		$rows = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$batch = $this->assessmentPage(search: $search, page: $page);
			array_push($rows, ...$batch);
			if (count($batch) < self::PAGE) {
				return ['rows' => $rows, 'truncated' => false];
			}
		}

		return ['rows' => $rows, 'truncated' => true];
	}//end pagedAssessments()

	/**
	 * Read one page of assessments.
	 *
	 * @param ObjectSearch $search The object service, register, assessment schema and object filters.
	 * @param int          $page   The page, from 0.
	 *
	 * @return list<array<string, mixed>> The page.
	 *
	 * @throws RefusedException When OpenRegister cannot be read.
	 */
	private function assessmentPage(ObjectSearch $search, int $page): array {
		try {
			$batch = $this->searchObjectsAsArrays(
				objectService: $search->objectService,
				register: $search->register,
				schema: $search->schema,
				filters: $search->filters + ['_limit' => self::PAGE, '_offset' => ($page * self::PAGE)],
			);
		} catch (Throwable $e) {
			throw $this->unavailable(previous: $e);
		}

		return $batch;
	}//end assessmentPage()

	/**
	 * The refusal when the assessments cannot be read.
	 *
	 * @param Throwable|null $previous The cause.
	 *
	 * @return RefusedException The refusal.
	 */
	private function unavailable(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'woo-throughput-unavailable',
			sentence: 'The Woo assessments cannot be read, so the report cannot be made.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end unavailable()

	/**
	 * A reviewer's display name, the user id when the user is gone.
	 *
	 * @param string $userId The user id.
	 *
	 * @return string The display name.
	 */
	private function displayName(string $userId): string {
		$name = $this->userManager->getDisplayName($userId);
		if ($name === null || $name === '') {
			return $userId;
		}

		return $name;
	}//end displayName()

}//end class
