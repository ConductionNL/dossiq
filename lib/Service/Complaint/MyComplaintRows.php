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
	 * @param array<string, mixed> $case        The case.
	 * @param DateTimeImmutable    $today       Today at midnight.
	 * @param Closure              $workingDays The working day counter.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function row(array $case, DateTimeImmutable $today, Closure $workingDays): array {
		$id = self::idOf(case: $case);
		$deadline = self::dayOf(value: ($case['deadline'] ?? null), today: $today);
		$daysLeft = null;
		if ($deadline !== null) {
			$daysLeft = self::signedWorkingDays(today: $today, deadline: $deadline, workingDays: $workingDays);
		}

		return [
			'id' => $id,
			'identifier' => trim((string)($case['identifier'] ?? '')),
			'title' => trim((string)($case['title'] ?? '')),
			'category' => self::propertyOf(case: $case, name: ComplaintCaseRows::CATEGORY_PROPERTY),
			'deadline' => $deadline?->format('Y-m-d') ?? '',
			'workingDaysLeft' => $daysLeft,
			'state' => self::stateOf(deadline: $deadline, today: $today, daysLeft: $daysLeft),
			'routeName' => 'CaseDetail',
			'routeId' => $id,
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
		if ($deadline >= $today) {
			$left = $workingDays($today, $deadline);

			return is_int($left) === true ? $left : null;
		}

		$late = $workingDays($deadline, $today);

		return is_int($late) === true ? -$late : null;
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
	 * A date value as its day, or null when it holds none.
	 *
	 * @param mixed             $value The stored value.
	 * @param DateTimeImmutable $today Today, whose time zone the day is read in.
	 *
	 * @return DateTimeImmutable|null The day at midnight.
	 */
	private static function dayOf(mixed $value, DateTimeImmutable $today): ?DateTimeImmutable {
		$day = substr(trim((string)(is_scalar($value) === true ? $value : '')), 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return null;
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day, $today->getTimezone());

		return ($parsed === false) ? null : $parsed;
	}//end dayOf()

	/**
	 * A case property's value as text, as the case stores it: a list of `{name, value}` answers.
	 *
	 * @param array<string, mixed> $case The case.
	 * @param string               $name The property's name.
	 *
	 * @return string The value, trimmed; '' when the case holds none or a non-scalar.
	 */
	private static function propertyOf(array $case, string $name): string {
		foreach ((array)($case['properties'] ?? []) as $entry) {
			if (is_array($entry) === true && ($entry['name'] ?? null) === $name) {
				$value = ($entry['value'] ?? null);

				return is_scalar($value) === true ? trim((string)$value) : '';
			}
		}

		return '';
	}//end propertyOf()

	/**
	 * A case's id: its own field, else the one OpenRegister keeps under @self.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The id; '' when it has none.
	 */
	private static function idOf(array $case): string {
		$id = ($case['id'] ?? null);
		if (is_string($id) === false || $id === '') {
			$id = ($case['@self']['id'] ?? '');
		}

		return (string)$id;
	}//end idOf()
}//end class
