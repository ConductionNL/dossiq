<?php

/**
 * Dossiq: one local mandate, held through one role assignment, as a decidiq delegation.
 *
 * The copy to decidiq's delegatie- en mandaatregister writes one
 * `authority-delegation` per assignment and mandate, naming the account, with
 * the assignment's window intersected with the mandate's and the mandate
 * decision's (FINISH-ORDER DECISIONS 7 Dec 2026, option (b)). This class is the
 * pure half: it decides, row by row, what the copy writes or why it writes
 * nothing. It reads nothing and writes nothing itself.
 *
 * 🔴 NEVER WIDER. A decidiq delegation has no case-type, case-type-group or
 * confidentiality axis. A mandate narrowed on one of those would authorise
 * more in decidiq than it does here, so it is skipped with that reason and
 * left for a person to re-express as a per-case-type act (design.md section 1).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

/**
 * Projects a mandate and a role assignment onto a decidiq delegation row.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class MandateDelegationProjection {

	/**
	 * Prefix of the provenance key in `migratedFromObject`.
	 */
	public const PROVENANCE_PREFIX = 'dossiq:mandate/';

	/**
	 * The mandate's terms that narrow it on an axis decidiq does not have.
	 */
	private const NARROWING_TERMS = ['caseTypes', 'caseTypeGroups', 'confidentialityLevels'];

	/**
	 * Dossiq's competence type to decidiq's delegation type.
	 */
	private const TYPE_MAP = [
		'mandate'    => 'mandate',
		'volmacht'   => 'power-of-attorney',
		'machtiging' => 'authorisation',
	];

	/**
	 * The provenance key of one assignment-and-mandate pair.
	 *
	 * @param string $mandateId    The local mandate's id.
	 * @param string $assignmentId The role assignment's id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function key(string $mandateId, string $assignmentId): string {
		return self::PROVENANCE_PREFIX . $mandateId . '/assignment/' . $assignmentId;
	}//end key()

	/**
	 * Why a mandate cannot be copied at all, or null when it can.
	 *
	 * @param array<string, mixed> $decision The mandate decision it was issued under.
	 * @param array<string, mixed> $mandate  The local mandate.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function refusal(array $decision, array $mandate): ?string {
		if ((string)($decision['status'] ?? '') !== 'determined') {
			return 'its mandate decision is not determined';
		}

		if ((string)($mandate['status'] ?? '') !== 'active') {
			return 'the mandate is not active';
		}

		if (self::isNarrowed(terms: (array)($mandate['terms'] ?? [])) === true) {
			return 'narrowed by case type or confidentiality, which a decidiq delegation cannot express';
		}

		if ($this->acts(terms: (array)($mandate['terms'] ?? [])) === []) {
			return 'no decision types, so it would cover no act';
		}

		return null;
	}//end refusal()

	/**
	 * Whether the terms narrow the mandate by case type or confidentiality.
	 *
	 * @param array<mixed> $terms The mandate's terms.
	 *
	 * @return bool
	 */
	private static function isNarrowed(array $terms): bool {
		foreach (self::NARROWING_TERMS as $term) {
			if (empty($terms[$term]) === false) {
				return true;
			}
		}

		return false;
	}//end isNarrowed()

	/**
	 * The delegation for one assignment of the mandate's role, or a reason it has none.
	 *
	 * @param array<string, array<string, mixed>> $source   The rows: decision, mandate, role, assignment.
	 * @param string                              $today    Today, Y-m-d.
	 *
	 * @return array{delegation: array<string, mixed>}|array{skip: string}
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function project(array $source, string $today): array {
		$assignment = $source['assignment'];
		$account    = trim((string)($assignment['userId'] ?? ''));
		if ($account === '') {
			return ['skip' => 'the role assignment names no account'];
		}

		$window = $this->window(rows: [$source['decision'], $source['mandate'], $assignment]);
		if ($window === null) {
			return ['skip' => 'the mandate and assignment windows do not overlap'];
		}

		if ($window['validTo'] !== null && $window['validTo'] < $today) {
			return ['skip' => 'the window has already closed'];
		}

		return ['delegation' => $this->delegation(source: $source, account: $account, window: $window)];
	}//end project()

	/**
	 * The delegation row itself.
	 *
	 * @param array<string, array<string, mixed>>               $source  The rows: decision, mandate, role, assignment.
	 * @param string                                            $account The Nextcloud account that holds it.
	 * @param array{validFrom: string, validTo: string|null}    $window  The intersected window.
	 *
	 * @return array<string, mixed>
	 */
	private function delegation(array $source, string $account, array $window): array {
		$terms    = (array)($source['mandate']['terms'] ?? []);
		$row      = $this->whoDelegates(source: $source, account: $account) + $this->whatIsGranted(source: $source, window: $window);

		if (is_numeric($terms['plafondCents'] ?? null) === true) {
			$row['financialCeiling'] = ((int)$terms['plafondCents'] / 100);
		}

		if ($window['validTo'] !== null) {
			$row['validTo'] = $window['validTo'];
		}

		$basis = $this->firstFilled(values: [$source['mandate']['legalBasis'] ?? null, $source['decision']['legalBasis'] ?? null]);
		if ($basis !== '') {
			$row['statutoryBasis'] = [$basis];
		}

		return $row;
	}//end delegation()

	/**
	 * The part of the delegation row that says who delegates what to whom.
	 *
	 * @param array<string, array<string, mixed>> $source  The rows: decision, mandate, role, assignment.
	 * @param string                              $account The Nextcloud account that holds it.
	 *
	 * @return array<string, mixed>
	 */
	private function whoDelegates(array $source, string $account): array {
		$decision = $source['decision'];
		$mandate  = $source['mandate'];
		return [
			'type'                  => (self::TYPE_MAP[(string)($mandate['competenceType'] ?? '')] ?? 'mandate'),
			'delegatingDescription' => $this->firstFilled(values: [$decision['decisionName'] ?? null, $decision['decisionNumber'] ?? null]),
			'delegateRole'          => (string)($source['role']['roleName'] ?? ''),
			'delegateUser'          => $account,
			'subject'               => $this->firstFilled(values: [$mandate['description'] ?? null, $mandate['mandateNumber'] ?? null]),
		];
	}//end whoDelegates()

	/**
	 * The part of the delegation row that says what is granted, from when, and where it came from.
	 *
	 * @param array<string, array<string, mixed>>            $source The rows: decision, mandate, role, assignment.
	 * @param array{validFrom: string, validTo: string|null} $window The intersected window.
	 *
	 * @return array<string, mixed>
	 */
	private function whatIsGranted(array $source, array $window): array {
		$decision = $source['decision'];
		$mandate  = $source['mandate'];
		$terms    = (array)($mandate['terms'] ?? []);
		return [
			'acts'                => $this->acts(terms: $terms),
			'subMandatePermitted' => (($terms['subdelegatie'] ?? false) === true),
			'decision'            => $this->firstFilled(values: [$decision['decideskUuid'] ?? null, $decision['id'] ?? null]),
			'validFrom'           => $window['validFrom'],
			'status'              => 'effective',
			'migratedFromObject'  => $this->key(mandateId: (string)($mandate['id'] ?? ''), assignmentId: (string)($source['assignment']['id'] ?? '')),
		];
	}//end whatIsGranted()

	/**
	 * The intersection of the rows' windows, or null when it is empty.
	 *
	 * Each row's own start and end fields: a mandate decision runs from
	 * `effectiveFrom` to `expiryDate`, a mandate and an assignment from
	 * `validFrom` to `validUntil`. An empty end is open-ended.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows whose windows bound the delegation.
	 *
	 * @return array{validFrom: string, validTo: string|null}|null
	 */
	private function window(array $rows): array|null {
		$starts = [];
		$ends   = [];
		foreach ($rows as $row) {
			$starts[] = $this->day(value: ($row['validFrom'] ?? $row['effectiveFrom'] ?? null));
			$ends[]   = $this->day(value: ($row['validUntil'] ?? $row['expiryDate'] ?? null));
		}

		$from = (string)max(['', ...$starts]);
		$to   = $this->earliest(days: $ends);
		if ($from === '' || ($to !== null && $to < $from)) {
			return null;
		}

		return ['validFrom' => $from, 'validTo' => $to];
	}//end window()

	/**
	 * The earliest of some days, ignoring empty ones; null when none is set (open-ended).
	 *
	 * @param array<int, string> $days The days, as Y-m-d or ''.
	 *
	 * @return string|null The earliest day, or null.
	 */
	private function earliest(array $days): string|null {
		$set = array_filter($days, static fn (string $day): bool => $day !== '');
		if ($set === []) {
			return null;
		}

		return (string)min($set);
	}//end earliest()

	/**
	 * The date part (Y-m-d) of a stored date or date-time, or '' when empty.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string
	 */
	private function day(mixed $value): string {
		if (is_string($value) === false || trim($value) === '') {
			return '';
		}

		return substr(trim($value), 0, 10);
	}//end day()

	/**
	 * The mandate's decision types as act keys.
	 *
	 * @param array<string, mixed> $terms The mandate's terms.
	 *
	 * @return array<int, string>
	 */
	private function acts(array $terms): array {
		$acts = [];
		foreach ((array)($terms['decisionTypes'] ?? []) as $act) {
			if (is_string($act) === true && trim($act) !== '') {
				$acts[] = trim($act);
			}
		}

		return array_values(array_unique($acts));
	}//end acts()

	/**
	 * The first non-empty string among the values, or ''.
	 *
	 * @param array<int, mixed> $values The candidates, in order.
	 *
	 * @return string
	 */
	private function firstFilled(array $values): string {
		foreach ($values as $value) {
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				return trim((string)$value);
			}
		}

		return '';
	}//end firstFilled()
}//end class
