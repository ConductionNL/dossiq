<?php

/**
 * Dossiq document review: the recall estimate of an elusion sample.
 *
 * @category Review
 * @package  OCA\Dossiq\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

use InvalidArgumentException;

/**
 * Estimates how complete a document review is from an elusion sample of the documents set aside.
 *
 * The method is the one the proposal names, so no building agent chooses
 * another. `found` documents are in scope; the null set (out of scope or
 * unmarked) holds N; a sample of n from it holds k judged in scope. The
 * elusion rate is k / n, its one-sided upper bound at confidence c is the
 * exact Clopper-Pearson bound (the p where P(X <= k | n, p) = 1 - c), and
 * recall is found / (found + rate x N), with its lower bound from the upper
 * elusion bound. The bound is a bisection over the binomial CDF, computed in
 * log space so a sample of thousands does not overflow. No statistics
 * library: none is in composer.lock.
 *
 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
 */
class RecallEstimator {

	/**
	 * Bisection steps; 100 halvings is far below float resolution.
	 */
	private const STEPS = 100;

	/**
	 * Why a bound refuses its inputs.
	 */
	private const NO_SAMPLE = 'A bound needs 0 <= k <= n, n >= 1 and a confidence between 0 and 1.';

	/**
	 * The one-sided exact upper bound of a binomial proportion.
	 *
	 * @param int $k The successes in the sample.
	 * @param int $n The sample size.
	 * @param float $confidence The confidence, strictly between 0 and 1.
	 *
	 * @return float The upper bound of p.
	 *
	 * @throws InvalidArgumentException When the inputs describe no sample.
	 *
	 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
	 */
	public function upperBound(int $k, int $n, float $confidence): float {
		self::assertCounts(k: $k, n: $n);
		self::assertConfidence(confidence: $confidence);

		if ($k === $n) {
			return 1.0;
		}

		$alpha = 1.0 - $confidence;
		$low = 0.0;
		$high = 1.0;
		for ($step = 0; $step < self::STEPS; $step++) {
			$mid = (($low + $high) / 2.0);
			// The CDF falls as p rises: above alpha means the bound lies higher.
			if ($this->binomialCdf(k: $k, n: $n, prob: $mid) > $alpha) {
				$low = $mid;
				continue;
			}

			$high = $mid;
		}

		return $low;
	}//end upperBound()

	/**
	 * Refuse successes and a sample size that describe no sample.
	 *
	 * @param int $k The successes in the sample.
	 * @param int $n The sample size.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the inputs describe no sample.
	 *
	 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
	 */
	private static function assertCounts(int $k, int $n): void {
		if (self::describesNoSample(k: $k, n: $n) === true) {
			throw new InvalidArgumentException(self::NO_SAMPLE);
		}
	}//end assertCounts()

	/**
	 * Refuse a confidence outside the open interval between 0 and 1.
	 *
	 * @param float $confidence The confidence.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the confidence is out of range.
	 *
	 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
	 */
	private static function assertConfidence(float $confidence): void {
		if (self::isNoConfidence(confidence: $confidence) === true) {
			throw new InvalidArgumentException(self::NO_SAMPLE);
		}
	}//end assertConfidence()

	/**
	 * Whether the successes and the sample size cannot describe a sample.
	 *
	 * @param int $k The successes in the sample.
	 * @param int $n The sample size.
	 *
	 * @return bool
	 */
	private static function describesNoSample(int $k, int $n): bool {
		return $n < 1 || $k < 0 || $k > $n;
	}//end describesNoSample()

	/**
	 * Whether a confidence is outside the open interval between 0 and 1.
	 *
	 * @param float $confidence The confidence.
	 *
	 * @return bool
	 */
	private static function isNoConfidence(float $confidence): bool {
		return $confidence <= 0.0 || $confidence >= 1.0;
	}//end isNoConfidence()

	/**
	 * The recall estimate and its lower bound.
	 *
	 * @param array{found: int, nullSetSize: int} $population Documents marked in scope (`found`), and documents out of scope
	 *                                                        or unmarked (`nullSetSize`, N).
	 * @param array{k: int, n: int}                $sample     Sampled documents judged in scope (`k`), and the sample size (`n`).
	 * @param float                                $confidence The confidence of the bound.
	 *
	 * @return array<string, int|float> The inputs, `elusion`, `elusionUpper`, `estimate` and `lowerBound`.
	 *
	 * @throws InvalidArgumentException When the inputs describe no estimate.
	 *
	 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/proposal.md
	 */
	public function estimate(array $population, array $sample, float $confidence): array {
		$inputs = [
			'found' => $population['found'],
			'nullSetSize' => $population['nullSetSize'],
			'k' => $sample['k'],
			'n' => $sample['n'],
			'confidence' => $confidence,
		];

		return $inputs + $this->bounds(inputs: $inputs);
	}//end estimate()

	/**
	 * The elusion rate, its upper bound, and the recall estimate with its lower bound.
	 *
	 * @param array{found: int, nullSetSize: int, k: int, n: int, confidence: float} $inputs The estimate's inputs.
	 *
	 * @return array{elusion: float, elusionUpper: float, estimate: float, lowerBound: float} The figures.
	 *
	 * @throws InvalidArgumentException When the inputs describe no estimate.
	 */
	private function bounds(array $inputs): array {
		$found = $inputs['found'];
		$nullSetSize = $inputs['nullSetSize'];
		if ($found < 0 || $nullSetSize < 0 || ($found === 0 && $nullSetSize === 0)) {
			throw new InvalidArgumentException('An estimate needs documents: found and the null set cannot both be empty.');
		}

		$upper = $this->upperBound(k: $inputs['k'], n: $inputs['n'], confidence: $inputs['confidence']);
		$elusion = ($inputs['k'] / $inputs['n']);

		return [
			'elusion' => $elusion,
			'elusionUpper' => $upper,
			'estimate' => self::recall(found: $found, missed: ((float)$elusion * (float)$nullSetSize)),
			'lowerBound' => self::recall(found: $found, missed: ($upper * (float)$nullSetSize)),
		];
	}//end bounds()

	/**
	 * Recall from what was found and what is estimated missed. Nothing found and nothing missed reads as 1.
	 *
	 * @param int $found The documents found.
	 * @param float $missed The documents estimated missed.
	 *
	 * @return float The recall.
	 */
	private static function recall(int $found, float $missed): float {
		$total = ((float)$found + $missed);
		if ($total <= 0.0) {
			return 1.0;
		}

		return ((float)$found / $total);
	}//end recall()

	/**
	 * P(X <= k) for X ~ Binomial(n, p), summed in log space.
	 *
	 * @param int $k The successes.
	 * @param int $n The trials.
	 * @param float $prob The probability.
	 *
	 * @return float The cumulative probability.
	 */
	private function binomialCdf(int $k, int $n, float $prob): float {
		if ($prob <= 0.0) {
			return 1.0;
		}

		if ($prob >= 1.0) {
			return 0.0;
		}

		$logP = log($prob);
		$logQ = log1p(-$prob);
		$logChoose = 0.0;
		$sum = 0.0;
		for ($i = 0; $i <= $k; $i++) {
			if ($i > 0) {
				$logChoose += (log($n - $i + 1) - log($i));
			}

			$sum += exp($logChoose + ((float)$i * $logP) + ((float)($n - $i) * $logQ));
		}

		return min(1.0, $sum);
	}//end binomialCdf()
}//end class
