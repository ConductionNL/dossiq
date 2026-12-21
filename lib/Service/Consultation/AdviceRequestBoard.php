<?php

/**
 * Dossiq AdviceRequestBoard.
 *
 * The Dashboard's "Open advice requests" widget (board DqDashboard,
 * "Openstaande adviesaanvragen"; dossiq#5290): the waiting advice requests
 * addressed to the reader's teams on cases the reader may read, how many are
 * past their deadline and the three nearest deadlines; for a coordinator also,
 * per advisory body over the bottleneck window, the average response time, the
 * on-time share and whether its late share is past the bottleneck threshold.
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\AdviceRequestBoardInterface;
use OCA\Dossiq\Kernel\Contracts\PrimaryTeamServiceInterface;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Term\DayCount;
use OCP\IUser;
use Override;

/**
 * The advice request figures for the reader's teams.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */
class AdviceRequestBoard implements AdviceRequestBoardInterface {

	/**
	 * The number of nearest deadlines the widget lists.
	 */
	private const NEAREST = 3;

	/**
	 * Constructor.
	 *
	 * @param ConsultationRepository       $repository The stored advice requests.
	 * @param ConsultationTerms            $terms      The Adviseringsbeheer settings, applied.
	 * @param PrimaryTeamServiceInterface  $teams      The reader's teams.
	 * @param ConsultationTaskListing|null $tasks      The consultations from their tasks (advice-onto-task 4.3).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConsultationRepository $repository,
		private readonly ConsultationTerms $terms,
		private readonly PrimaryTeamServiceInterface $teams,
		private readonly ?ConsultationTaskListing $tasks = null,
	) {
	}//end __construct()

	/**
	 * The open advice requests of the reader's teams, and per advisory body the figures for a coordinator.
	 *
	 * @param IUser         $user        The reader.
	 * @param callable|null $mayRead     Keeps a request on a case the reader may read.
	 * @param bool          $coordinator Whether the per-body figures are included.
	 *
	 * @return array<string, mixed> `teams`, `open`, `overdue`, `nearest`, `coordinator`, `bodies`, `bottlenecks` and `hasBottleneck`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	#[Override]
	public function board(IUser $user, ?callable $mayRead, bool $coordinator): array {
		$waiting = ($this->tasks?->waiting() ?? $this->repository->getWaitingConsultations());
		if ($mayRead !== null) {
			$waiting = array_values(array_filter($waiting, $mayRead));
		}

		$today  = (new DateTimeImmutable('today'))->format('Y-m-d');
		$answer = self::teamFigures(waiting: $waiting, teams: $this->teams->teamsOf(user: $user), today: $today);

		$answer['coordinator'] = $coordinator;
		$figures = ['bodies' => [], 'bottlenecks' => [], 'hasBottleneck' => false];
		if ($coordinator === true) {
			$figures = $this->coordinatorFigures(waiting: $waiting, today: $today);
		}

		return ($answer + $figures);
	}//end board()

	/**
	 * The coordinator's per-body figures and bottleneck signals over the bottleneck window.
	 *
	 * @param array<int, array<string, mixed>> $waiting The waiting requests the reader may read.
	 * @param string                           $today   Today as Y-m-d.
	 *
	 * @return array<string, mixed> `bodies`, `bottlenecks` and `hasBottleneck`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	private function coordinatorFigures(array $waiting, string $today): array {
		$days   = ConsultationTerms::BOTTLENECK_WINDOW_DAYS;
		$twice  = ($this->tasks?->recent(days: 2 * $days) ?? $this->repository->getRecentConsultations(days: 2 * $days));
		$since  = (new DateTimeImmutable($today))->modify('-' . $days . ' days')->format('Y-m-d');
		$recent = array_values(
			array_filter($twice, static fn (array $request): bool => substr((string)($request['createdAt'] ?? ''), 0, 10) >= $since)
		);

		$bodies      = self::bodyFigures(report: $this->terms->bottlenecks(consultations: $recent), recent: $recent, today: $today);
		$bottlenecks = self::bottleneckSignals(bodies: $bodies, waiting: $waiting, requests: $twice, window: ['today' => $today, 'since' => $since]);

		return ['bodies' => $bodies, 'bottlenecks' => $bottlenecks, 'hasBottleneck' => ($bottlenecks !== [])];
	}//end coordinatorFigures()

	/**
	 * The department advice inbox: one page of the reader's teams' open advice requests.
	 *
	 * Each row's `id` is its case, so opening a row opens the case the advice is asked on, and
	 * `caseIdentifier` its case number; the request itself is `consultationId`. Search matches the number, subject, requester
	 * and advisory body; `status` keeps one status; `order` sorts on one field, else the
	 * nearest deadline leads.
	 *
	 * @param IUser                $user    The reader.
	 * @param callable|null        $mayRead Keeps a request on a case the reader may read.
	 * @param array<string, mixed> $query   `search`, `status`, `orderField`, `orderDirection`, `page`, `limit`.
	 *
	 * @return array<string, mixed> `{results, total, page, pages, teams}`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	#[Override]
	public function inbox(IUser $user, ?callable $mayRead, array $query): array {
		$waiting = ($this->tasks?->waiting() ?? $this->repository->getWaitingConsultations());
		if ($mayRead !== null) {
			$waiting = array_values(array_filter($waiting, $mayRead));
		}

		$teams = $this->teams->teamsOf(user: $user);
		$rows  = self::teamRows(waiting: $waiting, teams: $teams, today: (new DateTimeImmutable('today'))->format('Y-m-d'));

		$page = self::inboxPage(rows: $rows, teams: $teams, query: $query);
		foreach ($page['results'] as $index => $row) {
			$page['results'][$index]['caseIdentifier'] = $this->repository->caseIdentifier(caseId: (string)$row['id']);
		}

		return $page;
	}//end inbox()

	/**
	 * One page of inbox rows, searched, filtered and sorted.
	 *
	 * @param array<int, array<string, mixed>> $rows  The team rows, nearest deadline first.
	 * @param array<int, array<string, mixed>> $teams The reader's teams.
	 * @param array<string, mixed>             $query `search`, `status`, `orderField`, `orderDirection`, `page`, `limit`.
	 *
	 * @return array<string, mixed> `{results, total, page, pages, teams}`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public static function inboxPage(array $rows, array $teams, array $query): array {
		$inbox = new AdviceInboxRows();
		$rows = $inbox->sortedRows(rows: $inbox->filteredRows(rows: $rows, query: $query), query: $query);

		return $inbox->pageOf(rows: $rows, query: $query) + [
			'teams' => array_values(array_map(static fn (array $team): string => $team['name'], $teams)),
		];
	}//end inboxPage()

	/**
	 * The open advice requests of the reader's teams: how many, how many late, and the nearest deadlines.
	 *
	 * @param array<int, array<string, mixed>> $waiting The waiting requests the reader may read.
	 * @param array<int, array<string, mixed>> $teams   The reader's teams (`name`, `groupId`, `groupIds`).
	 * @param string                           $today   Today as Y-m-d.
	 *
	 * @return array<string, mixed> `teams`, `open`, `overdue` and `nearest`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public static function teamFigures(array $waiting, array $teams, string $today): array {
		$rows    = self::teamRows(waiting: $waiting, teams: $teams, today: $today);
		$overdue = count(array_filter($rows, static fn (array $row): bool => $row['state'] === 'late'));

		return [
			'teams'   => array_values(array_map(static fn (array $team): string => $team['name'], $teams)),
			'open'    => count($rows),
			'overdue' => $overdue,
			'nearest' => array_slice($rows, 0, self::NEAREST),
		];
	}//end teamFigures()

	/**
	 * Every open advice request addressed to the reader's teams, nearest deadline first (so the late ones lead).
	 *
	 * A request is the team's when its advisory body is one of the team's groups, or names the team.
	 *
	 * @param array<int, array<string, mixed>> $waiting The waiting requests the reader may read.
	 * @param array<int, array<string, mixed>> $teams   The reader's teams (`name`, `groupId`, `groupIds`).
	 * @param string                           $today   Today as Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public static function teamRows(array $waiting, array $teams, string $today): array {
		$groupIds = array_merge(...array_map(static fn (array $team): array => array_merge([$team['groupId']], ($team['groupIds'] ?? [])), $teams));
		$names    = array_map(static fn (array $team): string => mb_strtolower(trim($team['name'])), $teams);

		$mine = array_values(
			array_filter(
				$waiting,
				static fn (array $request): bool => in_array((string)($request['advisoryBodyId'] ?? ''), $groupIds, true) === true
					|| in_array(mb_strtolower(trim((string)($request['adviceAuthority'] ?? ''))), $names, true) === true
			)
		);

		usort($mine, self::byLatestResponse(...));

		return array_map(static fn (array $request): array => self::row(request: $request, today: $today), $mine);
	}//end teamRows()

	/**
	 * Orders two requests by latest response date, the ones without a date last.
	 *
	 * @param array<string, mixed> $first  One request.
	 * @param array<string, mixed> $second Another request.
	 *
	 * @return int The comparison.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	private static function byLatestResponse(array $first, array $second): int {
		$one = (string)($first['latestResponseDate'] ?? '');
		$two = (string)($second['latestResponseDate'] ?? '');
		if ($one === '' || $two === '') {
			return (($one === '') <=> ($two === ''));
		}

		return strcmp($one, $two);
	}//end byLatestResponse()

	/**
	 * Per advisory body: the bottleneck row with the average response time and the on-time share added.
	 *
	 * @param array{bodies: array<int, array<string, mixed>>, threshold?: float, windowDays?: int} $report The bottleneck report (its bodies).
	 * @param array<int, array<string, mixed>>                                               $recent The requests of the window.
	 * @param string                                                                         $today  Today as Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> The rows, flagged bodies first, then by late share.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public static function bodyFigures(array $report, array $recent, string $today): array {
		$tallies  = new AdviceBodyTallies();
		$answered = $tallies->tallies(recent: $recent, today: $today);
		$rows     = array_map(
			static fn (array $row): array => $tallies->withTally(row: $row, tally: ($answered[$row['adviceAuthority']] ?? null)),
			$report['bodies']
		);

		usort(
			$rows,
			static fn (array $first, array $second): int => [$second['flagged'], $second['lateShare']] <=> [$first['flagged'], $first['lateShare']]
		);

		return $rows;
	}//end bodyFigures()

	/**
	 * The coordinator's signal per flagged advisory body: its overdue requests and its response time now against the window before.
	 *
	 * @param array<int, array<string, mixed>>  $bodies   The per-body rows of {@see bodyFigures()}.
	 * @param array<int, array<string, mixed>>  $waiting  The waiting requests the reader may read.
	 * @param array<int, array<string, mixed>>  $requests The requests of the last two windows.
	 * @param array{today: string, since: string} $window Today and the first day of the current window, Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> One row per flagged body: `adviceAuthority`, `overdue`, `averageDays`, `previousAverageDays`, `rising`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 */
	public static function bottleneckSignals(array $bodies, array $waiting, array $requests, array $window): array {
		$before = self::earlierAverages(requests: $requests, window: $window);
		$signals = [];
		foreach ($bodies as $row) {
			if ($row['flagged'] !== true) {
				continue;
			}

			$body    = $row['adviceAuthority'];
			$overdue = self::overdueCount(waiting: $waiting, body: $body, today: $window['today']);

			$signals[] = self::signalRow(row: $row, overdue: $overdue, previous: ($before[$body] ?? null));
		}//end foreach

		return $signals;
	}//end bottleneckSignals()

	/**
	 * One flagged body's signal.
	 *
	 * @param array<string, mixed> $row      The body's figures.
	 * @param int                  $overdue  Its overdue requests.
	 * @param mixed                $previous Its average response days in the window before, or null.
	 *
	 * @return array<string, mixed> The signal row.
	 */
	private static function signalRow(array $row, int $overdue, mixed $previous): array {
		return [
			'adviceAuthority'     => $row['adviceAuthority'],
			'overdue'             => $overdue,
			'averageDays'         => $row['averageDays'],
			'previousAverageDays' => ($previous ?? '–'),
			'rising'              => ($row['averageDays'] !== null && $previous !== null && $row['averageDays'] > $previous),
		];
	}//end signalRow()

	/**
	 * The average response days per advisory body in the window before the current one.
	 *
	 * @param array<int, array<string, mixed>>    $requests The requests of the last two windows.
	 * @param array{today: string, since: string} $window   Today and the first day of the current window, Y-m-d.
	 *
	 * @return array<string, mixed> The average days, keyed by advisory body.
	 */
	private static function earlierAverages(array $requests, array $window): array {
		$earlier = array_values(
			array_filter($requests, static fn (array $request): bool => substr((string)($request['createdAt'] ?? ''), 0, 10) < $window['since'])
		);
		$before  = [];
		foreach (self::bodyFigures(report: ['bodies' => self::bodiesOf(requests: $earlier)], recent: $earlier, today: $window['today']) as $row) {
			$before[$row['adviceAuthority']] = $row['averageDays'];
		}

		return $before;
	}//end earlierAverages()

	/**
	 * How many waiting requests of an advisory body are past their latest response date.
	 *
	 * @param array<int, array<string, mixed>> $waiting The waiting requests.
	 * @param string                           $body    The advisory body.
	 * @param string                           $today   Today, Y-m-d.
	 *
	 * @return int The overdue count.
	 */
	private static function overdueCount(array $waiting, string $body, string $today): int {
		return count(
			array_filter(
				$waiting,
				static fn (array $request): bool => trim((string)($request['adviceAuthority'] ?? '')) === $body
					&& (string)($request['latestResponseDate'] ?? '') !== ''
					&& (string)$request['latestResponseDate'] < $today
			)
		);
	}//end overdueCount()

	/**
	 * A bottleneck-shaped row per advisory body named in the requests, for averaging an earlier window.
	 *
	 * @param array<int, array<string, mixed>> $requests The requests.
	 *
	 * @return array<int, array<string, mixed>> One row per body.
	 */
	private static function bodiesOf(array $requests): array {
		$bodies = [];
		foreach ($requests as $request) {
			$body = trim((string)($request['adviceAuthority'] ?? ''));
			if ($body !== '') {
				$bodies[$body] = ['adviceAuthority' => $body, 'total' => 0, 'late' => 0, 'lateShare' => 0.0, 'flagged' => false];
			}
		}

		return array_values($bodies);
	}//end bodiesOf()

	/**
	 * One request as the widget lists it.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param string               $today   Today as Y-m-d.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function row(array $request, string $today): array {
		$deadline = (string)($request['latestResponseDate'] ?? '');
		$state    = 'onTime';
		if ($deadline !== '' && $deadline < $today) {
			$state = 'late';
		}

		return [
			'id'                 => (string)($request['id'] ?? ($request['@self']['id'] ?? '')),
			'consultationNumber' => (string)($request['consultationNumber'] ?? ''),
			'subject'            => (string)($request['subject'] ?? ''),
			'adviceAuthority'    => (string)($request['adviceAuthority'] ?? ''),
			'applicant'          => (string)($request['applicant'] ?? ''),
			'priority'           => (string)($request['priority'] ?? ''),
			'status'             => (string)($request['status'] ?? ''),
			'parentCase'         => (string)($request['parentCase'] ?? ''),
			'deadline'           => $deadline,
			'state'              => $state,
		];
	}//end row()
}//end class
