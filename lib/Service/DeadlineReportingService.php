<?php

/**
 * Dossiq DeadlineReportingService.
 *
 * Two report families:
 *   - Quarterly KPI report (per zaaktype): totaal, binnen-termijn %,
 *     gemiddelde doorlooptijd, verlengingen, overschrijdingen,
 *     ingebrekestellingen, dwangsom-total.
 *   - Annual dwangsom audit report: per-uitbetaling row
 *     (zaak-ref, zaaktype, ingebrekestelling-datum, beschikking-datum,
 *     bedrag, betaal-datum, betalings-referentie, status).
 *
 * Plus dashboard KPI snapshot.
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\DeadlineReportingServiceInterface;
use OCA\Dossiq\Service\Money\MoneyConfigKeys;
use OCA\Dossiq\Service\Reporting\AnnualPayoutStatement;
use OCA\Dossiq\Service\Reporting\PerTypeRows;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Term\DayCount;
use OCA\Dossiq\Service\Term\TermCaseTypeResolver;
use OCA\Dossiq\Service\Term\TermDashboardFigures;
use OCA\Dossiq\Service\Term\TermOutcome;
use OCP\IL10N;
use RuntimeException;
use Override;

/**
 * Quarterly KPI + annual dwangsom audit + dashboard KPI reports.
 *
 * The annual payout statement is AnnualPayoutStatement and the KPI counters
 * are TermDashboardFigures::tally(); this service reads the instances and
 * puts the reports together. The counted figures, the average duration and
 * the CSV of one case type's tally are PerTypeRows'.
 *
 * @spec openspec/specs/termijn-reporting/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DeadlineReportingService implements DeadlineReportingServiceInterface {
	use SearchesObjects;

	/**
	 * The bucket for a term whose case type resolves neither through its case
	 * nor through its definition (REQ-WTR-004).
	 *
	 * @var string
	 */
	public const UNRESOLVED = TermCaseTypeResolver::UNRESOLVED;

	/**
	 * Old report key => its generic name. A report goes out under the generic
	 * name only; the old keys were sent beside it for one release
	 * (ui-facing-names-are-generic 7).
	 *
	 * @var array<string, string>
	 */
	public const GENERIC_KEYS = [
		'totalZaken' => 'totalCases',
		'withinTermijnPercent' => 'withinTermPercent',
		'dwangsomTotalCents' => 'penaltyTotalCents',
		'totaal' => 'total',
		'binnenTermijnPct' => 'withinTermPct',
		'gemiddeldeDoorlooptijdDagen' => 'averageProcessingDays',
		'verlengingen' => 'extensions',
		'overschrijdingen' => 'overruns',
		'ingebrekestellingen' => 'noticesOfDefault',
		'bedragCents' => 'amountCents',
		'betalingsreferentie' => 'paymentReference',
	];

	/**
	 * The counters of an empty per-type bucket, after its title.
	 */
	private const EMPTY_BUCKET = [
		'totaal' => 0,
		'withinTerm' => 0,
		'doorlooptijdenDagen' => [],
		'verlengingen' => 0,
		'overschrijdingen' => 0,
		'ingebrekestellingen' => 0,
		'dwangsomTotalCents' => 0,
		'met' => 0,
		'missed' => 0,
		'running' => 0,
		'suspended' => 0,
	];

	/**
	 * Resolves each term's case type for the quarterly report.
	 *
	 * @var TermCaseTypeResolver
	 */
	private readonly TermCaseTypeResolver $caseTypes;

	/**
	 * Classifies each term as met, missed, running or suspended.
	 *
	 * @var TermOutcome
	 */
	private readonly TermOutcome $outcomes;

	/**
	 * Lists per-type figures as table rows.
	 *
	 * @var PerTypeRows
	 */
	private readonly PerTypeRows $perTypeRows;

	/**
	 * The running figures and the share on time the deadline dashboard shows.
	 *
	 * @var TermDashboardFigures
	 */
	private readonly TermDashboardFigures $figures;

	/**
	 * The annual statement of the payouts paid in a year.
	 *
	 * @var AnnualPayoutStatement
	 */
	private readonly AnnualPayoutStatement $statements;

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settingsService Settings.
	 * @param TermCaseTypeResolver|null $caseTypes       The case-type resolver; built from the settings when absent.
	 * @param DayCount                  $days            Counts the days between two moments.
	 * @param AnnualPayoutStatement|null $statements     The annual payout statement (it reads the finance app's payouts
	 *                                                   too); built from the settings, without the finance app, when absent.
	 * @param IL10N|null                $l10n            Words the KPI notes; without it they are empty.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		?TermCaseTypeResolver $caseTypes = null,
		private readonly DayCount $days = new DayCount(),
		?AnnualPayoutStatement $statements = null,
		?IL10N $l10n = null,
	) {
		$this->caseTypes = ($caseTypes ?? new TermCaseTypeResolver(settingsService: $settingsService));
		$this->outcomes = new TermOutcome();
		$this->perTypeRows = new PerTypeRows();
		$this->figures = new TermDashboardFigures(
			settingsService: $settingsService,
			caseTypes: $this->caseTypes,
			l10n: $l10n,
			outcomes: $this->outcomes,
			days: $days
		);
		$this->statements = ($statements ?? new AnnualPayoutStatement(settingsService: $settingsService));
	}//end __construct()

	/**
	 * The per case type aggregates of the terms that started inside a window.
	 *
	 * @param array{from: string, until: string} $window First and last day (YYYY-MM-DD).
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	public function perTypeBetween(array $window): array {
		$rows = $this->listInstances(from: $window['from'], until: $window['until']);
		$types = $this->caseTypes->resolve(rows: $rows);
		return $this->reducePerType(byType: $this->aggregateByType(rows: $rows, types: $types['byRow']));
	}//end perTypeBetween()

	/**
	 * Generate a quarterly KPI report.
	 *
	 * @param string $period Period (YYYY-Qn, e.g. "2026-Q2").
	 * @param string|null $department Optional department filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 */
	#[Override]
	public function generateQuarterlyReport(string $period, ?string $department = null): array {
		$bounds = $this->resolveQuarter(period: $period);
		$rows = $this->listInstances(from: $bounds['from'], until: $bounds['until']);
		$types = $this->caseTypes->resolve(rows: $rows);
		$perType = $this->reducePerType(
			byType: $this->aggregateByType(rows: $this->inDepartment(rows: $rows, department: $department, types: $types['byRow']), types: $types['byRow'])
		);

		// The bounds add `from` and `until` after the period and department.
		return (['period' => $period, 'department' => $department] + $bounds + [
			'perType' => $perType,
			'rows' => $this->perTypeRows->listOf(perType: $perType),
			'summaryRows' => $this->quarterSummary(period: $period, perType: $perType),
			'metadata' => self::reportMetadata(rowsScanned: count($rows), unresolved: $types['unresolved']),
		]);
	}//end generateQuarterlyReport()

	/**
	 * The quarterly report's metadata: when it was made, how many rows it read,
	 * and which term instances had no resolvable case type.
	 *
	 * @param int                $rowsScanned The term instances read.
	 * @param array<int, string> $unresolved  The instances without a case type.
	 *
	 * @return array<string, mixed> The metadata.
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 */
	private static function reportMetadata(int $rowsScanned, array $unresolved): array {
		return [
			'generatedAt' => (new DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
			'rowsScanned' => $rowsScanned,
			// A term whose case type could not be resolved is counted under
			// `unresolved` and named here, never hidden under `unknown`.
			'unresolvedInstances' => $unresolved,
		];
	}//end reportMetadata()

	/**
	 * The quarter's decided terms as one row a footnote reads: how many were
	 * decided, how many within the statutory or extended term, and the share.
	 * Empty when nothing was decided, so no line says "0 decided".
	 *
	 * @param string $period The quarter, YYYY-Qn.
	 * @param array<string, array<string, mixed>> $perType The per-case-type figures.
	 *
	 * @return array<int, array<string, int|string>> The summary row, or none.
	 *
	 * @spec openspec/specs/termijnen-week-and-footnote/spec.md#requirement-the-quarterly-report-summarises-the-decided-terms
	 */
	private function quarterSummary(string $period, array $perType): array {
		$met     = array_sum(array_map(static fn (array $figures): int => (int)($figures['met'] ?? 0), $perType));
		$decided = ($met + array_sum(array_map(static fn (array $figures): int => (int)($figures['missed'] ?? 0), $perType)));
		if ($decided === 0) {
			return [];
		}

		return [$this->quarterRow(period: $period, met: $met, decided: $decided)];
	}//end quarterSummary()

	/**
	 * The quarter's summary row: decided terms, those within term, and the share.
	 *
	 * @param string $period  The quarter, YYYY-Qn.
	 * @param int    $met     The decided terms met.
	 * @param int    $decided The decided terms, more than zero.
	 *
	 * @return array<string, int|string> The row.
	 *
	 * @spec openspec/specs/termijnen-week-and-footnote/spec.md#requirement-the-quarterly-report-summarises-the-decided-terms
	 */
	private function quarterRow(string $period, int $met, int $decided): array {
		[$year, $quarter] = explode('-Q', $period);
		return [
			'period' => $period,
			'quarter' => (int)$quarter,
			'year' => (int)$year,
			'decided' => $decided,
			'withinTerm' => $met,
			'share' => (int)round(((float)$met / (float)$decided) * 100.0),
		];
	}//end quarterRow()

	/**
	 * Bucket instance rows per case type.
	 *
	 * @param array<int, array<string, mixed>> $rows Instance rows, keyed by row index.
	 * @param array<int, array{key: string, title: string}> $types The case type of each row, by row index.
	 *
	 * @return array<string, array<string, mixed>> Raw per-case-type tallies.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function aggregateByType(array $rows, array $types): array {
		$byType   = [];
		$accruals = $this->accrualsByInstance();
		foreach ($rows as $index => $row) {
			$type = ($types[$index] ?? ['key' => self::UNRESOLVED, 'title' => '']);
			$byType[$type['key']] ??= $this->emptyBucket(title: $type['title']);

			$this->accumulateRow(row: $row, bucket: $byType[$type['key']]);
			$this->accumulateAccruals(row: $row, bucket: $byType[$type['key']], accruals: $accruals);
		}

		return $byType;
	}//end aggregateByType()

	/**
	 * The instance rows of one department, keeping their row index; every row without a department filter.
	 *
	 * A term has no department of its own: it is the responsible unit of its
	 * case's case type. A row that carries a `department` itself still counts
	 * by that.
	 *
	 * @param array<int, array<string, mixed>>                                      $rows       Instance rows.
	 * @param string|null                                                           $department Optional department filter.
	 * @param array<int, array{key: string, title: string, department?: string}>    $types      Each row's case type, by row index.
	 *
	 * @return array<int, array<string, mixed>> The rows in the department.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function inDepartment(array $rows, ?string $department, array $types = []): array {
		if ($department === null) {
			return $rows;
		}

		return array_filter(
			$rows,
			static fn (array $row, int $index): bool => self::unitOf(row: $row, type: ($types[$index] ?? [])) === $department,
			ARRAY_FILTER_USE_BOTH
		);
	}//end inDepartment()

	/**
	 * The department a term instance belongs to: its own, else its case type's.
	 *
	 * @param array<string, mixed> $row  The deadline instance.
	 * @param array<string, mixed> $type The resolved case type of the row.
	 *
	 * @return string The department, or ''.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private static function unitOf(array $row, array $type): string {
		$unit = (string)($row['department'] ?? '');
		if ($unit === '') {
			$unit = (string)($type['department'] ?? '');
		}

		return $unit;
	}//end unitOf()

	/**
	 * A per-case-type tally with nothing counted yet.
	 *
	 * @param string $title The case type's title.
	 *
	 * @return array<string, mixed> The tally.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function emptyBucket(string $title): array {
		return (['title' => $title] + self::EMPTY_BUCKET);
	}//end emptyBucket()

	/**
	 * The notices of default and the penalty amount on each term instance,
	 * read from the accruing amounts that point at it (`deadlineInstance`):
	 * the notice each one started from, and its definitive amount, else what
	 * it has accrued so far, in cents.
	 *
	 * @return array<string, array{notices: array<string, true>, cents: int}> Per instance id.
	 *
	 * @throws \Throwable When the amounts cannot be read; a report without them would read "no notices, no penalties".
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function accrualsByInstance(): array {
		$byInstance = [];
		foreach ($this->rowsOfSchema(schemaKey: MoneyConfigKeys::ACCRUING_AMOUNT_SCHEMA) as $row) {
			$instance = (string)($row['deadlineInstance'] ?? '');
			if ($instance === '') {
				continue;
			}

			self::addAccrual(byInstance: $byInstance, instance: $instance, row: $row);
		}

		return $byInstance;
	}//end accrualsByInstance()

	/**
	 * Add one accruing amount to its instance: the notice it started from and its cents.
	 *
	 * @param array<string, array{notices: array<string, true>, cents: int}> $byInstance Per instance id, by reference.
	 * @param string                                                          $instance   The instance id.
	 * @param array<string, mixed>                                            $row        The accruing amount.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private static function addAccrual(array &$byInstance, string $instance, array $row): void {
		$byInstance[$instance] ??= ['notices' => [], 'cents' => 0];
		$notice = (string)($row['noticeOfDefault'] ?? '');
		if ($notice !== '') {
			$byInstance[$instance]['notices'][$notice] = true;
		}

		$byInstance[$instance]['cents'] += (int)($row['definitiveAmount'] ?? $row['cumulativeAmount'] ?? 0);
	}//end addAccrual()

	/**
	 * Add a term instance's notices of default and penalty amount to its bucket:
	 * the notice the instance names itself (`relevantIngbrekes`) and those its
	 * accruing amounts started from, each counted once.
	 *
	 * @param array<string, mixed>                                      $row      Instance row.
	 * @param array<string, mixed>                                      $bucket   Bucket for the row's case type (by reference).
	 * @param array<string, array{notices: array<string, true>, cents: int}> $accruals Per instance id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function accumulateAccruals(array $row, array &$bucket, array $accruals): void {
		$accrual = ($accruals[(string)($row['id'] ?? '')] ?? ['notices' => [], 'cents' => 0]);
		$notices = $accrual['notices'];
		$own = (string)($row['relevantIngbrekes'] ?? '');
		if ($own !== '') {
			$notices[$own] = true;
		}

		$bucket['ingebrekestellingen'] += count($notices);
		$bucket['dwangsomTotalCents'] += $accrual['cents'];
	}//end accumulateAccruals()

	/**
	 * Fold a single instance row into its zaaktype bucket.
	 *
	 * @param array<string, mixed> $row Instance row.
	 * @param array<string, mixed> $bucket Bucket for the row's zaaktype (by reference).
	 *
	 * @return void
	 */
	private function accumulateRow(array $row, array &$bucket): void {
		$bucket['totaal']++;
		$outcome = $this->outcomes->classify(row: $row);
		$bucket['withinTerm']       += (int)($outcome === TermOutcome::MET);
		$bucket['overschrijdingen'] += (int)((string)($row['status'] ?? '') === 'exceeded');
		$bucket['verlengingen']     += (int)((int)($row['countExtensions'] ?? 0) > 0);
		if ($outcome !== '') {
			$bucket[$outcome]++;
		}

		$this->accumulateDuration(row: $row, bucket: $bucket);
	}//end accumulateRow()

	/**
	 * Add the row's processing days to the bucket when it has a start and an end.
	 *
	 * @param array<string, mixed> $row    The deadline instance.
	 * @param array<string, mixed> $bucket The bucket, by reference.
	 *
	 * @return void
	 */
	private function accumulateDuration(array $row, array &$bucket): void {
		$start = (string)($row['startDate'] ?? '');
		$end = (string)($row['endDateCurrent'] ?? '');
		if ($start !== '' && $end !== '') {
			$startD = new DateTimeImmutable(substr($start, 0, 10));
			$endD = new DateTimeImmutable($end);
			$bucket['doorlooptijdenDagen'][] = $this->days->between(from: $startD, to: $endD);
		}
	}//end accumulateDuration()

	/**
	 * Reduce the raw per-zaaktype tallies into the reported percentages and averages.
	 *
	 * @param array<string, array<string, mixed>> $byType Raw per-zaaktype tallies.
	 *
	 * @return array<string, array<string, mixed>> Reported per-zaaktype aggregates.
	 */
	private function reducePerType(array $byType): array {
		$perType = [];
		foreach ($byType as $type => $b) {
			$perType[$type] = $this->reducedType(b: $b);
			$perType[$type] = self::genericKeys(row: $perType[$type]);
		}

		return $perType;
	}//end reducePerType()

	/**
	 * The reported aggregate of one zaaktype's raw tally.
	 *
	 * @param array<string, mixed> $b The raw tally.
	 *
	 * @return array<string, mixed> The reported aggregate.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function reducedType(array $b): array {
		// $byType entries are only created when a row is counted, so
		// 'totaal' is always >= 1 here.
		$total = $b['totaal'];
		// The share of DECIDED terms that were met: a running term is not
		// in the denominator, and a share of nothing is null, no figure.
		$binnenPct = $this->outcomes->shareMet(met: $b['met'], missed: $b['missed']);

		$avgDur = $this->perTypeRows->averageDays(durations: $b['doorlooptijdenDagen']);

		return [
			'title' => $b['title'],
			'totaal' => $total,
			'binnenTermijnPct' => $binnenPct,
			'gemiddeldeDoorlooptijdDagen' => $avgDur,
		] + $this->perTypeRows->counts(b: $b, binnenPct: $binnenPct);
	}//end reducedType()

	/**
	 * Generate an annual dwangsom audit report.
	 *
	 * @param int $year Year.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function generateDwangsomAuditReport(int $year): array {
		$statement = $this->statements->forYear(year: $year);
		$statement['rows'] = array_map(static fn (array $row): array => self::genericKeys(row: $row), $statement['rows']);

		return $statement;
	}//end generateDwangsomAuditReport()

	/**
	 * Compute a snapshot KPI summary for the dashboard widget.
	 *
	 * @param array<string, mixed>   $filters Optional filters (afdeling, zaaktype).
	 * @param DateTimeImmutable|null $today   The day the running figures are read on; now when absent.
	 * @param string|null            $from    First day (YYYY-MM-DD) of the window the share per case type covers; the current quarter when absent.
	 * @param string|null            $until   Last day (YYYY-MM-DD) of that window.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 */
	#[Override]
	public function getTermijnKpi(array $filters = [], ?DateTimeImmutable $today = null, ?string $from = null, ?string $until = null): array {
		$rows = $this->listInstances(from: '1970-01-01', until: '2999-12-31');

		$totals = $this->figures->tally(rows: $rows, filters: $filters);
		$penalty = $this->figures->penaltyCents(rows: $rows, filters: $filters, accruals: $this->accrualsByInstance());
		$kpi = $this->kpiFigures(totals: $totals, penaltyCents: $penalty);

		return self::genericKeys(row: $kpi) + $this->dashboardFigures(
			rows: $rows,
			today: $today,
			window: $this->figures->window(today: $today, from: $from, until: $until)
		);
	}//end getTermijnKpi()

	/**
	 * The headline KPI figures from the tallied counters.
	 *
	 * @param array<string, mixed> $totals       The tallied counters.
	 * @param int                  $penaltyCents The penalty total of the counted terms, in cents.
	 *
	 * @return array<string, mixed> The figures.
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function kpiFigures(array $totals, int $penaltyCents): array {
		$withinTermPercent = $this->outcomes->shareMet(met: $totals['within'], missed: $totals['missed']);

		return [
			'totalZaken' => $totals['total'],
			'withinTermijnPercent' => $withinTermPercent,
			'avgDurationDays' => $this->perTypeRows->averageDays(durations: $totals['durations']),
			'overrunCount' => $totals['overrun'],
			'dwangsomTotalCents' => $penaltyCents,
		];
	}//end kpiFigures()

	/**
	 * The dashboard's running figures and the moment they were read.
	 *
	 * @param array<int, array<string, mixed>>   $rows   Instance rows.
	 * @param DateTimeImmutable|null             $today  The day the running figures are read on; now when absent.
	 * @param array{from: string, until: string} $window The window the share per case type covers (YYYY-MM-DD).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 */
	private function dashboardFigures(array $rows, ?DateTimeImmutable $today, array $window): array {
		return [
			'lastUpdated' => (new DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
			...$this->figures->forDashboard(
				rows: $rows,
				today: $today,
				perType: $this->perTypeBetween(window: $window)
			),
		];
	}//end dashboardFigures()

	/**
	 * The row with each procedure-named key renamed to its generic name, in place.
	 *
	 * @param array<string, mixed> $row A report row or summary.
	 *
	 * @return array<string, mixed> The row under its generic keys.
	 *
	 * @spec openspec/changes/ui-facing-names-are-generic/specs/ui-facing-names/spec.md
	 */
	public static function genericKeys(array $row): array {
		$generic = [];
		foreach ($row as $key => $value) {
			$generic[(self::GENERIC_KEYS[$key] ?? $key)] = $value;
		}

		return $generic;
	}//end genericKeys()

	/**
	 * Generate a CSV for a quarterly report.
	 *
	 * @param array<string, mixed> $report Report.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-09-reporting-dashboard/tasks.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function quarterlyReportAsCsv(array $report): string {
		return $this->perTypeRows->csv(perType: (array)($report['perType'] ?? []));
	}//end quarterlyReportAsCsv()

	/**
	 * Resolve a quarter spec (YYYY-Qn) to its from/until date bounds.
	 *
	 * @param string $period Period (YYYY-Qn).
	 *
	 * @return array{from:string,until:string}
	 */
	private function resolveQuarter(string $period): array {
		if (preg_match('/^(\d{4})-Q([1-4])$/', $period, $matches) !== 1) {
			throw new RuntimeException('Invalid periode (expected YYYY-Qn): ' . $period);
		}

		$year = (int)$matches[1];
		$quarter = (int)$matches[2];
		$startM = (($quarter - 1) * 3) + 1;
		$endM = $startM + 2;
		$from = sprintf('%04d-%02d-01', $year, $startM);
		$lastDay = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $endM)))->format('t');
		$until = sprintf('%04d-%02d-%02d', $year, $endM, $lastDay);
		return ['from' => $from, 'until' => $until];
	}//end resolveQuarter()

	/**
	 * List termijn instances whose start date falls within the given bounds.
	 *
	 * @param string $from YYYY-MM-DD.
	 * @param string $until YYYY-MM-DD.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function listInstances(string $from, string $until): array {
		try {
			$rows = $this->rowsOfSchema(schemaKey: 'termijn_instance_schema');
		} catch (\Throwable $e) {
			return [];
		}

		return array_values(
			array_filter($rows, static fn (array $row): bool => self::startsWithin(row: $row, from: $from, until: $until))
		);
	}//end listInstances()

	/**
	 * Whether a term instance's start date falls within the bounds.
	 *
	 * @param array<string, mixed> $row   The deadline instance.
	 * @param string               $from  YYYY-MM-DD.
	 * @param string               $until YYYY-MM-DD.
	 *
	 * @return bool True when it starts within them.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private static function startsWithin(array $row, string $from, string $until): bool {
		$start = substr((string)($row['startDate'] ?? ''), 0, 10);
		return $start !== '' && $start >= $from && $start <= $until;
	}//end startsWithin()

	/**
	 * Every row of the schema a config key names in the app's register, or
	 * none when the register, the schema or OpenRegister is not there.
	 *
	 * @param string $schemaKey The config key naming the schema.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @throws \Throwable When the rows cannot be read.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function rowsOfSchema(string $schemaKey): array {
		$objectService = $this->settingsService->getObjectService();
		$register      = (string)$this->settingsService->getConfigValue('register');
		$schema        = (string)$this->settingsService->getConfigValue($schemaKey);
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		return $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: []);
	}//end rowsOfSchema()
}//end class
