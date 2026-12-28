<?php

/**
 * Dossiq EmployeeComplaintCounts.
 *
 * Counts the complaint cases per employee concerned over the trailing six
 * months, and names every employee at or past the threshold of three. The
 * employee is the case property `betrokkenMedewerker`; a signal carries only a
 * pseudonym of it, keyed with the instance secret, so the alert built from it
 * names nobody, also not to someone who knows the user list. Pure: no I/O.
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
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Complaint;

use DateTimeImmutable;

/**
 * Per-employee complaint counts against the threshold.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
class EmployeeComplaintCounts {

	/**
	 * The case property that names the employee a complaint concerns.
	 */
	public const EMPLOYEE_PROPERTY = 'betrokkenMedewerker';

	/**
	 * Complaints per employee within the window that raise the alert.
	 */
	public const THRESHOLD = 3;

	/**
	 * The window, in months before today.
	 */
	public const WINDOW_MONTHS = 6;

	/**
	 * Constructor.
	 *
	 * @param string $secret The instance secret the employee keys and pseudonyms are keyed with.
	 */
	public function __construct(
		private readonly string $secret = '',
	) {
	}//end __construct()

	/**
	 * The same counts, keyed with an instance secret.
	 *
	 * @param string $secret The instance secret.
	 *
	 * @return self The counts keyed with that secret.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public function keyedWith(string $secret): self {
		return new self(secret: $secret);
	}//end keyedWith()

	/**
	 * The first day of the window that ends today.
	 *
	 * @param string $today The day, Y-m-d.
	 *
	 * @return string The first day of the window, Y-m-d.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public function windowStart(string $today): string {
		$day = new DateTimeImmutable($today);
		$month = $day->modify('first day of -'.self::WINDOW_MONTHS.' months');
		// A plain "-6 months" from 31 August overflows into March; stay in the month six back.
		$date = min((int)$day->format('j'), (int)$month->format('t'));

		return $month->setDate((int)$month->format('Y'), (int)$month->format('n'), $date)->format('Y-m-d');
	}//end windowStart()

	/**
	 * Every employee at or past the threshold within the window that ends today.
	 *
	 * @param list<array<string, mixed>> $cases The complaint cases.
	 * @param string                     $today The day, Y-m-d.
	 *
	 * @return list<array{key: string, legacyKey: string, pseudonym: string, count: int, categories: list<string>, first: string, last: string}>
	 *                                   One signal per employee, the highest count first.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public function signals(array $cases, string $today): array {
		$signals = [];
		foreach ($this->groupedByEmployee(cases: $cases, window: [$this->windowStart(today: $today), $today]) as $employee => $rows) {
			if (count($rows) >= self::THRESHOLD) {
				$signals[] = $this->signalOf(employee: (string)$employee, rows: $rows);
			}
		}

		usort($signals, static fn (array $a, array $b): int => [$b['count'], $a['key']] <=> [$a['count'], $b['key']]);

		return $signals;
	}//end signals()

	/**
	 * The key an employee's counts are kept under: an HMAC-SHA256 of the lowercased reference, keyed with the instance secret.
	 *
	 * @param string $employee The employee reference.
	 * @param string $secret   The instance secret.
	 *
	 * @return string The key, 64 hex characters.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public static function keyOf(string $employee, string $secret): string {
		return hash_hmac('sha256', strtolower($employee), $secret);
	}//end keyOf()

	/**
	 * The key counts were kept under before they were keyed with the instance secret: a plain SHA-256.
	 *
	 * Read only to move counts stored under it, so nobody is alerted twice for the same count.
	 *
	 * @param string $employee The employee reference.
	 *
	 * @return string The old key, 64 hex characters.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public static function legacyKeyOf(string $employee): string {
		return hash('sha256', strtolower($employee));
	}//end legacyKeyOf()

	/**
	 * The pseudonym an alert shows for an employee: stable, and naming nobody.
	 *
	 * @param string $employee The employee reference.
	 * @param string $secret   The instance secret.
	 *
	 * @return string The pseudonym, e.g. M-3FA2C1.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	public static function pseudonymOf(string $employee, string $secret): string {
		return 'M-'.strtoupper(substr(self::keyOf(employee: $employee, secret: $secret), 0, 6));
	}//end pseudonymOf()

	/**
	 * The complaints within the window, grouped by the employee they concern.
	 *
	 * @param list<array<string, mixed>> $cases  The complaint cases.
	 * @param array{0: string, 1: string} $window The first and last day.
	 *
	 * @return array<string, list<array{day: string, category: string}>> Rows per employee.
	 */
	private function groupedByEmployee(array $cases, array $window): array {
		$groups = [];
		foreach ($cases as $case) {
			$row = self::rowOf(case: $case);
			if ($row['employee'] !== '' && $row['day'] >= $window[0] && $row['day'] <= $window[1]) {
				$groups[$row['employee']][] = ['day' => $row['day'], 'category' => $row['category']];
			}
		}

		return $groups;
	}//end groupedByEmployee()

	/**
	 * One signal from an employee's rows.
	 *
	 * @param string                                     $employee The employee reference.
	 * @param list<array{day: string, category: string}> $rows     The complaints.
	 *
	 * @return array{key: string, legacyKey: string, pseudonym: string, count: int, categories: list<string>, first: string, last: string} The signal.
	 */
	private function signalOf(string $employee, array $rows): array {
		$days = array_column($rows, 'day');
		$categories = array_values(array_unique(array_filter(array_column($rows, 'category'), static fn (string $c): bool => $c !== '')));
		sort($categories);

		return [
			'key' => self::keyOf(employee: $employee, secret: $this->secret),
			'legacyKey' => self::legacyKeyOf(employee: $employee),
			'pseudonym' => self::pseudonymOf(employee: $employee, secret: $this->secret),
			'count' => count($rows),
			'categories' => $categories,
			'first' => min($days),
			'last' => max($days),
		];
	}//end signalOf()

	/**
	 * The employee, receipt day and category of one case.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array{employee: string, day: string, category: string} The row; blanks when absent.
	 */
	private static function rowOf(array $case): array {
		$start = trim((string)($case['startDate'] ?? ''));
		if ($start === '') {
			$start = trim((string)($case['receivedAt'] ?? ''));
		}

		$props = self::properties(case: $case);

		return [
			'employee' => strtolower($props[self::EMPLOYEE_PROPERTY] ?? ''),
			'day' => substr($start, 0, 10),
			'category' => ($props[ComplaintCaseRows::CATEGORY_PROPERTY] ?? ''),
		];
	}//end rowOf()

	/**
	 * A case's scalar properties by name, trimmed.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, string> Name to value.
	 */
	private static function properties(array $case): array {
		$props = [];
		foreach ((array)($case['properties'] ?? []) as $entry) {
			if (is_array($entry) === true && is_string($entry['name'] ?? null) === true && is_scalar($entry['value'] ?? null) === true) {
				$props[$entry['name']] = trim((string)$entry['value']);
			}
		}

		return $props;
	}//end properties()
}//end class
