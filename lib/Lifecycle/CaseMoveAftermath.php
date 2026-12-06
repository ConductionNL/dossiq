<?php

/**
 * Dossiq lifecycle support: what follows a committed case move.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;

/**
 * Retimes the status clocks, records the move, dispatches its actions and writes the outcome back.
 *
 * Used by the `CaseMoveEffects` listener for a move OpenRegister committed and
 * by the status-transition engine for a move it wrote, so both run one code path.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class CaseMoveAftermath {

	/**
	 * Constructor.
	 *
	 * @param CaseDeclarations     $declarations The status clock and the entered status's checklist actions
	 * @param TransitionSpecReader $specReader   The edge's automatic actions
	 * @param CaseMoveLedger       $ledger       Writes the status record, dispatches, writes back
	 */
	public function __construct(
		private readonly CaseDeclarations $declarations,
		private readonly TransitionSpecReader $specReader,
		private readonly CaseMoveLedger $ledger,
	) {
	}//end __construct()

	/**
	 * What follows a committed move: retime, record, dispatch, write back.
	 *
	 * The one place these run, for a move OpenRegister committed and for one
	 * the status-transition engine wrote. The entered status's checklist
	 * actions go first, so the tasks it asks for exist before the edge's own
	 * actions refer to them.
	 *
	 * @param string               $caseId     The case's id
	 * @param array<string, mixed> $case       The case as saved (actions read the new status)
	 * @param array<string, mixed> $transition The performed edge, or []
	 * @param array<string, mixed> $move       The move as the status record holds it, with toStatus and actor
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
	 *         The written-back status record and the dispatched-action results
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function follow(string $caseId, array $case, array $transition, array $move): array {
		$toStatus = (string)($move['toStatus'] ?? '');
		$actor = (string)($move['actor'] ?? '');

		// After the save and never before it: a timer armed for a move that
		// failed to persist would breach about a status the case is not in.
		$this->declarations->retime(caseId: $caseId, toStatus: $toStatus);

		$record = $this->ledger->record(caseId: $caseId, move: $move);
		$actions = array_merge(
			$this->declarations->checklistActions(statusTypeId: $toStatus, case: $case, actor: $actor),
			$this->specReader->extractActions(transition: $transition),
		);
		$dispatched = $this->ledger->dispatch(actions: $actions, case: $case, move: $move, record: $record);

		return [$this->ledger->writeBack(record: $record, dispatched: $dispatched), $dispatched];
	}//end follow()
}//end class
