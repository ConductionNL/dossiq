<?php

/**
 * Dossiq MyComplaintRows.
 *
 * The reader's open complaints as the "My complaints" dashboard tile draws them
 * (board DqDashboard, "Meer tegels en hun lege standen"): one row per open
 * complaint case with its category and deadline, the working days left, and the
 * three counts the tile heads with: open, late, and due within five working
 * days. Pure: the working days come from the counter the caller hands in, which
 * reads the organisation's calendar.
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use Closure;
use DateTimeImmutable;

/**
 * Turns open complaint cases into the tile's rows and counts.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */
class MyComplaintRows {
	/**
	 * A complaint is due soon while this many working days or fewer are left.
	 */
	public const DUE_SOON_WORKING_DAYS = 5;

	/**
	 * The deadline states a row carries.
	 */
	public const STATE_LATE = 'late';
	public const STATE_DUE_SOON = 'dueSoon';
	public const STATE_ON_TIME = 'onTime';
	public const STATE_NO_DEADLINE = 'noDeadline';

	/**
	 * The order the states sort in: late first, then due soon, then the rest.
	 *
	 * @var array<string, int>
	 */
	private const STATE_ORDER = [
		self::STATE_LATE => 0,
		self::STATE_DUE_SOON => 1,
		self::STATE_ON_TIME => 2,
		self::STATE_NO_DEADLINE => 3,
	];

	/**
	 * Constructor.
	 *
	 * @param ComplaintCaseRows $complaintRows Reads a complaint case's id, category and deadline.
	 */
	public function __construct(
		private readonly ComplaintCaseRows $complaintRows = new ComplaintCaseRows(),
	) {
	}//end __construct()

	/**
	 * The rows and counts of the reader's open complaints.
	 *
	 * @param list<array<string, mixed>> $cases       The reader's open complaint cases.
	 * @param DateTimeImmutable          $today       Today, in the reader's time zone.
	 * @param Closure                    $workingDays Counts the working days from the first day to the second,
	 *                                                the first before or on the second:
	 *                                                fn(DateTimeImmutable, DateTimeImmutable): ?int, null when
	 *                                                the calendar does not answer.
	 *
	 * @return array{open: int, late: int, dueSoon: int, items: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
	 */
	public function build(array $cases, DateTimeImmutable $today, Closure $workingDays): array {
		$today = $today->setTime(0, 0);
		$items = [];
		foreach ($cases as $case) {
			$items[] = $this->row(case: $case, today: $today, workingDays: $workingDays);
		}

		usort($items, static fn (array $a, array $b): int => self::compare(a: $a, b: $b));

		$counts = array_count_values(array_column($items, 'state'));

		return [
			'open' => count($items),
			'late' => (int)($counts[self::STATE_LATE] ?? 0),
			'dueSoon' => (int)($counts[self::STATE_DUE_SOON] ?? 0),
			'items' => $items,
		];
	}//end build()

	/**
	 * One complaint's row.
	 *
	 * The id, category and deadline are read as the complaint patterns read
	 * them ({@see ComplaintCaseRows::complaints()}), so the tile and the
	 * patterns agree on what a complaint's category and deadline are.
	 *
	 * @param array<string, mixed> $case        The case.
	 * @param DateTimeImmutable    $today       Today at midnight.
	 * @param Closure              $workingDays The working day counter.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $case, DateTimeImmutable $today, Closure $workingDays): array {
		$complaint = $this->complaintRows->complaints(cases: [$case])[0];
		$deadline = self::dayOf(value: $complaint['afhandelDeadline'], today: $today);
		$daysLeft = null;
		$deadlineDay = '';
		if ($deadline !== null) {
			$daysLeft = self::signedWorkingDays(today: $today, deadline: $deadline, workingDays: $workingDays);
			$deadlineDay = $deadline->format('Y-m-d');
		}

		return [
			'id' => $complaint['id'],
			'identifier' => trim((string)($case['identifier'] ?? '')),
			'title' => trim((string)($case['title'] ?? '')),
			'category' => $complaint['category'],
			'deadline' => $deadlineDay,
			'workingDaysLeft' => $daysLeft,
			'state' => self::stateOf(deadline: $deadline, today: $today, daysLeft: $daysLeft),
			'routeName' => 'CaseDetail',
			'routeId' => $complaint['id'],
		];
	}//end row()

	/**
	 * The working days from today to the deadline, negative once it has passed.
	 *
	 * @param DateTimeImmutable $today       Today at midnight.
	 * @param DateTimeImmutable $deadline    The deadline day.
	 * @param Closure           $workingDays The working day counter.
	 *
	 * @return int|null The working days, or null when the calendar did not answer.
	 */
	private static function signedWorkingDays(DateTimeImmutable $today, DateTimeImmutable $deadline, Closure $workingDays): ?int {
		$sign = 1;
		$counted = null;
		if ($deadline >= $today) {
			$counted = $workingDays($today, $deadline);
		}

		if ($deadline < $today) {
			$sign = -1;
			$counted = $workingDays($deadline, $today);
		}

		if (is_int($counted) === false) {
			return null;
		}

		return ($sign * $counted);
	}//end signedWorkingDays()

	/**
	 * The deadline state: late from the day after the deadline, due soon while
	 * five working days or fewer are left.
	 *
	 * A deadline whose working days could not be counted is still late once it
	 * has passed; whether it is due soon is then unknown, so it reads on time
	 * rather than claiming an urgency nobody computed.
	 *
	 * @param DateTimeImmutable|null $deadline The deadline day.
	 * @param DateTimeImmutable      $today    Today at midnight.
	 * @param int|null               $daysLeft The working days left.
	 *
	 * @return string One of the STATE_ constants.
	 */
	private static function stateOf(?DateTimeImmutable $deadline, DateTimeImmutable $today, ?int $daysLeft): string {
		if ($deadline === null) {
			return self::STATE_NO_DEADLINE;
		}

		if ($deadline < $today) {
			return self::STATE_LATE;
		}

		if ($daysLeft !== null && $daysLeft <= self::DUE_SOON_WORKING_DAYS) {
			return self::STATE_DUE_SOON;
		}

		return self::STATE_ON_TIME;
	}//end stateOf()

	/**
	 * Late first, then by deadline, earliest first; no deadline last.
	 *
	 * @param array<string, mixed> $a A row.
	 * @param array<string, mixed> $b Another row.
	 *
	 * @return int The order.
	 */
	private static function compare(array $a, array $b): int {
		$byState = (self::STATE_ORDER[$a['state']] <=> self::STATE_ORDER[$b['state']]);
		if ($byState !== 0) {
			return $byState;
		}

		return strcmp((string)$a['deadline'], (string)$b['deadline']);
	}//end compare()

	/**
	 * A stored date as its day, or null when it holds none.
	 *
	 * @param string            $value The stored value: a date, or a date and time.
	 * @param DateTimeImmutable $today Today, whose time zone the day is read in.
	 *
	 * @return DateTimeImmutable|null The day at midnight.
	 */
	private static function dayOf(string $value, DateTimeImmutable $today): ?DateTimeImmutable {
		$day = substr($value, 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return null;
		}

		$parsed = date_create_immutable_from_format('!Y-m-d', $day, $today->getTimezone());
		if ($parsed === false) {
			return null;
		}

		return $parsed;
	}//end dayOf()
}//end class
