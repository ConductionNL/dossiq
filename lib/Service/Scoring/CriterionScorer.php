<?php

/**
 * Dossiq CriterionScorer.
 *
 * Scores a bid per award criterion (REQ-EVA-001): the evaluator gives each of
 * the tender's criteria a score from 0 to 10, and the total is the weighted
 * average of those scores by the criteria's weights. Used by the scoring sheet
 * when the tender names its award criteria; a tender without criteria keeps
 * scoring with its formula.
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

use OCP\IL10N;

/**
 * The inputs and the weighted total of scoring per award criterion.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Scoring
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
 */
class CriterionScorer {

	/**
	 * The highest score a criterion takes; the lowest is 0.
	 *
	 * @var float
	 */
	public const MAX_SCORE = 10.0;

	/**
	 * Constructor.
	 *
	 * @param IL10N        $l10n  Words a refusal.
	 * @param ScoringValue $value Reads numbers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly ScoringValue $value = new ScoringValue(),
	) {
	}//end __construct()

	/**
	 * The criteria in their order, each with the label the evaluator reads.
	 *
	 * @param array<int, array<string, mixed>> $criteria The tender's awardCriterion records.
	 *
	 * @return array<string, string> Label by criterion key, such as "Prijs (40%)".
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function inputs(array $criteria): array {
		usort($criteria, static fn (array $a, array $b): int => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));

		$labels = [];
		foreach ($criteria as $criterion) {
			$key   = trim((string)($criterion['key'] ?? ''));
			$label = trim((string)($criterion['label'] ?? ''));
			if ($key === '') {
				continue;
			}

			if ($label === '') {
				$label = $key;
			}

			$weight = $this->value->numberOf(value: ($criterion['weight'] ?? null));
			if ($weight !== null) {
				$label .= ' (' . (string)round($weight * 100.0, 1) . '%)';
			}

			$labels[$key] = $label;
		}

		return $labels;
	}//end inputs()

	/**
	 * The entered scores and their weighted total, or the refusal.
	 *
	 * @param array<int, array<string, mixed>> $criteria The tender's awardCriterion records.
	 * @param array<string, mixed>             $scores   The entered scores by criterion key.
	 *
	 * @return array{entered: array<string, float>, total: float}|array{refusal: string}
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md#4.2
	 */
	public function score(array $criteria, array $scores): array {
		$entered  = [];
		$weighted = 0.0;
		$weights  = 0.0;
		foreach ($criteria as $criterion) {
			$key = trim((string)($criterion['key'] ?? ''));
			if ($key === '') {
				continue;
			}

			$score = $this->value->numberOf(value: ($scores[$key] ?? null));
			if ($score === null || $score < 0.0 || $score > self::MAX_SCORE) {
				$label = trim((string)($criterion['label'] ?? $key));
				return ['refusal' => $this->l10n->t('Enter a score from 0 to 10 for %s.', [$label])];
			}

			$weight        = ($this->value->numberOf(value: ($criterion['weight'] ?? null)) ?? 0.0);
			$entered[$key] = $score;
			$weighted     += ($weight * $score);
			$weights      += $weight;
		}

		if ($weights <= 0.0) {
			return ['refusal' => $this->l10n->t('The award criteria of this tender carry no weight, so no total can be given.')];
		}

		return ['entered' => $entered, 'total' => round($weighted / $weights, 2)];
	}//end score()
}//end class
