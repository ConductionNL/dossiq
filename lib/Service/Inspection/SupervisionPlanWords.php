<?php

/**
 * The supervision plan's figures in the reader's language: the page's header
 * line and each risk profile's next inspections.
 *
 * Board DqSupervisionPlan heads the page with what the chosen year's plan is
 * and how current its figures are: "Jaarplan voor toezicht: 150 inspecties over
 * horeca, bouw en milieu · stand van oktober 2026". It is written from the
 * figures, so it names the plan the year control picked: the running year is
 * read as of this month, a past year as of its December, a coming year has no
 * "as of".
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use DateTimeImmutable;
use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;

/**
 * Word the plan's figures: its header line and its risk profiles' next visits.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionPlanWords {

	/**
	 * Months and lists in the reader's language.
	 *
	 * @var BillingWords
	 */
	private readonly BillingWords $words;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
		$this->words = new BillingWords(l10n: $l10n);
	}//end __construct()

	/**
	 * The progress answer with its words: `description` (the header line), `targetLine` (what the completion is
	 * a share of: the year's or the quarter's target) and each risk profile's `nextInspections`.
	 *
	 * @param array<string, mixed>   $figures The progress answer.
	 * @param DateTimeImmutable|null $today   The day the plan is read on; now when null.
	 *
	 * @return array<string, mixed> The answer with both added.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function wordFigures(array $figures, ?DateTimeImmutable $today=null): array {
		$next = new SupervisionNextVisitWords(l10n: $this->l10n, words: $this->words);

		$figures['riskProfiles'] = $next->addTo(rows: (array)($figures['riskProfiles'] ?? []));
		$figures['description']  = $this->lineOf(figures: $figures, today: ($today ?? new DateTimeImmutable()));
		$figures['targetLine']   = $this->l10n->t('of the annual target');
		if (($figures['period'] ?? '') === SupervisionPlanProgress::QUARTER) {
			$figures['targetLine'] = $this->l10n->t('of the quarter\'s target');
		}

		return $figures;
	}//end wordFigures()

	/**
	 * The line for a plan's figures.
	 *
	 * @param array<string, mixed> $figures The progress answer: `year`, `scheduled` and `categories[].name`.
	 * @param DateTimeImmutable    $today   The day the plan is read on.
	 *
	 * @return string The line; '' for a plan without categories.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function lineOf(array $figures, DateTimeImmutable $today): string {
		$names = [];
		foreach ((array)($figures['categories'] ?? []) as $category) {
			if (is_array($category) === true && (string)($category['name'] ?? '') !== '') {
				$names[] = mb_strtolower((string)$category['name']);
			}
		}

		if ($names === []) {
			return '';
		}

		$line = $this->l10n->n(
			'Annual supervision plan: %n inspection across %s',
			'Annual supervision plan: %n inspections across %s',
			(int)($figures['scheduled'] ?? 0),
			[$this->words->listOf(names: $names)]
		);

		$asOf = $this->asOf(year: (int)($figures['year'] ?? 0), today: $today);
		if ($asOf === '') {
			return $line;
		}

		return $line.' · '.$this->l10n->t('as of %s', [$this->words->monthAndYear(month: $asOf)]);
	}//end lineOf()

	/**
	 * The month the figures stand at: this month in the running year, December of a past one.
	 *
	 * @param int               $year  The plan's year.
	 * @param DateTimeImmutable $today The day.
	 *
	 * @return string YYYY-MM, or '' for a coming year.
	 */
	private function asOf(int $year, DateTimeImmutable $today): string {
		$current = (int)$today->format('Y');
		if ($year === $current) {
			return $today->format('Y-m');
		}

		if ($year < $current && $year > 0) {
			return sprintf('%04d-12', $year);
		}

		return '';
	}//end asOf()
}//end class
