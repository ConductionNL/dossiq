<?php

/**
 * A supervision plan's progress and a proposed schedule, read only.
 *
 * Both answers are read with the reader's own access (SupervisionPlanReader).
 * Neither endpoint writes: "Suggest a schedule" shows its proposal first, and
 * planning the inspections it proposes is a separate, deliberate act.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Csv\CsvWriter;
use OCA\Dossiq\Service\Inspection\SupervisionPlanProgress;
use OCA\Dossiq\Service\Inspection\SupervisionPlanReader;
use OCA\Dossiq\Service\Inspection\SupervisionPlanWords;
use OCA\Dossiq\Service\Inspection\SupervisionClusterWords;
use OCA\Dossiq\Service\Inspection\SupervisionPlannedMap;
use OCA\Dossiq\Service\Inspection\SupervisionScheduleProposal;
use DateTimeImmutable;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Read a supervision plan's figures and propose its schedule.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */
class SupervisionPlanController extends Controller {

	/**
	 * The sentence per refusal status.
	 */
	private const REFUSALS = [
		SupervisionPlanReader::NOT_FOUND    => 'Supervision plan not found',
		SupervisionPlanReader::BROKEN       => 'The supervision plan could not be read',
		SupervisionPlanReader::UNCONFIGURED => 'The supervision plan schemas are not configured',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The request.
	 * @param SupervisionPlanReader       $reader   Reads the plan in the reader's scope.
	 * @param SupervisionPlanProgress     $progress Counts the plan's inspections.
	 * @param SupervisionScheduleProposal $proposal Proposes the schedule.
	 * @param IL10N                       $l10n     Translates the download's column labels, the next visits and the header line.
	 * @param CsvWriter                   $csv      Writes the downloads.
	 * @param SupervisionPlannedMap       $map      Places a month's planned inspections.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function __construct(
		IRequest $request,
		private readonly SupervisionPlanReader $reader,
		private readonly SupervisionPlanProgress $progress,
		private readonly SupervisionScheduleProposal $proposal,
		private readonly IL10N $l10n,
		private readonly CsvWriter $csv=new CsvWriter(),
		private readonly SupervisionPlannedMap $map=new SupervisionPlannedMap(),
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The plan's figures: totals, per category and per quarter.
	 *
	 * @param string $id The supervisionPlan uuid.
	 *
	 * @no-admin-idor-exempt Every read runs in the caller's own OpenRegister scope: SupervisionPlanReader finds the plan
	 *                        and searches its categories and inspections with RBAC and multitenancy on (their defaults), so
	 *                        a plan the caller may not read answers 404 and an inspection they may not see is not counted.
	 *                        It writes nothing.
	 *
	 * @return JSONResponse The figures, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	#[NoAdminRequired]
	public function progress(string $id): JSONResponse {
		$read = $this->reader->read(id: $id, withInspections: true);
		if ($read['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $read['status']);
		}

		$figures = $this->progress->measure(
			plan: ($read['plan'] ?? []),
			categories: ($read['categories'] ?? []),
			inspections: ($read['inspections'] ?? []),
			period: $this->periodAsked()
		);

		return new JSONResponse((new SupervisionPlanWords(l10n: $this->l10n))->wordFigures(figures: $figures));
	}//end progress()

	/**
	 * The figures of the plan for a year, so the plan page opens on its year.
	 *
	 * @param string $year The plan year, four digits.
	 *
	 * @no-admin-idor-exempt The plan is looked up by year in the caller's own OpenRegister scope (RBAC and multitenancy
	 *                        on), so a plan the caller may not read answers 404, and its figures are read as progress()
	 *                        reads them. It writes nothing.
	 *
	 * With `format=csv` the same figures download as one row per category and a
	 * total, the page's Download button. That button is a plain link, which
	 * carries no CSRF token; the read writes nothing.
	 *
	 * @return JSONResponse|DataDownloadResponse The figures, their CSV, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function progressForYear(string $year): JSONResponse|DataDownloadResponse {
		$found = $this->planOfYear(year: $year);
		if ($found['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $found['status']);
		}

		$answer = $this->progress(id: (string)($found['id'] ?? ''));
		if ($this->wantsCsv() === false || $answer->getStatus() !== 200) {
			return $answer;
		}

		return $this->progressCsv(figures: (array)$answer->getData(), year: $year);
	}//end progressForYear()

	/**
	 * A proposed schedule for the plan; nothing is planned.
	 *
	 * The optional `from` (Y-m-d) is the first day a date may fall on; today
	 * when it is absent or not a date.
	 *
	 * @param string $id The supervisionPlan uuid.
	 *
	 * @no-admin-idor-exempt Every read runs in the caller's own OpenRegister scope: SupervisionPlanReader finds the plan
	 *                        and searches its categories and inspections with RBAC and multitenancy on (their defaults), so
	 *                        a plan the caller may not read answers 404 and an inspection they may not see is not counted.
	 *                        It writes nothing.
	 *
	 * @return JSONResponse The proposal, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
	 */
	#[NoAdminRequired]
	public function scheduleProposal(string $id): JSONResponse {
		$read = $this->reader->read(id: $id, withInspections: false);
		if ($read['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $read['status']);
		}

		$from = (string)$this->request->getParam('from', '');

		$proposal = $this->proposal->propose(plan: ($read['plan'] ?? []), categories: ($read['categories'] ?? []), from: $from);

		return new JSONResponse($proposal);
	}//end scheduleProposal()

	/**
	 * The proposed schedule of the plan for a year, so the plan page shows it beside the year's figures.
	 *
	 * @param string $year The plan year, four digits.
	 *
	 * @no-admin-idor-exempt The plan is looked up by year in the caller's own OpenRegister scope (RBAC and multitenancy
	 *                        on), so a plan the caller may not read answers 404, and the proposal is made as
	 *                        scheduleProposal() makes it. It writes nothing.
	 *
	 * With `format=csv` the proposal downloads as one row per proposed visit, the
	 * page's Suggest a schedule button, a plain link that carries no CSRF token;
	 * it still plans nothing.
	 *
	 * @return JSONResponse|DataDownloadResponse The proposal, its CSV, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function scheduleProposalForYear(string $year): JSONResponse|DataDownloadResponse {
		$found = $this->planOfYear(year: $year);
		if ($found['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $found['status']);
		}

		$answer = $this->scheduleProposal(id: (string)($found['id'] ?? ''));
		if ($this->wantsCsv() === false || $answer->getStatus() !== 200) {
			return $answer;
		}

		return $this->proposalCsv(proposal: (array)$answer->getData(), year: $year);
	}//end scheduleProposalForYear()

	/**
	 * The inspections planned for a month, at their case's address, for the plan page's map.
	 *
	 * The month is `month` (Y-m), else the coming month, as board DqSupervisionPlan
	 * draws "20 geplande inspecties voor november" in October. It reads the plan of
	 * that month's year; without one the answer is an empty map, not a refusal.
	 *
	 * @no-admin-idor-exempt The plan, its inspections and the cases' locations are read in the caller's own OpenRegister
	 *                        scope (RBAC and multitenancy on), so a plan, an inspection or a location the caller may not
	 *                        read is left out. It writes nothing.
	 *
	 * The page's map reads it with a plain fetch, which carries no CSRF token; the read writes nothing.
	 *
	 * @return JSONResponse A FeatureCollection with `month`, `total`, `placed`, `clusters` (worded) and `unplaced`, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function plannedMap(): JSONResponse {
		$month = $this->monthAsked();
		$found = $this->reader->idForYear(year: (int)$month->format('Y'));
		if ($found['status'] === SupervisionPlanReader::NOT_FOUND) {
			return new JSONResponse($this->map->place(inspections: [], categories: [], locations: [], month: $month));
		}

		if ($found['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $found['status']);
		}

		$read = $this->reader->read(id: (string)($found['id'] ?? ''), withInspections: true);
		if ($read['status'] !== SupervisionPlanReader::FOUND) {
			return $this->refused(status: $read['status']);
		}

		$inspections = ($read['inspections'] ?? []);
		$categories  = ($read['categories'] ?? []);
		$caseIds     = array_column(
			$this->map->place(inspections: $inspections, categories: $categories, locations: [], month: $month)['unplaced'],
			'caseId'
		);
		$points      = [];
		foreach ($this->reader->locationsOfCases(caseIds: $caseIds) as $caseId => $records) {
			$point = $this->map->pointOf(records: $records);
			if ($point !== null) {
				$points[(string)$caseId] = $point;
			}
		}

		$map = $this->map->place(inspections: $inspections, categories: $categories, locations: $points, month: $month);

		return new JSONResponse((new SupervisionClusterWords(l10n: $this->l10n))->wordMap(map: $map));
	}//end plannedMap()

	/**
	 * The month the map shows: `month` (Y-m) when given, else the coming month.
	 *
	 * @return DateTimeImmutable The first day of that month.
	 */
	private function monthAsked(): DateTimeImmutable {
		$asked = (string)$this->request->getParam('month', '');
		if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $asked) === 1) {
			return new DateTimeImmutable($asked.'-01');
		}

		return (new DateTimeImmutable('first day of next month'))->setTime(0, 0);
	}//end monthAsked()

	/**
	 * The period the figures count, from `period`: `quarter` for the board's Kwartaal, else the year.
	 *
	 * @return string SupervisionPlanProgress::QUARTER or ::YEAR.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	private function periodAsked(): string {
		if (strtolower((string)$this->request->getParam('period', '')) === SupervisionPlanProgress::QUARTER) {
			return SupervisionPlanProgress::QUARTER;
		}

		return SupervisionPlanProgress::YEAR;
	}//end periodAsked()

	/**
	 * Whether the request asks for the CSV download.
	 *
	 * @return bool True for `format=csv`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	private function wantsCsv(): bool {
		return strtolower((string)$this->request->getParam('format', 'json')) === 'csv';
	}//end wantsCsv()

	/**
	 * The year's figures as a CSV: one row per category, then the plan's total.
	 *
	 * @param array<string, mixed> $figures The progress answer.
	 * @param string               $year    The plan year, for the file name.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	private function progressCsv(array $figures, string $year): DataDownloadResponse {
		$rows = [];
		foreach ((array)($figures['categories'] ?? []) as $category) {
			$rows[] = [
				(string)($category['name'] ?? ''),
				(int)($category['planned'] ?? 0),
				(int)($category['completed'] ?? 0),
				(int)($category['cancelled'] ?? 0),
				(int)($category['remaining'] ?? 0),
				(int)($category['completion'] ?? 0),
				(int)($category['inspectors'] ?? 0),
				(float)($category['demandHours'] ?? 0),
			];
		}

		$rows[] = [
			$this->l10n->t('Total'),
			(int)($figures['scheduled'] ?? 0),
			(int)($figures['completed'] ?? 0),
			(int)($figures['cancelled'] ?? 0),
			(int)($figures['remaining'] ?? 0),
			(int)($figures['completion'] ?? 0),
			null,
			(float)($figures['demandHours'] ?? 0),
		];

		$header = [
			$this->l10n->t('Category'),
			$this->l10n->t('Planned'),
			$this->l10n->t('Completed'),
			$this->l10n->t('Cancelled'),
			$this->l10n->t('Still to do'),
			$this->l10n->t('Completion (%%)'),
			$this->l10n->t('Inspectors'),
			$this->l10n->t('Hours needed by risk'),
		];

		return $this->download(header: $header, rows: $rows, name: 'supervision-plan-'.$year.'.csv');
	}//end progressCsv()

	/**
	 * The proposed schedule as a CSV: one row per proposed visit, by category.
	 *
	 * @param array<string, mixed> $proposal The proposal answer.
	 * @param string               $year     The plan year, for the file name.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	private function proposalCsv(array $proposal, string $year): DataDownloadResponse {
		$rows = [];
		foreach ((array)($proposal['categories'] ?? []) as $category) {
			foreach ((array)($category['visits'] ?? []) as $visit) {
				$rows[] = [
					(string)($category['name'] ?? ''),
					(string)($visit['date'] ?? ''),
					(string)($visit['riskProfile'] ?? ''),
				];
			}
		}

		$header = [
			$this->l10n->t('Category'),
			$this->l10n->t('Proposed date'),
			$this->l10n->t('Risk profile'),
		];

		return $this->download(header: $header, rows: $rows, name: 'supervision-schedule-proposal-'.$year.'.csv');
	}//end proposalCsv()

	/**
	 * A CSV download with a byte order mark, so a spreadsheet reads it as UTF-8.
	 *
	 * @param list<string>                       $header The column labels.
	 * @param list<list<string|int|float|null>> $rows   The rows.
	 * @param string                             $name   The file name.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	private function download(array $header, array $rows, string $name): DataDownloadResponse {
		return new DataDownloadResponse("\u{FEFF}".$this->csv->document(header: $header, rows: $rows), $name, 'text/csv; charset=utf-8');
	}//end download()

	/**
	 * The plan of a year as the reader finds it; a value that is not four digits is not found.
	 *
	 * @param string $year The plan year from the route.
	 *
	 * @return array<string, mixed> The reader's answer: `status`, and `id` when found.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-3
	 */
	private function planOfYear(string $year): array {
		if (preg_match('/^\d{4}$/', $year) !== 1) {
			return ['status' => SupervisionPlanReader::NOT_FOUND];
		}

		return $this->reader->idForYear(year: (int)$year);
	}//end planOfYear()

	/**
	 * The refusal for a status the reader answered.
	 *
	 * @param int $status The status.
	 *
	 * @return JSONResponse The error.
	 */
	private function refused(int $status): JSONResponse {
		return new JSONResponse(['error' => (self::REFUSALS[$status] ?? self::REFUSALS[SupervisionPlanReader::BROKEN])], $status);
	}//end refused()
}//end class
