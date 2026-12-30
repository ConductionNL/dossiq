<?php

/**
 * Dossiq AdviceBodyTallies.
 *
 * Per advisory body: the requests closed in a window, tallied for the bottleneck figures.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Service\Term\DayCount;

/**
 * The response-time tally of the advisory bodies.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */
class AdviceBodyTallies {

	/**
	 * Per advisory body: the days, the count and the on-time count of its requests closed by today.
	 *
	 * @param array<int, array<string, mixed>> $recent The requests of the window.
	 * @param string                           $today  Today as Y-m-d.
	 *
	 * @return array<string, array{days: int, count: int, onTime: int}>
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public function tallies(array $recent, string $today): array {
		$answered = [];
		foreach ($recent as $request) {
			$closed = $this->closedRequest(request: $request, today: $today);
			if ($closed !== null) {
				$answered[$closed['body']] = $this->added(tally: ($answered[$closed['body']] ?? null), closed: $closed);
			}
		}

		return $answered;
	}//end tallies()

	/**
	 * A body's tally with one more closed request counted in.
	 *
	 * @param array{days: int, count: int, onTime: int}|null                               $tally  The tally so far, null for the first.
	 * @param array{body: string, created: string, closed: string, deadline: string} $closed The closed request.
	 *
	 * @return array{days: int, count: int, onTime: int}
	 */
	private function added(array|null $tally, array $closed): array {
		$tally ??= ['days' => 0, 'count' => 0, 'onTime' => 0];
		$tally['days'] += (new DayCount())->between(from: new DateTimeImmutable($closed['created']), to: new DateTimeImmutable($closed['closed']));
		$tally['count']++;
		if ($closed['deadline'] === '' || $closed['closed'] <= $closed['deadline']) {
			$tally['onTime']++;
		}

		return $tally;
	}//end added()

	/**
	 * The body, creation day, closing day and deadline of a request closed by today; null when it is not.
	 *
	 * @param array<string, mixed> $request The advice request.
	 * @param string               $today   Today as Y-m-d.
	 *
	 * @return array{body: string, created: string, closed: string, deadline: string}|null
	 */
	private function closedRequest(array $request, string $today): array|null {
		$body    = trim((string)($request['adviceAuthority'] ?? ''));
		$created = substr((string)($request['createdAt'] ?? ''), 0, 10);
		$closed  = substr((string)($request['closedAt'] ?? ''), 0, 10);
		if ($body === '' || $created === '' || $closed === '' || $closed > $today) {
			return null;
		}

		return ['body' => $body, 'created' => $created, 'closed' => $closed, 'deadline' => (string)($request['latestResponseDate'] ?? '')];
	}//end closedRequest()

	/**
	 * A bottleneck row with its average response time and on-time share added.
	 *
	 * @param array<string, mixed>                                    $row   The bottleneck row of one body.
	 * @param array{days: int, count: int, onTime: int}|null          $tally The body's closed requests, null when it has none.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public function withTally(array $row, array|null $tally): array {
		$row['answered']         = ($tally['count'] ?? 0);
		$row['averageDays']      = null;
		$row['onTimePercent']    = null;
		$row['lateSharePercent'] = (int)round(100 * $row['lateShare']);
		if ($tally !== null) {
			$row['averageDays']   = round($tally['days'] / $tally['count'], 1);
			$row['onTimePercent'] = (int)round(100 * $tally['onTime'] / $tally['count']);
		}

		return $row;
	}//end withTally()
}//end class
