<?php

/**
 * Milestone Durations
 *
 * The time between consecutive reached milestones of a case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Milestone
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Milestone;

/**
 * Computes the phase durations between reached milestones.
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */
final class MilestoneDurations {

	private const SECONDS_PER_DAY = 86400;

	/**
	 * The time between each pair of consecutive reached milestones, in the order they were reached.
	 *
	 * @param array<int, array<string, mixed>> $milestones The milestone rows
	 *
	 * @return array<int, array{from: string, to: string, seconds: int, days: int}> The phase durations
	 *
	 * @spec openspec/specs/milestone-tracking/spec.md
	 */
	public function between(array $milestones): array {
		$stamped = $this->reachedInOrder(milestones: $milestones);
		$durations = [];
		$count = count($stamped);
		for ($i = 1; $i < $count; $i++) {
			$durations[] = $this->phase(from: $stamped[($i - 1)], to: $stamped[$i]);
		}

		return $durations;
	}//end between()

	/**
	 * The reached milestones that carry a readable time, earliest first.
	 *
	 * @param array<int, array<string, mixed>> $milestones The milestone rows
	 *
	 * @return array<int, array{identifier: string, time: int}>
	 */
	private function reachedInOrder(array $milestones): array {
		$stamped = [];
		foreach ($milestones as $milestone) {
			$time = strtotime((string)($milestone['reachedAt'] ?? ''));
			if ($milestone['reached'] === true && $time !== false) {
				$stamped[] = ['identifier' => (string)$milestone['identifier'], 'time' => $time];
			}
		}

		usort($stamped, static fn (array $a, array $b): int => $a['time'] <=> $b['time']);

		return $stamped;
	}//end reachedInOrder()

	/**
	 * One phase between two reached milestones.
	 *
	 * @param array{identifier: string, time: int} $from The earlier milestone
	 * @param array{identifier: string, time: int} $to   The later milestone
	 *
	 * @return array{from: string, to: string, seconds: int, days: int}
	 */
	private function phase(array $from, array $to): array {
		$seconds = ($to['time'] - $from['time']);

		return [
			'from' => $from['identifier'],
			'to' => $to['identifier'],
			'seconds' => $seconds,
			'days' => intdiv($seconds, self::SECONDS_PER_DAY),
		];
	}//end phase()
}//end class
