<?php

/**
 * Dossiq status transitions: an administrator's status change outside the workflow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * An administrator sets a case's status by hand, off the workflow's edges (D-6).
 *
 * OpenRegister moves the status through its audited move off the edges, named
 * as this administrator's. That move runs no guard, action or event, so the
 * status record, the clocks and the target status's checklist stay dossiq's.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class FreeFormMove {

	/**
	 * The move a free-form transition records, in this key order; the
	 * from-status, target, comment and actor are filled in per move.
	 *
	 * @var array<string, mixed>
	 */
	private const MOVE = [
		'fromStatus' => '',
		'toStatus' => '',
		'label' => 'Free-form transition',
		'comment' => null,
		'actor' => '',
		'evaluatedGuards' => [],
		'noWorkflowTemplate' => true,
	];

	/**
	 * Constructor.
	 *
	 * @param TransitionAuthorizer           $authorizer         The administrator gate
	 * @param ProcessOwnedStatusRule         $processOwnedStatus Refuses a hand-set status where the case type gives it to the process
	 * @param CaseDeclarations               $declarations       What the case declares about its status
	 * @param CaseMoveLedger                 $ledger             Reads and writes the case and its records
	 * @param OpenRegisterCaseMovesInterface $moves              OpenRegister's move off the edges
	 * @param ActingUser                    $actingUser       The acting user when none is named
	 * @param LoggerInterface                $logger             Notes a move whose actions did not all run
	 * @param CaseMoveNotes|null             $notes              Hands the move to the listener that records an announced move
	 * @param ClosingResultRemover|null      $results            Removes a result a refused close wrote
	 */
	public function __construct(
		private readonly TransitionAuthorizer $authorizer,
		private readonly ProcessOwnedStatusRule $processOwnedStatus,
		private readonly CaseDeclarations $declarations,
		private readonly CaseMoveLedger $ledger,
		private readonly OpenRegisterCaseMovesInterface $moves,
		private readonly ActingUser $actingUser,
		private readonly LoggerInterface $logger,
		private readonly ?CaseMoveNotes $notes = null,
		private readonly ?ClosingResultRemover $results = null,
	) {
	}//end __construct()

	/**
	 * Set a case's status by hand, as an administrator.
	 *
	 * @param string      $caseId     Case UUID
	 * @param string      $toStatusId Target statusType UUID
	 * @param string|null $comment    Optional free-form comment
	 * @param string|null $userId     Optional explicit user UID; defaults to the session's
	 * @param string|null $resultTypeId The result a move into a final status closes with, or null
	 *
	 * @return array{
	 *     status: string,
	 *     statusRecord: array<string, mixed>,
	 *     dispatchedActions: array<int, array<string, mixed>>,
	 *     failedActions: array<int, array{type: string, error: string}>,
	 * }
	 *
	 * @throws RuntimeException When the caller is not in the admin group or the target is invalid
	 * @throws \OCA\Dossiq\Exception\RefusedException When a move into a final status lacks the result its case type asks for
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function execute(string $caseId, string $toStatusId, ?string $comment, ?string $userId = null, ?string $resultTypeId = null): array {
		$userId = $this->actingUser->uid(explicit: $userId);
		$case = $this->caseForAdmin(caseId: $caseId, userId: $userId);
		$this->assertHandSettable(case: $case, toStatusId: $toStatusId);

		$move = self::moveOf(case: $case, toStatusId: $toStatusId, comment: $comment, userId: $userId);

		// Under the edges lifecycle no save may move the status off the edges,
		// so the stamped fields are saved with the status unchanged, and the
		// status moves through OpenRegister's move off the edges. That move runs
		// no move stamp, so the ending is settled here: closed into a final
		// status, withdrawn out of one.
		$settled = $this->ledger->settleEnding(case: $case, caseId: $caseId, toStatus: $toStatusId, resultTypeId: $resultTypeId);
		$written = $this->declarations->stamp(case: $settled, toStatus: $toStatusId);
		$this->ledger->save(
			case: $written,
			toStatus: (string)($case['status'] ?? ''),
		);
		return $this->moveAndRecord(caseId: $caseId, move: $move, ending: ['written' => $written, 'before' => $case]);
	}//end execute()

	/**
	 * The free-form move as it is recorded.
	 *
	 * @param array<string, mixed> $case       The case as loaded.
	 * @param string               $toStatusId Target status id.
	 * @param string|null          $comment    The administrator's comment.
	 * @param string               $userId     The acting administrator.
	 *
	 * @return array<string, mixed>
	 */
	private static function moveOf(array $case, string $toStatusId, ?string $comment, string $userId): array {
		return array_replace(
			self::MOVE,
			['fromStatus' => (string)($case['status'] ?? ''), 'toStatus' => $toStatusId, 'comment' => $comment, 'actor' => $userId],
		);
	}//end moveOf()

	/**
	 * Move the case off the edges and record the move once.
	 *
	 * A move off the edges that happens to follow a declared transition is
	 * announced by OpenRegister as that transition, and the move listener
	 * records it and dispatches its actions. Recording it here as well wrote
	 * the move twice (once as the transition, once as free-form) and ran the
	 * status checklist twice. The move is handed to the listener the way a
	 * guarded move is, so its record says free-form; only a move nobody
	 * announced is recorded here.
	 *
	 * The ending settled before the move (end date, result, archival
	 * nomination) is already stored when OpenRegister moves the status. When
	 * OpenRegister refuses the move, the case is put back to what it was, so
	 * a refused close leaves no end date or result on a case whose status
	 * never moved.
	 *
	 * @param string                                                     $caseId Case UUID
	 * @param array<string, mixed>                                       $move   The free-form move as recorded
	 * @param array{written: array<string, mixed>, before: array<string, mixed>} $ending The case as saved before the move, and as loaded
	 *
	 * @return array<string, mixed> The move's outcome.
	 */
	private function moveAndRecord(string $caseId, array $move, array $ending): array {
		$case = $this->movedOffTheEdges(caseId: $caseId, move: $move, ending: $ending);

		$announced = $this->notes?->takeOutcome(caseId: $caseId);
		if ($announced === null) {
			$announced = $this->recordedHere(caseId: $caseId, move: $move, case: $case);
		}

		return (new MoveOutcome(logger: $this->logger))->answer(caseId: $caseId, recorded: $announced);
	}//end moveAndRecord()

	/**
	 * Move the case off the edges with the move handed to the listener; a refused move puts the case back.
	 *
	 * @param string                                                     $caseId Case UUID
	 * @param array<string, mixed>                                       $move   The free-form move as recorded
	 * @param array{written: array<string, mixed>, before: array<string, mixed>} $ending The case as saved before the move, and as loaded
	 *
	 * @return array<string, mixed> The case as OpenRegister moved it.
	 */
	private function movedOffTheEdges(string $caseId, array $move, array $ending): array {
		$this->notes?->keepMove(caseId: $caseId, move: $move);
		$moved = false;
		$reason = 'Free-form status change by administrator '.(string)$move['actor'];
		try {
			$case = $this->moves->moveOffTheEdges(caseId: $caseId, toStatus: (string)$move['toStatus'], reason: $reason);
			$moved = true;
		} finally {
			$this->notes?->takeMove(caseId: $caseId);
			// A refused move puts the case back; the refusal still reaches the caller.
			if ($moved === false) {
				$this->putBack(caseId: $caseId, written: $ending['written'], before: $ending['before']);
			}
		}

		return $case;
	}//end movedOffTheEdges()

	/**
	 * Record a move nobody announced and run its status checklist.
	 *
	 * @param string               $caseId Case UUID
	 * @param array<string, mixed> $move   The free-form move as recorded
	 * @param array<string, mixed> $case   The case as OpenRegister moved it
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} The status record and the dispatched actions.
	 */
	private function recordedHere(string $caseId, array $move, array $case): array {
		$toStatusId = (string)$move['toStatus'];
		$this->declarations->retime(caseId: $caseId, toStatus: $toStatusId);

		$record = $this->ledger->record(caseId: $caseId, move: $move);
		$dispatched = $this->ledger->dispatch(
			actions: $this->declarations->checklistActions(statusTypeId: $toStatusId, case: $case, actor: (string)$move['actor']),
			case: $case,
			move: $move,
			record: $record,
		);

		return [$record, $dispatched];
	}//end recordedHere()

	/**
	 * Put a case back after OpenRegister refused the free-form move.
	 *
	 * Only the fields the save before the move changed are given back, onto
	 * the stored case, so nothing a listener wrote in between is lost. A
	 * result object the close wrote is removed: the case no longer points at
	 * it. A failure there is logged; the refusal is what the caller hears.
	 *
	 * @param string               $caseId  Case UUID
	 * @param array<string, mixed> $written The case as saved before the move
	 * @param array<string, mixed> $before  The case as loaded before the save
	 *
	 * @return void
	 */
	private function putBack(string $caseId, array $written, array $before): void {
		$restored = self::givenBack(stored: ($this->ledger->load(caseId: $caseId) ?? $before), written: $written, before: $before);
		$this->ledger->save(case: $restored, toStatus: (string)($before['status'] ?? ''));

		$resultId = (string)($written['result'] ?? '');
		if ($resultId === '' || $resultId === (string)($before['result'] ?? '') || $this->results === null) {
			return;
		}

		$this->removeResult(resultId: $resultId);
	}//end putBack()

	/**
	 * Remove the result a refused close wrote; a failure is logged, the refusal is what the caller hears.
	 *
	 * @param string $resultId The result object's id.
	 *
	 * @return void
	 */
	private function removeResult(string $resultId): void {
		try {
			$this->results?->remove(resultId: $resultId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a result a refused free-form close wrote could not be removed',
				['result' => $resultId, 'exception' => $e->getMessage()]
			);
		}
	}//end removeResult()

	/**
	 * The stored case with every field the save changed given back.
	 *
	 * @param array<string, mixed> $stored  The case as stored now
	 * @param array<string, mixed> $written The case as saved before the move
	 * @param array<string, mixed> $before  The case as loaded before the save
	 *
	 * @return array<string, mixed>
	 */
	private static function givenBack(array $stored, array $written, array $before): array {
		foreach ($written as $field => $value) {
			if ($field === 'status' || $field === 'id' || str_starts_with((string)$field, '@') === true) {
				continue;
			}

			if (array_key_exists($field, $before) === false) {
				unset($stored[$field]);
				continue;
			}

			if ($before[$field] !== $value) {
				$stored[$field] = $before[$field];
			}
		}

		return $stored;
	}//end givenBack()

	/**
	 * The case a free-form transition writes, for an administrator only.
	 *
	 * @param string $caseId Case UUID
	 * @param string $userId The acting user UID
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws RuntimeException When the caller is not in the admin group or the case is not found
	 */
	private function caseForAdmin(string $caseId, string $userId): array {
		if ($this->authorizer->isAdmin(userId: $userId) === false) {
			throw new RuntimeException('forbidden_admin_only');
		}

		$case = $this->ledger->load(caseId: $caseId);
		if ($case === null) {
			throw new RuntimeException('case_not_found');
		}

		return $case;
	}//end caseForAdmin()

	/**
	 * Refuse a target the case type does not allow to be set by hand.
	 *
	 * REQ-LIFE-03: a case type that declares `processOwnedStatus` accepts no
	 * status written because an administrator said so. A declared transition
	 * IS the process moving the status, so the rule lives here and not on the
	 * guarded move.
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param string               $toStatusId Target statusType UUID
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the case type owns its status or the target is not one of its statuses
	 */
	private function assertHandSettable(array $case, string $toStatusId): void {
		$caseTypeId = (string)($case['caseType'] ?? '');
		$this->processOwnedStatus->requireHandSetAllowed(caseTypeId: $caseTypeId);
		$this->ledger->assertStatusOfCaseType(caseTypeId: $caseTypeId, statusTypeId: $toStatusId);
	}//end assertHandSettable()
}//end class
