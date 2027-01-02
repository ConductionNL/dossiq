<?php

/**
 * Dossiq Doorlooptijd (throughput-time) Service
 *
 * Aggregates KPIs, monthly compliance, case-type breakdown and the open-case
 * list for the throughput-time dashboard. All metrics are computed from the
 * Dossiq `case` register via OpenRegister's ObjectService — no separate
 * analytics store. See `openspec/changes/doorlooptijd-dashboard/design.md`.
 *
 * This class is the read path and the orchestrator only. Deriving a case's
 * working fields lives in {@see CaseEnricher}; the deadline-based metrics
 * live in {@see DeadlineComplianceCalculator}; the elapsed-time breakdown
 * lives in {@see CaseTypeThroughputCalculator}. What remains here is loading
 * the two registers and assembling the four payload keys.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\DoorlooptijdServiceInterface;
use OCA\Dossiq\Service\Doorlooptijd\CaseEnricher;
use OCA\Dossiq\Service\Doorlooptijd\CaseTypeThroughputCalculator;
use OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator;
use OCA\Dossiq\Service\Doorlooptijd\NormAverage;
use OCA\Dossiq\Service\Support\ConfiguredSchemaRows;
use Override;

/**
 * Computes throughput-time metrics for the case dashboard.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
 */
class DoorlooptijdService implements DoorlooptijdServiceInterface {

	/**
	 * Reads a configured schema, or answers an empty list when it cannot.
	 *
	 * @var ConfiguredSchemaRows
	 */
	private readonly ConfiguredSchemaRows $rows;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Shared settings/OR resolver.
	 * @param CaseEnricher $caseEnricher Derives the `_`-prefixed working fields.
	 * @param DeadlineComplianceCalculator $complianceCalculator KPI bands, on-time %, monthly compliance, RAG list.
	 * @param CaseTypeThroughputCalculator $throughputCalculator Average closed-case throughput per case-type.
	 * @param NormAverage                  $norms                The average term of the recently closed cases.
	 *
	 * @return void
	 */
	public function __construct(
		SettingsService $settingsService,
		private readonly CaseEnricher $caseEnricher,
		private readonly DeadlineComplianceCalculator $complianceCalculator,
		private readonly CaseTypeThroughputCalculator $throughputCalculator,
		private readonly NormAverage $norms = new NormAverage(),
	) {
		$this->rows = new ConfiguredSchemaRows(settingsService: $settingsService);
	}//end __construct()

	/**
	 * Compute the full metrics payload for the dashboard.
	 *
	 * @param array<string, mixed> $params Query parameters from the controller.
	 *
	 * @return array<string, mixed> The structured response body.
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	#[Override]
	public function getMetrics(array $params): array {
		$caseTypeFilter = $this->stringParam(params: $params, key: 'caseType');
		$period = ($this->stringParam(params: $params, key: 'period') ?? '12m');
		$granularity = ($this->stringParam(params: $params, key: 'granularity') ?? 'month');
		$atRiskDays = $this->atRiskDays(params: $params);

		$cases = $this->loadCases(caseTypeFilter: $caseTypeFilter);
		$caseTypes = $this->loadCaseTypes();

		$enriched = $this->caseEnricher->enrichCases(cases: $cases, caseTypes: $caseTypes);

		return [
			'kpi' => $this->complianceCalculator->computeKpi(cases: $enriched, atRiskDays: $atRiskDays),
			'compliance' => $this->complianceCalculator->computeMonthlyCompliance(cases: $enriched, period: $period),
			'caseTypeBreakdown' => $this->throughputCalculator->computeCaseTypeBreakdown(
				cases: $enriched,
				caseTypes: $caseTypes,
				closedOnOrAfter: $this->closedOnOrAfter(within: $this->stringParam(params: $params, key: 'breakdownClosedWithin'))
			),
			'cases' => $this->complianceCalculator->buildCaseList(cases: $enriched, atRiskDays: $atRiskDays),
			'summary' => [
				...$this->complianceCalculator->computeSummary(cases: $enriched, period: $period, granularity: $granularity),
				'withinNormByCaseType' => $this->throughputCalculator->computeWithinNormByCaseType(cases: $enriched, caseTypes: $caseTypes),
				// The norm line of the processing-time chart.
				'normDays' => $this->norms->averageOf(cases: $enriched),
			],
		];
	}//end getMetrics()

	/**
	 * A query parameter when it is set and a string.
	 *
	 * @param array<string, mixed> $params Query parameters from the controller.
	 * @param string               $key    The parameter.
	 *
	 * @return string|null The parameter, or null when it is absent or not a string.
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	private function stringParam(array $params, string $key): ?string {
		if (isset($params[$key]) === true && is_string($params[$key]) === true) {
			return $params[$key];
		}

		return null;
	}//end stringParam()

	/**
	 * The earliest end date the case-type breakdown counts, from a window
	 * such as `1m` (one month) or `30d` (thirty days) back from today.
	 *
	 * @param string|null             $within The window, or null for every closed case.
	 * @param DateTimeImmutable|null $today  The day to count back from; today when null.
	 *
	 * @return string|null The date as `Y-m-d`, or null when there is no (valid) window.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function closedOnOrAfter(string|null $within, DateTimeImmutable|null $today = null): string|null {
		if ($within === null || preg_match('/^(\d+)([dm])$/', $within, $match) !== 1) {
			return null;
		}

		$unit = 'months';
		if ($match[2] === 'd') {
			$unit = 'days';
		}

		$today = ($today ?? new DateTimeImmutable('today'));

		return $today->modify('-'.(int)$match[1].' '.$unit)->format('Y-m-d');
	}//end closedOnOrAfter()

	/**
	 * The at-risk window in days, 5 when absent and never negative.
	 *
	 * @param array<string, mixed> $params Query parameters from the controller.
	 *
	 * @return int The window in days.
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	private function atRiskDays(array $params): int {
		$atRiskDays = 5;
		if (isset($params['atRiskDays']) === true) {
			$atRiskDays = (int)$params['atRiskDays'];
		}

		if ($atRiskDays < 0) {
			$atRiskDays = 0;
		}

		return $atRiskDays;
	}//end atRiskDays()

	/**
	 * The case type to limit a download to, or null for every case type.
	 *
	 * @param array<string, mixed> $params Query parameters from the controller.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/doorlooptijd-csv/spec.md#requirement-the-processing-time-figures-download-as-csv
	 */
	private function caseTypeFilter(array $params): string|null {
		$caseType = ($params['caseType'] ?? null);
		if (is_string($caseType) === true && $caseType !== '') {
			return $caseType;
		}

		return null;
	}//end caseTypeFilter()

	/**
	 * The period of a download in months: `12m` when absent or malformed, kept between 1 and 36.
	 *
	 * @param array<string, mixed> $params Query parameters from the controller.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/doorlooptijd-csv/spec.md#requirement-the-processing-time-figures-download-as-csv
	 */
	private function periodMonths(array $params): int {
		$period = ($params['period'] ?? null);
		if (is_string($period) === true && preg_match('/^(\d+)m$/', $period, $match) === 1) {
			return max(1, min(36, (int)$match[1]));
		}

		return 12;
	}//end periodMonths()

	/**
	 * The processing-time figures per case type and month, for a download.
	 *
	 * Reads the same cases as {@see getMetrics()}: the same case type
	 * filter and the same period, so a download holds what the page shows.
	 *
	 * @param array<string, mixed> $params `caseType` (optional) and `period` (`12m`).
	 *
	 * @return list<array{caseType: string, month: string, closed: int, avgDays: int|null, withinNormPercent: int|null}>
	 *
	 * @spec openspec/specs/doorlooptijd-csv/spec.md#requirement-the-processing-time-figures-download-as-csv
	 */
	#[Override]
	public function getMonthlyRows(array $params): array {
		$caseTypeFilter = $this->caseTypeFilter(params: $params);
		$months = $this->periodMonths(params: $params);

		$caseTypes = $this->loadCaseTypes();
		$enriched = $this->caseEnricher->enrichCases(cases: $this->loadCases(caseTypeFilter: $caseTypeFilter), caseTypes: $caseTypes);

		return $this->throughputCalculator->computeMonthlyByCaseType(cases: $enriched, caseTypes: $caseTypes, months: $months);
	}//end getMonthlyRows()

	/**
	 * Compute the four headline KPIs.
	 *
	 * Delegates to {@see DeadlineComplianceCalculator::computeKpi()}.
	 *
	 * @param array<int, array<string, mixed>> $cases Enriched cases.
	 * @param int $atRiskDays Threshold for at-risk band.
	 *
	 * @return array{open: int, atRisk: int, overdue: int, onTimePercent: int}
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	public function computeKpi(array $cases, int $atRiskDays): array {
		return $this->complianceCalculator->computeKpi(cases: $cases, atRiskDays: $atRiskDays);
	}//end computeKpi()

	/**
	 * Monthly on-time / late counts over the requested period.
	 *
	 * Delegates to {@see DeadlineComplianceCalculator::computeMonthlyCompliance()}.
	 *
	 * @param array<int, array<string, mixed>> $cases Enriched cases.
	 * @param string $period Period spec (e.g. `12m`, `6m`, `3m`).
	 *
	 * @return array<int, array{month: string, onTime: int, late: int, percent: int}>
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	public function computeMonthlyCompliance(array $cases, string $period): array {
		return $this->complianceCalculator->computeMonthlyCompliance(cases: $cases, period: $period);
	}//end computeMonthlyCompliance()

	/**
	 * Average closed-case throughput by case-type.
	 *
	 * Delegates to {@see CaseTypeThroughputCalculator::computeCaseTypeBreakdown()}.
	 *
	 * @param array<int, array<string, mixed>> $cases Enriched cases.
	 * @param array<int, array<string, mixed>> $caseTypes Indexed case-type metadata.
	 *
	 * @return array<int, array{id: string, title: string, avgDays: int, count: int}>
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	public function computeCaseTypeBreakdown(array $cases, array $caseTypes): array {
		return $this->throughputCalculator->computeCaseTypeBreakdown(cases: $cases, caseTypes: $caseTypes);
	}//end computeCaseTypeBreakdown()

	/**
	 * Build the sortable list of open cases with RAG status.
	 *
	 * Delegates to {@see DeadlineComplianceCalculator::buildCaseList()}.
	 *
	 * @param array<int, array<string, mixed>> $cases Enriched cases.
	 * @param int $atRiskDays Threshold for at-risk band.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	public function buildCaseList(array $cases, int $atRiskDays): array {
		return $this->complianceCalculator->buildCaseList(cases: $cases, atRiskDays: $atRiskDays);
	}//end buildCaseList()

	/**
	 * Enrich each raw case with derived fields used by the metric helpers.
	 *
	 * Delegates to {@see CaseEnricher::enrichCases()}.
	 *
	 * @param array<int, array<string, mixed>> $cases Raw cases.
	 * @param array<int, array<string, mixed>> $caseTypes Raw case-types.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T01
	 */
	public function enrichCases(array $cases, array $caseTypes): array {
		return $this->caseEnricher->enrichCases(cases: $cases, caseTypes: $caseTypes);
	}//end enrichCases()

	/**
	 * Load every case record via OpenRegister.
	 *
	 * @param string|null $caseTypeFilter Optional caseType filter (UUID or slug).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadCases(?string $caseTypeFilter): array {
		$filters = ['_limit' => 1000];
		if ($caseTypeFilter !== null && $caseTypeFilter !== '') {
			$filters['caseType'] = $caseTypeFilter;
		}

		return $this->rows->search(schemaKey: 'case_schema', filters: $filters);
	}//end loadCases()

	/**
	 * Load all caseType definitions so the service can resolve titles and
	 * derived deadlines.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function loadCaseTypes(): array {
		return $this->rows->search(schemaKey: 'case_type_schema', filters: ['_limit' => 500]);
	}//end loadCaseTypes()
}//end class
