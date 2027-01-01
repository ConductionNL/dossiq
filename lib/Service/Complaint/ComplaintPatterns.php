<?php

/**
 * Dossiq ComplaintPatterns.
 *
 * The complaint patterns of one quarter against the quarter before, as board
 * DqProcessAnalysis draws them ("Klachten: terugkerende patronen"): four figures
 * against the organisation's targets, the system report, the breakdowns and
 * the handling time per category.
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
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ComplaintPatternsInterface;
use OCA\Dossiq\Service\Finding\FindingRecorder;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;
use Throwable;
use Override;

/**
 * The complaint patterns answer. It never carries an employee: the
 * per-employee threshold alert goes only to the hr coordinator and the
 * department head.
 *
 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
 */
class ComplaintPatterns implements ComplaintPatternsInterface {
	use SearchesObjects;

	public const TARGET_PER_MONTH = 'complaint_target_per_month';
	public const TARGET_WITHIN_AWB = 'complaint_target_within_awb_percent';
	public const TARGET_UPHELD = 'complaint_target_upheld_percent';
	public const RISE_FLAG = 'complaint_rise_flag_percent';

	/**
	 * The targets when the organisation set none.
	 *
	 * @var array<string, int>
	 */
	private const DEFAULT_TARGETS = [
		self::TARGET_PER_MONTH => 10,
		self::TARGET_WITHIN_AWB => 90,
		self::TARGET_UPHELD => 15,
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService         $settingsService The app settings, for the object service, schemas and targets.
	 * @param IL10N                   $l10n            Translates the notes and the report.
	 * @param ComplaintPatternFigures $figures         Counts the patterns.
	 * @param ComplaintCaseRows       $rows            Reads the complaint cases as the rows the figures count.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IL10N $l10n,
		private readonly ComplaintPatternFigures $figures,
		private readonly ComplaintCaseRows $rows = new ComplaintCaseRows(),
	) {
	}//end __construct()

	/**
	 * The patterns of one quarter, read from the cases of the complaint case type.
	 *
	 * Complaints are cases (REQ-CMP-CT-01); the legacy complaint records are
	 * only the source the upgrade carries into cases, so reading them as well
	 * would count a carried complaint twice.
	 *
	 * @param QuarterPeriod $period The quarter.
	 *
	 * @return array<string, mixed> The answer; `available` false when cases are not set up.
	 *
	 * @throws Throwable When the cases cannot be read; an empty answer would read "no complaints".
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	#[Override]
	public function forQuarter(QuarterPeriod $period): array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return ['available' => false];
		}

		$months = $period->trailingMonths();
		$filters = $this->receiptFilters(period: $period, months: $months);
		$cases = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		$findings = $this->recordedFindings(objectService: $objectService, cases: $cases);
		$figures = $this->figures->withRiseFlag(percent: $this->riseFlagPercent())->compute(
			period: $period,
			complaints: $this->rows->complaints(cases: $cases),
			dispositions: $this->rows->dispositions(cases: $cases, findings: $findings)
		);

		return $this->patterns(period: $period, figures: $figures);
	}//end forQuarter()

	/**
	 * The search filters for the complaint cases started in the trailing months and the quarter before.
	 *
	 * @param QuarterPeriod $period The quarter.
	 * @param array<int, string> $months The trailing months, oldest first.
	 *
	 * @return array<string, mixed> The filters.
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	private function receiptFilters(QuarterPeriod $period, array $months): array {
		return [
			'caseTypeIdentifier' => ComplaintCaseRows::CASE_TYPE,
			'startDate' => ['gte' => min($months[0].'-01', $period->previous()->firstDay()), 'lte' => $period->lastDay()],
			'_limit' => 10000,
		];
	}//end receiptFilters()

	/**
	 * The answer for one quarter, from the computed figures and the targets.
	 *
	 * @param QuarterPeriod $period The quarter.
	 * @param array<string, mixed> $figures The computed figures.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @spec openspec/changes/archive/2026-11-25-lists-and-dashboards-as-drawn/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	private function patterns(QuarterPeriod $period, array $figures): array {
		$months = $period->trailingMonths();
		$targets = $this->targets();

		return [
			'available' => true,
			'quarterLabel' => $this->quarterLabel(period: $period),
			'kpis' => (new ComplaintPatternNotes(l10n: $this->l10n))->kpis(figures: $figures, targets: $targets),
			'findings' => $this->findings(period: $period, byCategory: $figures['byCategory']),
			'byCategory' => $figures['byCategory'],
			'byDepartment' => $figures['byDepartment'],
			'byChannel' => $this->channelsInWords(byChannel: $figures['byChannel']),
			'byMonth' => $figures['byMonth'] + ['target' => array_fill(0, count($months), $targets[self::TARGET_PER_MONTH])],
			'resolutionByCategory' => $figures['handling']['resolutionByCategory'],
		];
	}//end patterns()

	/**
	 * The channel breakdown with each intake channel in words, as the case schema's
	 * `x-enum-labels` name them; a channel without a label keeps its stored value.
	 *
	 * @param array{labels: list<string>, counts: list<int>} $byChannel The channel breakdown.
	 *
	 * @return array{labels: list<string>, counts: list<int>} The same breakdown, labelled.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	private function channelsInWords(array $byChannel): array {
		$words = [
			'manual' => $this->l10n->t('Manual'),
			'balie' => $this->l10n->t('Counter'),
			'phone' => $this->l10n->t('Phone'),
			'email' => $this->l10n->t('Email'),
			'post' => $this->l10n->t('Letter'),
			'website' => $this->l10n->t('Website'),
			'forms' => $this->l10n->t('Web form'),
			'other' => $this->l10n->t('Other'),
			'zgw-api' => $this->l10n->t('ZGW API'),
		];
		$byChannel['labels'] = array_map(
			static fn (string $channel): string => ($words[$channel] ?? $channel),
			$byChannel['labels']
		);

		return $byChannel;
	}//end channelsInWords()

	/**
	 * The findings recorded on the complaint cases read.
	 *
	 * Findings are read by slug, as FindingRecorder writes them.
	 *
	 * @param object                     $objectService The OpenRegister object service.
	 * @param list<array<string, mixed>> $cases         The complaint cases.
	 *
	 * @return list<array<string, mixed>> The findings of those cases.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/specs/complaint-management/spec.md#requirement-the-complaint-patterns-sit-on-the-process-analysis-page
	 */
	private function recordedFindings(object $objectService, array $cases): array {
		$closed = array_filter($cases, static fn (array $case): bool => trim((string)($case['endDate'] ?? '')) !== '');
		if ($closed === []) {
			return [];
		}

		$rows = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: AppIdentity::REGISTER_SLUG,
			schema: FindingRecorder::SCHEMA,
			filters: ['_limit' => 10000]
		);
		$ids = array_flip(
			array_map(static fn (array $case): string => (string)($case['id'] ?? ($case['@self']['id'] ?? '')), $closed)
		);

		return array_values(array_filter($rows, static fn (array $row): bool => isset($ids[(string)($row['case'] ?? '')]) === true));
	}//end recordedFindings()

	/**
	 * The organisation's targets, each falling back to its default.
	 *
	 * @return array<string, int>
	 */
	private function targets(): array {
		$targets = [];
		foreach (self::DEFAULT_TARGETS as $key => $default) {
			$value = trim((string)$this->settingsService->getConfigValue($key, ''));
			$targets[$key] = $default;
			if (is_numeric($value) === true) {
				$targets[$key] = (int)$value;
			}
		}

		return $targets;
	}//end targets()

	/**
	 * The rise in percent that flags a category: the setting, else the default.
	 *
	 * @return int
	 */
	private function riseFlagPercent(): int {
		$value = trim((string)$this->settingsService->getConfigValue(self::RISE_FLAG, ''));
		if (is_numeric($value) === true && (int)$value >= 0) {
			return (int)$value;
		}

		return ComplaintPatternFigures::RISE_FLAG_PERCENT;
	}//end riseFlagPercent()

	/**
	 * The quarter as a reader names it ("Third quarter 2026").
	 *
	 * @param QuarterPeriod $period The quarter.
	 *
	 * @return string
	 */
	private function quarterLabel(QuarterPeriod $period): string {
		$names = [
			1 => $this->l10n->t('First quarter %s', [(string)$period->year]),
			2 => $this->l10n->t('Second quarter %s', [(string)$period->year]),
			3 => $this->l10n->t('Third quarter %s', [(string)$period->year]),
			4 => $this->l10n->t('Fourth quarter %s', [(string)$period->year]),
		];

		return $names[$period->quarter];
	}//end quarterLabel()

	/**
	 * The system report: one finding naming every category that rose past the flag.
	 *
	 * @param QuarterPeriod                      $period     The quarter.
	 * @param array{labels: list<string>, counts: list<int>, risePercent: list<int|null>, previousCounts: list<int>} $byCategory The category counts.
	 *
	 * @return list<array{title: string, text: string}>
	 */
	private function findings(QuarterPeriod $period, array $byCategory): array {
		$parts = $this->risenCategories(byCategory: $byCategory);

		if ($parts === []) {
			return [];
		}

		return [$this->risenFinding(period: $period, parts: $parts)];
	}//end findings()

	/**
	 * One phrase per category that rose past the flag, naming its count before and now.
	 *
	 * @param array{labels: list<string>, counts: list<int>, risePercent: list<int|null>, previousCounts: list<int>} $byCategory The category counts.
	 *
	 * @return list<string> The phrases.
	 */
	private function risenCategories(array $byCategory): array {
		$parts = [];
		foreach ($byCategory['risePercent'] as $index => $rise) {
			if ($rise !== null) {
				$parts[] = $this->risePhrase(byCategory: $byCategory, index: $index);
			}
		}

		return $parts;
	}//end risenCategories()

	/**
	 * One risen category, named with its count before and now.
	 *
	 * @param array{labels: list<string>, counts: list<int>, risePercent: list<int|null>, previousCounts: list<int>} $byCategory The category counts.
	 * @param int $index The category's position.
	 *
	 * @return string The phrase.
	 */
	private function risePhrase(array $byCategory, int $index): string {
		$before = (string)$byCategory['previousCounts'][$index];

		// The count is %n: Nextcloud picks the plural form only through %n, and
		// a plural without it renders both forms joined by a pipe.
		return $this->l10n->n(
			'%1$s (%n complaint, from %2$s to %n)',
			'%1$s (%n complaints, from %2$s to %n)',
			$byCategory['counts'][$index],
			[$byCategory['labels'][$index], $before]
		);
	}//end risePhrase()

	/**
	 * The finding naming every category that rose past the flag.
	 *
	 * @param QuarterPeriod $period The quarter.
	 * @param list<string> $parts One phrase per risen category.
	 *
	 * @return array{title: string, text: string}
	 */
	private function risenFinding(QuarterPeriod $period, array $parts): array {
		return [
			'title' => $this->l10n->n(
				'%n category rose by more than %1$s percent in the %2$s',
				'%n categories rose by more than %1$s percent in the %2$s',
				count($parts),
				[(string)$this->riseFlagPercent(), mb_strtolower($this->quarterLabel(period: $period))]
			),
			'text' => implode('; ', $parts).'.',
			'action' => $this->l10n->t('Look at what these complaints have in common and agree one improvement with the department before the next quarter.'),
		];
	}//end risenFinding()
}//end class
