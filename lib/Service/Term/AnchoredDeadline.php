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
 * Pure: the rule and the case are handed in, nothing is read or stored.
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
 * @spec openspec/changes/deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateInterval;
use DateTimeImmutable;
use Throwable;

/**
 * Computes a deadline, a window start and the rows that explain them from a case type's rule.
 *
 * @spec openspec/changes/deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
class AnchoredDeadline {

	/**
	 * Whether a case type's rule declares at least one term.
	 *
	 * @param mixed $rule The case type's `deadlineRule`.
	 *
	 * @return bool True when there is something to compute.
	 *
	 * @spec openspec/changes/deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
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
	 * @spec openspec/changes/deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function compute(array $rule, array $case): array {
		$basis = [];
		$opensAt = '';
		if (is_array($rule['opensAt'] ?? null) === true) {
			$row = $this->row(edge: 'opens', declared: $rule['opensAt'], case: $case);
			$opensAt = $row['date'];
			$basis[] = $row;
		}

		$deadline = '';
		$deciding = null;
		foreach ($this->termsOf(rule: $rule) as $declared) {
			$row = $this->row(edge: 'term', declared: $declared, case: $case);
			$basis[] = $row;
			// Y-m-d compares correctly as a string; the first of equal dates decides.
			if ($row['date'] !== '' && ($deadline === '' || strcmp($row['date'], $deadline) < 0)) {
				$deadline = $row['date'];
				$deciding = (count($basis) - 1);
			}
		}

		if ($deciding !== null) {
			$basis[$deciding]['decides'] = true;
		}

		return ['deadline' => $deadline, 'opensAt' => $opensAt, 'basis' => $basis];
	}//end compute()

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
			$day = new DateTimeImmutable($date);
			if ($offset === '') {
				return $day->format('Y-m-d');
			}

			if (str_starts_with($offset, '-') === true) {
				return $day->sub(new DateInterval(substr($offset, 1)))->format('Y-m-d');
			}

			return $day->add(new DateInterval(ltrim($offset, '+')))->format('Y-m-d');
		} catch (Throwable) {
			return '';
		}
	}//end shift()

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

		$entries = ($case['properties'] ?? null);
		if (is_string($entries) === true) {
			$entries = json_decode($entries, true);
		}

		if (is_array($entries) === false) {
			return null;
		}

		return $this->answerIn(entries: $entries, field: $field);
	}//end valueOf()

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
