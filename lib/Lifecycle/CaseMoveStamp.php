<?php

/**
 * Dossiq case move stamp.
 *
 * OpenRegister lifecycle action that writes onto a case what its status move
 * itself changes, before the save (change
 * case-status-on-the-openregister-edges-lifecycle, D-3). OpenRegister runs a
 * transition's actions on the save path before persistence and saves the
 * payload the action returns, so the move and its stamps land in one write:
 * the end date, the result and the archival future when the target status
 * closes the case, and the stamps the entered status declares.
 *
 * What happens BECAUSE of the move (the status record, mails, tasks) is not
 * here: it would run for a save that then fails. That is CaseMoveEffects,
 * after the commit.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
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

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Lifecycle\CaseEndingActs;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Lifecycle\ContextLifecycleActionInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use Override;

/**
 * Stamps a moving case with its closing fields and the entered status's declared stamps.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseMoveStamp implements ContextLifecycleActionInterface {

	/**
	 * The transition input that carries the chosen result type of a closing move.
	 *
	 * It is not a case property: it is read here and removed from the payload,
	 * so it is never stored on the case.
	 */
	public const RESULT_TYPE_INPUT = 'resultType';

	/**
	 * The transition input that carries what a person wrote with the move.
	 *
	 * Not a case property either: it is kept in CaseMoveNotes for the status
	 * record CaseMoveEffects writes after the commit, and removed from the payload.
	 */
	public const COMMENT_INPUT = 'moveComment';

	/**
	 * Where the move's comment waits for the status record.
	 *
	 * @var CaseMoveNotes
	 */
	private readonly CaseMoveNotes $notes;

	/**
	 * Constructor.
	 *
	 * @param CaseMoveLedger   $ledger       Settles the end date, result and archival future of a closing move
	 * @param CaseDeclarations $declarations The stamps the entered status declares
	 * @param CaseMoveNotes    $notes        Where the move's comment waits for the status record; the engine passes none
	 */
	public function __construct(
		private readonly CaseMoveLedger $ledger,
		private readonly CaseDeclarations $declarations,
		?CaseMoveNotes $notes=null,
	) {
		$this->notes = ($notes ?? new CaseMoveNotes());
	}//end __construct()

	/**
	 * Stamp the payload of a case that changes status; any other payload comes back as it was.
	 *
	 * @param LifecycleActionContext $context The payload after and before the move
	 *
	 * @return array<string, mixed> The payload to save
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function execute(LifecycleActionContext $context): array {
		$case = $context->objectData;
		[$case, $resultTypeId, $comment] = $this->withoutInputs(case: $case);

		$toStatus = (string)($case['status'] ?? '');
		if (self::moves(toStatus: $toStatus, previous: $context->previousData) === false) {
			return $case;
		}

		$caseId = $this->caseIdOf(case: $case, previous: $context->previousData);
		$this->notes->keep(caseId: $caseId, comment: ($comment ?? ''));

		if (self::endedAlready(resultTypeId: $resultTypeId, previous: $context->previousData) === true) {
			// An ending act (finish, abort, an inadmissible verdict) already
			// wrote the result and end date, then moves the status off the
			// edges with no result input. Asking for the result again refused
			// that move and left the case ended in its old status.
			return $this->declarations->stamp(case: $case, toStatus: $toStatus);
		}

		return $this->stopped(work: fn (): array => $this->stamp(case: $case, caseId: $caseId, toStatus: $toStatus, resultTypeId: $resultTypeId));
	}//end execute()

	/**
	 * Run the stamp; a refusal stops the hook with its status and reason.
	 *
	 * OpenRegister answers a stopped hook with its status and reason; any other
	 * exception out of a lifecycle action reaches the caller as a 500 (live 7 Dec 2026:
	 * a PATCH closing a case without its result answered 'Internal server error').
	 *
	 * @param callable(): array<string, mixed> $work The stamp.
	 *
	 * @return array<string, mixed> The payload to save
	 *
	 * @throws HookStoppedException When the stamp is refused.
	 */
	private function stopped(callable $work): array {
		try {
			return $work();
		} catch (RefusedException $refusal) {
			throw new HookStoppedException(
				message: $refusal->getSentence(),
				errors: ['code' => $refusal->getRule(), 'status' => $refusal->getStatus()]
			);
		}
	}//end stopped()

	/**
	 * The case without the move's own inputs, and those inputs.
	 *
	 * @param array<string, mixed> $case The payload after the move.
	 *
	 * @return array{0: array<string, mixed>, 1: string|null, 2: string|null} The case, the result type input and the comment.
	 */
	private function withoutInputs(array $case): array {
		$resultTypeId = $this->inputOf(case: $case, input: self::RESULT_TYPE_INPUT);
		$comment = $this->inputOf(case: $case, input: self::COMMENT_INPUT);
		unset($case[self::RESULT_TYPE_INPUT], $case[self::COMMENT_INPUT]);
		return [$case, $resultTypeId, $comment];
	}//end withoutInputs()

	/**
	 * Whether the save moves the case to another, named status.
	 *
	 * @param string               $toStatus The status after the save.
	 * @param array<string, mixed> $previous The case before the save.
	 *
	 * @return bool
	 */
	private static function moves(string $toStatus, array $previous): bool {
		return $toStatus !== '' && $toStatus !== (string)($previous['status'] ?? '');
	}//end moves()

	/**
	 * Whether an ending act already wrote the result, so a move without a result input is not asked for one.
	 *
	 * @param string|null          $resultTypeId The result type input, null when none was given.
	 * @param array<string, mixed> $previous     The case before the save.
	 *
	 * @return bool
	 */
	private static function endedAlready(string|null $resultTypeId, array $previous): bool {
		return $resultTypeId === null && self::endedWithResult(previous: $previous) === true;
	}//end endedAlready()

	/**
	 * Close the case when the target closes it, and stamp the entered status's declared fields.
	 *
	 * The one place a moving case gets its closing result, end date, archival
	 * future and declared stamps, for OpenRegister's save path and for the
	 * status-transition engine alike (REQ-STE-12, -13).
	 *
	 * @param array<string, mixed> $case         The case about to be saved
	 * @param string               $caseId       The case's id
	 * @param string               $toStatus     The status the case enters
	 * @param string|null          $resultTypeId The chosen result type of a closing move, or null
	 *
	 * @return array<string, mixed> The case to save
	 *
	 * @throws \RuntimeException When a closing move carries no result type.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function stamp(array $case, string $caseId, string $toStatus, ?string $resultTypeId): array {
		$case = $this->ledger->close(case: $case, caseId: $caseId, toStatus: $toStatus, resultTypeId: $resultTypeId);

		return $this->declarations->stamp(case: $case, toStatus: $toStatus);
	}//end stamp()

	/**
	 * Whether the stored case was already ended with its result written.
	 *
	 * Ended means an ending act on it, or an end date: an administrator's
	 * free-form move into a final status settles the end date and the result
	 * before it moves the status off the edges, and asking for the result
	 * again refused that move with a 500 after the result was written.
	 *
	 * @param array<string, mixed> $previous The case as stored before this save
	 *
	 * @return bool
	 */
	private static function endedWithResult(array $previous): bool {
		$ended = trim((string)($previous[CaseEndingActs::ENDING_FIELD] ?? ''));
		$endDate = trim((string)($previous['endDate'] ?? ''));
		$result = $previous['result'] ?? '';

		return (($ended !== '' || $endDate !== '') && is_string($result) === true && trim($result) !== '');
	}//end endedWithResult()

	/**
	 * A non-empty string input the move carries, or null.
	 *
	 * @param array<string, mixed> $case  The payload
	 * @param string               $input The input's name
	 *
	 * @return string|null
	 */
	private function inputOf(array $case, string $input): ?string {
		$value = ($case[$input] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end inputOf()

	/**
	 * The case's id, from the payload or else from the stored object.
	 *
	 * @param array<string, mixed> $case     The payload
	 * @param array<string, mixed> $previous The stored object
	 *
	 * @return string
	 */
	private function caseIdOf(array $case, array $previous): string {
		foreach ([$case, $previous] as $data) {
			$self = ($data['@self'] ?? []);
			if (is_array($self) === true && isset($self['id']) === true) {
				return (string)$self['id'];
			}

			if (isset($data['id']) === true) {
				return (string)$data['id'];
			}
		}

		return '';
	}//end caseIdOf()
}//end class
