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
	 * The inbox fields a reader may sort on besides the deadline.
	 *
	 * @var string[]
	 */
	private const SORTABLE = ['consultationNumber', 'subject', 'applicant', 'adviceAuthority', 'status', 'priority'];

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

		$answer['coordinator']   = $coordinator;
		$answer['bodies']        = [];
		$answer['bottlenecks']   = [];
		$answer['hasBottleneck'] = false;
		if ($coordinator === true) {
			$days   = ConsultationTerms::BOTTLENECK_WINDOW_DAYS;
			$twice  = ($this->tasks?->recent(days: 2 * $days) ?? $this->repository->getRecentConsultations(days: 2 * $days));
			$since  = (new DateTimeImmutable($today))->modify('-' . $days . ' days')->format('Y-m-d');
			$recent = array_values(
				array_filter($twice, static fn (array $request): bool => substr((string)($request['createdAt'] ?? ''), 0, 10) >= $since)
			);

			$answer['bodies']        = self::bodyFigures(
				report: $this->terms->bottlenecks(consultations: $recent),
				recent: $recent,
				today: $today
			);
			$answer['bottlenecks']   = self::bottleneckSignals(
				bodies: $answer['bodies'],
				waiting: $waiting,
				requests: $twice,
				window: ['today' => $today, 'since' => $since]
			);
			$answer['hasBottleneck'] = ($answer['bottlenecks'] !== []);
		}//end if

		return $answer;
	}//end board()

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
		$rows = self::sortedRows(rows: self::filteredRows(rows: $rows, query: $query), query: $query);

		return self::pageOf(rows: $rows, query: $query) + [
			'teams' => array_values(array_map(static fn (array $team): string => $team['name'], $teams)),
		];
	}//end inboxPage()

	/**
	 * The rows that match the search text and the status of the query.
	 *
	 * @param array<int, array<string, mixed>> $rows  The team rows.
	 * @param array<string, mixed>             $query `search` and `status`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function filteredRows(array $rows, array $query): array {
		$filter = [
			'search' => mb_strtolower(trim((string)($query['search'] ?? ''))),
			'status' => trim((string)($query['status'] ?? '')),
		];

		return array_values(array_filter($rows, static fn (array $row): bool => self::matches(row: $row, filter: $filter)));
	}//end filteredRows()

	/**
	 * Whether a row has the filter's status and holds its search text.
	 *
	 * @param array<string, mixed>  $row    The inbox row.
	 * @param array<string, string> $filter The lower-cased `search` and the `status`.
	 *
	 * @return bool
	 */
	private static function matches(array $row, array $filter): bool {
		if ($filter['status'] !== '' && $row['status'] !== $filter['status']) {
			return false;
		}

		$text = mb_strtolower(implode(' ', [$row['consultationNumber'], $row['subject'], $row['applicant'], $row['adviceAuthority']]));

		return $filter['search'] === '' || str_contains($text, $filter['search']) === true;
	}//end matches()

	/**
	 * The rows in the order the query asks for.
	 *
	 * @param array<int, array<string, mixed>> $rows  The team rows.
	 * @param array<string, mixed>             $query `orderField` and `orderDirection`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sortedRows(array $rows, array $query): array {
		$field = (string)($query['orderField'] ?? '');
		if ($field === 'latestResponseDate') {
			$field = 'deadline';
		}

		if ($field !== '' && $field !== 'deadline' && in_array($field, self::SORTABLE, true) === true) {
			usort($rows, static fn (array $first, array $second): int => strcmp((string)$first[$field], (string)$second[$field]));
		}

		if (strtolower((string)($query['orderDirection'] ?? 'asc')) === 'desc') {
			$rows = array_reverse($rows);
		}

		return $rows;
	}//end sortedRows()

	/**
	 * One page of the rows, with the totals.
	 *
	 * @param array<int, array<string, mixed>> $rows  The filtered and sorted rows.
	 * @param array<string, mixed>             $query `page` and `limit`.
	 *
	 * @return array<string, mixed> `{results, total, page, pages}`.
	 */
	private static function pageOf(array $rows, array $query): array {
		$limit = max(1, min(500, (int)($query['limit'] ?? 20)));
		$total = count($rows);
		$pages = max(1, (int)ceil($total / $limit));
		$page  = max(1, min($pages, (int)($query['page'] ?? 1)));
		$slice = array_slice($rows, ($page - 1) * $limit, $limit);

		return [
			'results' => array_map(
				static fn (array $row): array => (['id' => $row['parentCase'], 'consultationId' => $row['id'], 'latestResponseDate' => $row['deadline']] + $row),
				$slice
			),
			'total'   => $total,
			'page'    => $page,
			'pages'   => $pages,
		];
	}//end pageOf()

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
		$groupIds = [];
		$names    = [];
		foreach ($teams as $team) {
			$groupIds = array_merge($groupIds, [$team['groupId']], ($team['groupIds'] ?? []));
			$names[]  = mb_strtolower(trim($team['name']));
		}

		$mine = array_values(
			array_filter(
				$waiting,
				static fn (array $request): bool => in_array((string)($request['advisoryBodyId'] ?? ''), $groupIds, true) === true
					|| in_array(mb_strtolower(trim((string)($request['adviceAuthority'] ?? ''))), $names, true) === true
			)
		);

		usort(
			$mine,
			static function (array $first, array $second): int {
				$one = (string)($first['latestResponseDate'] ?? '');
				$two = (string)($second['latestResponseDate'] ?? '');
				if ($one === '' || $two === '') {
					return (($one === '') <=> ($two === ''));
				}

				return strcmp($one, $two);
			}
		);

		return array_map(static fn (array $request): array => self::row(request: $request, today: $today), $mine);
	}//end teamRows()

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
		$answered = self::tallies(recent: $recent, today: $today);
		$rows     = array_map(
			static fn (array $row): array => self::withTally(row: $row, tally: ($answered[$row['adviceAuthority']] ?? null)),
			$report['bodies']
		);

		usort(
			$rows,
			static fn (array $first, array $second): int => [$second['flagged'], $second['lateShare']] <=> [$first['flagged'], $first['lateShare']]
		);

		return $rows;
	}//end bodyFigures()

	/**
	 * Per advisory body: the days, the count and the on-time count of its requests closed by today.
	 *
	 * @param array<int, array<string, mixed>> $recent The requests of the window.
	 * @param string                           $today  Today as Y-m-d.
	 *
	 * @return array<string, array{days: int, count: int, onTime: int}>
	 */
	private static function tallies(array $recent, string $today): array {
		$answered = [];
		foreach ($recent as $request) {
			$closed = self::closedRequest(request: $request, today: $today);
			if ($closed === null) {
				continue;
			}

			$body = $closed['body'];
			$answered[$body] ??= ['days' => 0, 'count' => 0, 'onTime' => 0];
			$answered[$body]['days'] += (new DayCount())->between(from: new DateTimeImmutable($closed['created']), to: new DateTimeImmutable($closed['closed']));
			$answered[$body]['count']++;
			if ($closed['deadline'] === '' || $closed['closed'] <= $closed['deadline']) {
				$answered[$body]['onTime']++;
			}
		}

		return $answered;
	}//end tallies()

	/**
	 * The body, creation day, closing day and deadline of a request closed by today; null when it is not.
	 *
	 * @param array<string, mixed> $request The advice request.
	 * @param string               $today   Today as Y-m-d.
	 *
	 * @return array{body: string, created: string, closed: string, deadline: string}|null
	 */
	private static function closedRequest(array $request, string $today): array|null {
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
	 */
	private static function withTally(array $row, array|null $tally): array {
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
		$earlier = array_values(
			array_filter($requests, static fn (array $request): bool => substr((string)($request['createdAt'] ?? ''), 0, 10) < $window['since'])
		);
		$before  = [];
		foreach (self::bodyFigures(report: ['bodies' => self::bodiesOf(requests: $earlier)], recent: $earlier, today: $window['today']) as $row) {
			$before[$row['adviceAuthority']] = $row['averageDays'];
		}

		$signals = [];
		foreach ($bodies as $row) {
			if ($row['flagged'] !== true) {
				continue;
			}

			$body    = $row['adviceAuthority'];
			$overdue = count(
				array_filter(
					$waiting,
					static fn (array $request): bool => trim((string)($request['adviceAuthority'] ?? '')) === $body
						&& (string)($request['latestResponseDate'] ?? '') !== ''
						&& (string)$request['latestResponseDate'] < $window['today']
				)
			);

			$previous  = ($before[$body] ?? null);
			$signals[] = [
				'adviceAuthority'     => $body,
				'overdue'             => $overdue,
				'averageDays'         => $row['averageDays'],
				'previousAverageDays' => ($previous ?? '–'),
				'rising'              => ($row['averageDays'] !== null && $previous !== null && $row['averageDays'] > $previous),
			];
		}//end foreach

		return $signals;
	}//end bottleneckSignals()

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
