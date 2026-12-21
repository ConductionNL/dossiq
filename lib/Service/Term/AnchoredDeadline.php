<?php

/**
 * Dossiq AnchoredDeadline.
 *
 * A case deadline counted from dates on the case rather than from its start
 * date. A case type declares the rule as `deadlineRule`: a list of `terms`,
 * each an anchor (a case field or an answered case property), a signed ISO
 * 8601 offset and a label, and optionally `opensAt`, the start of a window in
 * the same shape. The deadline is the earliest term whose anchor holds a
 * date. A window around one date is one term plus `opensAt`; "eight days
 * after adoption, at the latest twelve months after the end of the year" is
 * two terms.
 *
 * A rule that sets `rollToWorkingDay: true` moves each term's end date off a
 * Saturday, a Sunday or a recognised holiday (Algemene termijnenwet art. 1)
 * through the one roll every term site makes,
 * {@see TermTimerServiceInterface::rollTermEndFor()}. Without the flag the
 * dates stay in calendar days, as the Hrw 20 registration window is read. The
 * window start is an opening edge, not a term end, and never rolls.
 *
 * Nothing is read or stored: the rule and the case are handed in, and the
 * calendar is the timer service's.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use Throwable;

/**
 * Computes a deadline, a window start and the rows that explain them from a case type's rule.
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
class AnchoredDeadline {

	/**
	 * Constructor.
	 *
	 * @param TermTimerServiceInterface|null $calendar The term-end roll; without it a
	 *        rule that asks for the roll keeps its calendar-day dates.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function __construct(
		private readonly ?TermTimerServiceInterface $calendar = null,
	) {
	}//end __construct()

	/**
	 * Whether a case type's rule declares at least one term.
	 *
	 * @param mixed $rule The case type's `deadlineRule`.
	 *
	 * @return bool True when there is something to compute.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function isDeclared(mixed $rule): bool {
		return $this->termsOf(rule: $rule) !== [];
	}//end isDeclared()

	/**
	 * The deadline, the window start and the basis for one case.
	 *
	 * @param array<string, mixed> $rule The case type's `deadlineRule`.
	 * @param array<string, mixed> $case The case as it will be saved.
	 *
	 * @return array{deadline: string, opensAt: string, basis: array<int, array<string, mixed>>}
	 *         `deadline` is empty while no term's anchor holds a date.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function compute(array $rule, array $case): array {
		$opens = $this->opensRows(rule: $rule, case: $case);
		$basis = self::markDeciding(basis: array_merge($opens, $this->termRows(rule: $rule, case: $case)));

		return [
			'deadline' => self::decidingDate(basis: $basis),
			'opensAt' => ($opens[0]['date'] ?? ''),
			'basis' => $basis,
		];
	}//end compute()

	/**
	 * The window-start row, when the rule declares one.
	 *
	 * @param array<string, mixed> $rule The case type's `deadlineRule`.
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<int, array<string, mixed>> The `opens` row, or none.
	 */
	private function opensRows(array $rule, array $case): array {
		if (is_array($rule['opensAt'] ?? null) === false) {
			return [];
		}

		return [$this->row(edge: 'opens', declared: $rule['opensAt'], case: $case)];
	}//end opensRows()

	/**
	 * One row per declared term, rolled to a working day when the rule asks for it.
	 *
	 * @param array<string, mixed> $rule The case type's `deadlineRule`.
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<int, array<string, mixed>> The term rows, in declared order.
	 */
	private function termRows(array $rule, array $case): array {
		$rolls = $this->rolls(rule: $rule);
		$rows  = [];
		foreach ($this->termsOf(rule: $rule) as $declared) {
			$row = $this->row(edge: 'term', declared: $declared, case: $case);
			if ($rolls === true) {
				$row = $this->rolledRow(row: $row);
			}

			$rows[] = $row;
		}

		return $rows;
	}//end termRows()

	/**
	 * The basis with the earliest dated term marked as deciding; the first of equal dates decides.
	 *
	 * @param array<int, array<string, mixed>> $basis The opens row and the term rows.
	 *
	 * @return array<int, array<string, mixed>> The same rows, one of them deciding when any term has a date.
	 */
	private static function markDeciding(array $basis): array {
		$deciding = null;
		$deadline = '';
		foreach ($basis as $index => $row) {
			if ($row['edge'] === 'term' && self::isEarlier(date: $row['date'], deadline: $deadline) === true) {
				$deciding = $index;
				$deadline = $row['date'];
			}
		}

		if ($deciding !== null) {
			$basis[$deciding]['decides'] = true;
		}

		return $basis;
	}//end markDeciding()

	/**
	 * Whether a term date comes before the deadline found so far.
	 *
	 * Y-m-d compares correctly as a string.
	 *
	 * @param string $date     The term's date, or ''.
	 * @param string $deadline The earliest date so far, or '' when there is none yet.
	 *
	 * @return bool True when the date is set and earlier.
	 */
	private static function isEarlier(string $date, string $deadline): bool {
		return $date !== '' && ($deadline === '' || strcmp($date, $deadline) < 0);
	}//end isEarlier()

	/**
	 * The date of the deciding row, or '' while no term has a date.
	 *
	 * @param array<int, array<string, mixed>> $basis The marked basis.
	 *
	 * @return string The deadline.
	 */
	private static function decidingDate(array $basis): string {
		foreach ($basis as $row) {
			if ($row['decides'] === true) {
				return (string)$row['date'];
			}
		}

		return '';
	}//end decidingDate()

	/**
	 * Whether a rule asks for the Algemene termijnenwet roll of its term ends.
	 *
	 * Opt-in, unlike a statutory term definition: an anchored window is counted
	 * in calendar days unless the case type says otherwise.
	 *
	 * @param array<string, mixed> $rule The case type's `deadlineRule`.
	 *
	 * @return bool True when `rollToWorkingDay` is true.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function rolls(array $rule): bool {
		return ($rule['rollToWorkingDay'] ?? false) === true;
	}//end rolls()

	/**
	 * A term row whose date moved to the next ordinary day, keeping the counted date.
	 *
	 * `countedDate` is set only when the roll moved the date, so the basis says
	 * both what the offset counted and the day the term ends on.
	 *
	 * @param array<string, mixed> $row A term row from {@see row()}.
	 *
	 * @return array<string, mixed> The row, rolled.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	private function rolledRow(array $row): array {
		if ($row['date'] === '' || $this->calendar === null) {
			return $row;
		}

		$counted = new DateTimeImmutable($row['date']);
		$rolled = $this->calendar->rollTermEndFor(date: $counted, definitie: ['rollToWorkingDay' => true])->format('Y-m-d');
		if ($rolled !== $row['date']) {
			$row['countedDate'] = $row['date'];
			$row['date'] = $rolled;
		}

		return $row;
	}//end rolledRow()

	/**
	 * The declared terms that name an anchor.
	 *
	 * @param mixed $rule The case type's `deadlineRule`.
	 *
	 * @return array<int, array<string, mixed>> The terms.
	 */
	private function termsOf(mixed $rule): array {
		if (is_array($rule) === false || is_array($rule['terms'] ?? null) === false) {
			return [];
		}

		return array_values(
			array_filter(
				$rule['terms'],
				static fn (mixed $term): bool => is_array($term) === true && trim((string)($term['anchor'] ?? '')) !== ''
			)
		);
	}//end termsOf()

	/**
	 * One basis row: the declared edge or term with its anchor date and its date.
	 *
	 * @param string               $edge     `opens` or `term`.
	 * @param array<string, mixed> $declared The declared `{anchor, offset, label}`.
	 * @param array<string, mixed> $case     The case.
	 *
	 * @return array{edge: string, label: string, anchor: string, anchorDate: string, offset: string, date: string, decides: bool}
	 */
	private function row(string $edge, array $declared, array $case): array {
		$anchor = trim((string)($declared['anchor'] ?? ''));
		$offset = trim((string)($declared['offset'] ?? ''));
		$anchorDate = $this->dateOf(value: $this->valueOf(case: $case, field: $anchor));

		return [
			'edge' => $edge,
			'label' => trim((string)($declared['label'] ?? '')),
			'anchor' => $anchor,
			'anchorDate' => $anchorDate,
			'offset' => $offset,
			'date' => $this->shift(date: $anchorDate, offset: $offset),
			'decides' => false,
		];
	}//end row()

	/**
	 * A date moved by a signed ISO 8601 duration, or '' when either cannot be read.
	 *
	 * @param string $date   A `Y-m-d` date, or ''.
	 * @param string $offset A duration such as `P8D`, `P12M` or `-P7D`; '' keeps the date.
	 *
	 * @return string The `Y-m-d` date, or ''.
	 */
	private function shift(string $date, string $offset): string {
		if ($date === '') {
			return '';
		}

		try {
			return self::shifted(day: new DateTimeImmutable($date), offset: $offset)->format('Y-m-d');
		} catch (Throwable) {
			return '';
		}
	}//end shift()

	/**
	 * A day moved by a signed ISO 8601 duration.
	 *
	 * @param DateTimeImmutable $day    The day.
	 * @param string            $offset A duration such as `P8D` or `-P7D`; '' keeps the day.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws Throwable When the duration cannot be read.
	 */
	private static function shifted(DateTimeImmutable $day, string $offset): DateTimeImmutable {
		if ($offset === '') {
			return $day;
		}

		if (str_starts_with($offset, '-') === true) {
			return $day->sub(new DateInterval(substr($offset, 1)));
		}

		return $day->add(new DateInterval(ltrim($offset, '+')));
	}//end shifted()

	/**
	 * The `Y-m-d` date a stored value holds, or ''.
	 *
	 * @param mixed $value A date, a datetime, or anything else.
	 *
	 * @return string The date, or ''.
	 */
	private function dateOf(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		$day = substr(trim($value), 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return '';
		}

		[$year, $month, $date] = array_map('intval', explode('-', $day));
		if (checkdate(month: $month, day: $date, year: $year) === false) {
			return '';
		}

		return $day;
	}//end dateOf()

	/**
	 * A field on the case, or the value of the answered property of that name.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param string               $field The anchor.
	 *
	 * @return mixed The value, or null.
	 */
	private function valueOf(array $case, string $field): mixed {
		if ($field === '') {
			return null;
		}

		if (isset($case[$field]) === true && is_array($case[$field]) === false) {
			return $case[$field];
		}

		$entries = self::propertyEntries(case: $case);
		if (is_array($entries) === false) {
			return null;
		}

		return $this->answerIn(entries: $entries, field: $field);
	}//end valueOf()

	/**
	 * The case's answered properties, decoded when stored as JSON.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return mixed The entries; anything but an array means none.
	 */
	private static function propertyEntries(array $case): mixed {
		$entries = ($case['properties'] ?? null);
		if (is_string($entries) === true) {
			return json_decode($entries, true);
		}

		return $entries;
	}//end propertyEntries()

	/**
	 * The answer of that name in a list of `{name, value}` rows or a name => value map.
	 *
	 * @param array<int|string, mixed> $entries The case's properties.
	 * @param string                   $field   The anchor.
	 *
	 * @return mixed The value, or null.
	 */
	private function answerIn(array $entries, string $field): mixed {
		foreach ($entries as $name => $entry) {
			if (is_array($entry) === true && (string)($entry['name'] ?? '') === $field) {
				return ($entry['value'] ?? null);
			}

			if ($name === $field && is_array($entry) === false) {
				return $entry;
			}
		}

		return null;
	}//end answerIn()
}//end class
