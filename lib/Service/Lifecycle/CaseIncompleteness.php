<?php

/**
 * A required field left empty knowingly, recorded rather than refused.
 *
 * A phone intake cannot always be complete. Refusing it loses the case, which
 * is worse than holding an incomplete one: the caller hangs up and the
 * gemeente has no record that they rang. So a required field may be left empty
 * knowingly, and what the case must not do is report itself complete.
 *
 * Three things follow, and all three are the requirement rather than a
 * convenience:
 *
 *  1. The case is CREATED. Intake is never refused for incompleteness.
 *  2. The case NAMES the missing fields. A count cannot be acted on; a name
 *     can be rung back for.
 *  3. The acts that need the missing data are REFUSED, naming the field. An
 *     incomplete case that could still send a besluit would be the version of
 *     this feature that causes harm.
 *
 * 🔑 THE REQUIRED SET IS THE SCHEMA'S, NOT A SECOND LIST. Which fields a case
 * type requires is declared once, in the register, and read here. A list kept
 * beside it would agree on the day it was written and diverge afterwards, and
 * the divergence would show up as a case that reads complete while a required
 * field is empty, which is the one thing this class exists to prevent.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;

/**
 * Records that a case is incomplete, names the fields, and refuses what needs them.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseIncompleteness {
	use LoadsCaseOrRefuses;


	/**
	 * Whether the case knows it is incomplete.
	 *
	 * @var string
	 */
	public const FLAG_FIELD = 'isIncomplete';

	/**
	 * The names of the fields that are missing.
	 *
	 * @var string
	 */
	public const FIELDS_FIELD = 'missingFields';

	/**
	 * Constructor.
	 *
	 * @param CaseStatusStore $store Reads and writes the case.
	 * @param CaseJournal $journal The case's own record.
	 * @param CaseDeclaredFields|null $declared The field names a case can carry; null skips the check.
	 */
	public function __construct(
		private readonly CaseStatusStore $store,
		private readonly CaseJournal $journal,
		private readonly ?CaseDeclaredFields $declared = null,
	) {
	}//end __construct()

	/**
	 * Record on a case which required fields were knowingly left empty.
	 *
	 * Called after the case exists, never before: refusing the intake is the
	 * behaviour this replaces.
	 *
	 * @param string $caseId The case UUID.
	 * @param list<string> $missing The field names left empty.
	 *
	 * @return array<string, mixed> How the case now reads.
	 *
	 * @throws RefusedException When the case cannot be read, or a field is not one the case declares.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function record(string $caseId, array $missing): array {
		$case = $this->load(caseId: $caseId);

		$named = array_values(array_unique($this->cleanNames(fields: $missing)));

		$this->refuseUndeclared(case: $case, named: $named);

		$case[self::FLAG_FIELD] = ($named !== []);
		$case[self::FIELDS_FIELD] = json_encode($named);
		$case = $this->journal->append(
			case: $case,
			entry: ['type' => 'incompleteness', 'fields' => $named],
		);
		$this->store->saveCase(case: $case);

		return $this->answerOf(caseId: $caseId, named: $named);
	}//end record()

	/**
	 * How the case now reads.
	 *
	 * @param string       $caseId The case.
	 * @param list<string> $named  The fields it is missing.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function answerOf(string $caseId, array $named): array {
		return [
			'caseId' => $caseId,
			'incomplete' => ($named !== []),
			'missingFields' => $named,
		];
	}//end answerOf()

	/**
	 * Refuse a field name the case does not declare (400).
	 *
	 * A typo stored as a missing field can never be filled, so the case would
	 * read incomplete for good.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 * @param list<string> $named The field names given.
	 *
	 * @return void
	 *
	 * @throws RefusedException When a name is not declared.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function refuseUndeclared(array $case, array $named): void {
		if ($named === [] || $this->declared === null) {
			return;
		}

		$known = $this->declared->namesFor(case: $case);
		if ($known === null) {
			return;
		}

		$unknown = array_values(array_diff($named, $known));
		if ($unknown !== []) {
			throw $this->undeclaredRefusal();
		}
	}//end refuseUndeclared()

	/**
	 * The refusal for naming a field the case does not have.
	 *
	 * @return RefusedException The refusal.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function undeclaredRefusal(): RefusedException {
		return new RefusedException(
			rule: 'field-not-declared',
			sentence: 'Name only fields this case has.',
			status: 400,
		);
	}//end undeclaredRefusal()

	/**
	 * The fields a case is missing.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return list<string> The field names, empty when the case is complete.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function missingOn(array $case): array {
		$raw = ($case[self::FIELDS_FIELD] ?? '');
		$decoded = $raw;
		if (is_array($raw) === false) {
			$decoded = json_decode((string)$raw, true);
		}

		if (is_array($decoded) === false) {
			return [];
		}

		return $this->cleanNames(fields: $decoded);
	}//end missingOn()

	/**
	 * The field names, trimmed, without the empty ones.
	 *
	 * @param array<mixed> $fields The raw names.
	 *
	 * @return list<string> The names, in their order.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function cleanNames(array $fields): array {
		$names = [];
		foreach ($fields as $field) {
			$field = trim((string)$field);
			if ($field !== '') {
				$names[] = $field;
			}
		}

		return $names;
	}//end cleanNames()

	/**
	 * Refuse an act that needs data the case does not have.
	 *
	 * The refusal NAMES the field, because "this case is incomplete" sends a
	 * handler to compare the form against the case type by hand.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 * @param list<string> $needs The fields this act needs.
	 *
	 * @return void
	 *
	 * @throws RefusedException When any of them is missing.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireFields(array $case, array $needs): void {
		$missing = array_values(array_intersect($this->missingOn(case: $case), $needs));
		if ($missing === []) {
			return;
		}

		throw new RefusedException(
			rule: 'incomplete-case',
			sentence: sprintf('This case is missing %s.', implode(', ', $missing)),
			status: RefusedException::STATUS_UNPROCESSABLE,
		);
	}//end requireFields()

	/**
	 * Refuse an act that cannot honestly run on an incomplete case.
	 *
	 * The difference from {@see self::requireFields()} is which fields are
	 * asked about. That one names the fields ONE act needs, and is what a
	 * caller reaches for when it knows: sending a besluit needs the
	 * applicant's address and not their telephone number. This one asks about
	 * everything the case is missing, and is for the acts that cannot be
	 * partially right.
	 *
	 * Finishing is the archetype. Finishing says the case reached its result,
	 * and a case that never got its required data did not reach anything; the
	 * record would then claim a completeness the case does not have, which is
	 * the one thing REQ-LIFE-13 says it must never do. Aborting is deliberately
	 * NOT gated this way: an intrekking is exactly what happens to a case
	 * whose data never arrived, and refusing it would strand the case that
	 * most needs ending.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return void
	 *
	 * @throws RefusedException When anything required is missing, naming it.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireComplete(array $case): void {
		$this->requireFields(case: $case, needs: $this->missingOn(case: $case));
	}//end requireComplete()
}//end class
