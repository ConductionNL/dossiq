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
		$entries = $this->entries(criteria: $criteria, scores: $scores);
		if (is_string($entries) === true) {
			return ['refusal' => $entries];
		}

		$weights = array_sum(array_column($entries, 2));
		if ($weights <= 0.0) {
			return ['refusal' => $this->l10n->t('The award criteria of this tender carry no weight, so no total can be given.')];
		}

		$weighted = array_sum(array_map(static fn (array $entry): float => ($entry[2] * $entry[1]), $entries));

		return [
			'entered' => array_combine(array_column($entries, 0), array_column($entries, 1)),
			'total' => round($weighted / $weights, 2),
		];
	}//end score()

	/**
	 * The key, score and weight of every criterion with a key, or the refusal for the first score out of range.
	 *
	 * @param array<int, array<string, mixed>> $criteria The tender's award criteria.
	 * @param array<string, mixed>             $scores   The scores entered, by criterion key.
	 *
	 * @return array<int, array{0: string, 1: float, 2: float}>|string The entries, or the refusal.
	 */
	private function entries(array $criteria, array $scores): array|string {
		$entries = [];
		foreach ($criteria as $criterion) {
			$key = trim((string)($criterion['key'] ?? ''));
			if ($key === '') {
				continue;
			}

			$score = $this->value->numberOf(value: ($scores[$key] ?? null));
			if (self::outOfRange(score: $score) === true) {
				return $this->l10n->t('Enter a score from 0 to 10 for %s.', [trim((string)($criterion['label'] ?? $key))]);
			}

			$entries[] = [$key, $score, ($this->value->numberOf(value: ($criterion['weight'] ?? null)) ?? 0.0)];
		}

		return $entries;
	}//end entries()

	/**
	 * Whether a score is missing or outside 0 to the maximum.
	 *
	 * @param float|null $score The score entered.
	 *
	 * @return bool True when it cannot be used.
	 */
	private static function outOfRange(?float $score): bool {
		return $score === null || $score < 0.0 || $score > self::MAX_SCORE;
	}//end outOfRange()
}//end class
