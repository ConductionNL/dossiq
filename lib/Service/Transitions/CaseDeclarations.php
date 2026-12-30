<?php

/**
 * What a case declares about its status and its moves
 *
 * The read side of the status-transition engine. An administrator declares on
 * the status what it waits on and how long it may last, on the transition what
 * must be closed first and who may take it, and on the status the work it
 * brings. The engine asks all of that here and nowhere else.
 *
 * Nothing here writes to the store: the one use of it is reading the row of a
 * status. `stamp()` answers a payload the engine has saved by
 * {@see CaseMoveLedger}, and `retime()` talks to the term engine.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ExternalHomeInterface;
use OCA\Dossiq\Service\Status\StatusDeclarations;

/**
 * One reader over what a status, a transition and a checklist declare.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseDeclarations {
	/**
	 * The rule name of a refusal for a case another application handles.
	 */
	public const RULE_HANDLED_ELSEWHERE = 'case-handled-elsewhere';

	/**
	 * Constructor.
	 *
	 * @param StatusDeclarations $statuses What a status declares about itself.
	 * @param TransitionDeclarations $moves What a transition declares about itself.
	 * @param OfferedTransitions $offered Which moves a case offers and which it withholds.
	 * @param StatusChecklist $checklist The checklist a status brings with it.
	 * @param CaseStatusStore $store Reads the row of a status.
	 * @param PaymentFirstRule|null $paymentFirst Refuses a move while the case type requires payment first and it is not settled.
	 * @param ExternalHomeInterface|null $externalHome Refuses every move on a case another application handles.
	 */
	public function __construct(
		private readonly StatusDeclarations $statuses,
		private readonly TransitionDeclarations $moves,
		private readonly OfferedTransitions $offered,
		private readonly StatusChecklist $checklist,
		private readonly CaseStatusStore $store,
		private readonly ?PaymentFirstRule $paymentFirst = null,
		private readonly ?ExternalHomeInterface $externalHome = null,
	) {
	}//end __construct()

	/**
	 * The name, the colour and the description of a status, as its row holds them.
	 *
	 * @param string $statusTypeId The status.
	 *
	 * @return array{statusName: string, statusColour: string, statusDescription: string}
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function statusFacts(string $statusTypeId): array {
		return [
			'statusName' => $this->store->lookupStatusName(statusTypeId: $statusTypeId),
			'statusColour' => $this->store->lookupStatusColour(statusTypeId: $statusTypeId),
			'statusDescription' => $this->store->lookupStatusDescription(statusTypeId: $statusTypeId),
		];
	}//end statusFacts()

	/**
	 * What the status the case is in declares: who it waits on, how long it has lasted, how it was derived.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, mixed> `waitingOn`, `dwell` and `derivation`.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function panel(array $case): array {
		return $this->statuses->panelFor(case: $case);
	}//end panel()

	/**
	 * Which of a workflow's transitions this case offers this user, and which it withholds and why.
	 *
	 * @param array<int, mixed> $transitions The transitions of the workflow the case runs on.
	 * @param array<string, mixed> $case The case.
	 * @param string $currentId The status the case is in.
	 * @param string $userId The user asking.
	 *
	 * @return array{transitions: array<int, array<string, mixed>>, withheld: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function offered(array $transitions, array $case, string $currentId, string $userId): array {
		$sorted = $this->offered->from(transitions: $transitions, case: $case, currentId: $currentId, userId: $userId);

		return $this->blockedWhenHandledElsewhere(sorted: $sorted, case: $case);
	}//end offered()

	/**
	 * Grey every offered move of a case another application handles, naming where the work is.
	 *
	 * 🔴 THE WRITE ALREADY REFUSES (assertHandledHere); THE OFFER MUST SAY SO
	 * BEFOREHAND. A move left enabled sends the handler into a refusal they
	 * could have read on the button. The moves stay listed, blocked by a failed
	 * guard carrying the sentence, because a move that vanished would read as a
	 * permission problem.
	 *
	 * @param array{transitions: array<int, array<string, mixed>>, withheld: array<int, array<string, mixed>>} $sorted The offered and withheld moves.
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array{transitions: array<int, array<string, mixed>>, withheld: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	private function blockedWhenHandledElsewhere(array $sorted, array $case): array {
		$elsewhere = (string)$this->externalHome?->whereTheWorkIs(case: $case);
		if ($elsewhere === '') {
			return $sorted;
		}

		$guard = ['type' => self::RULE_HANDLED_ELSEWHERE, 'passed' => false, 'failureMessage' => $elsewhere];
		foreach ($sorted['transitions'] as $index => $entry) {
			$sorted['transitions'][$index] = self::blockedBy(entry: $entry, guard: $guard);
		}

		return $sorted;
	}//end blockedWhenHandledElsewhere()

	/**
	 * An offered move with a failed guard put first.
	 *
	 * @param array<string, mixed> $entry The offered move.
	 * @param array<string, mixed> $guard The failed guard.
	 *
	 * @return array<string, mixed>
	 */
	private static function blockedBy(array $entry, array $guard): array {
		$failed = $entry['failedGuards'] ?? [];
		if (is_array($failed) === false) {
			$failed = [];
		}

		$entry['guardsPassed'] = false;
		$entry['failedGuards'] = array_merge([$guard], array_values($failed));

		return $entry;
	}//end blockedBy()

	/**
	 * Refuse a move its own declaration withholds: a case handled elsewhere, an open dependency, four eyes, then the payment rule.
	 *
	 * @param array<string, mixed> $transition The transition.
	 * @param array<string, mixed> $case The case.
	 * @param string $caseId The case uuid.
	 * @param string $userId The user taking the move.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case is handled elsewhere, something the move waits on is open,
	 *                          four eyes refuses the user, or the payment is owed first.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function assertOpen(array $transition, array $case, string $caseId, string $userId): void {
		$this->assertHandledHere(case: $case);
		$this->assertNothingWithheld(transition: $transition, case: $case);
		$this->assertFourEyes(transition: $transition, taker: ['caseId' => $caseId, 'userId' => $userId]);
		$this->paymentFirst?->assertSettled(case: $case, caseId: $caseId);
	}//end assertOpen()

	/**
	 * Refuse a move on a case another application handles, with the sentence that names where the work is.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the case is homed in another application.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	private function assertHandledHere(array $case): void {
		$elsewhere = (string)$this->externalHome?->whereTheWorkIs(case: $case);
		if ($elsewhere === '') {
			return;
		}

		throw new RefusedException(rule: self::RULE_HANDLED_ELSEWHERE, sentence: $elsewhere, status: RefusedException::STATUS_REFUSED);
	}//end assertHandledHere()

	/**
	 * Refuse a move that waits on an open dependency.
	 *
	 * @param array<string, mixed> $transition The transition.
	 * @param array<string, mixed> $case       The case.
	 *
	 * @return void
	 *
	 * @throws RefusedException When something the move waits on is open.
	 */
	private function assertNothingWithheld(array $transition, array $case): void {
		$withheld = $this->moves->withheldReasons(transition: $transition, case: $case);
		if ($withheld !== []) {
			throw new RefusedException(
				rule: 'transition-dependency-open',
				sentence: 'This move is waiting on ' . $withheld[0] . '.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertNothingWithheld()

	/**
	 * Refuse a move four eyes withholds from the user taking it.
	 *
	 * @param array<string, mixed>                  $transition The transition.
	 * @param array{caseId: string, userId: string} $taker      The case uuid and the user taking the move.
	 *
	 * @return void
	 *
	 * @throws RefusedException When four eyes refuses the user.
	 */
	private function assertFourEyes(array $transition, array $taker): void {
		$refusal = $this->moves->fourEyesRefusal(transition: $transition, caseId: $taker['caseId'], userId: $taker['userId']);
		if ($refusal !== null) {
			throw new RefusedException(
				rule: 'transition-four-eyes',
				sentence: $this->moves->refusalSentence(refusal: $refusal),
				status: RefusedException::STATUS_FORBIDDEN,
			);
		}
	}//end assertFourEyes()

	/**
	 * The case payload with the bookkeeping of the status it enters. Saved by the caller.
	 *
	 * @param array<string, mixed> $case The case payload about to be saved.
	 * @param string $toStatus The status being entered.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function stamp(array $case, string $toStatus): array {
		return $this->statuses->applyStatusChange(case: $case, toStatus: $toStatus);
	}//end stamp()

	/**
	 * Stop the clock on the status the case left and start one on the status it entered.
	 *
	 * Called after the save, never before it.
	 *
	 * @param string $caseId The case uuid.
	 * @param string $toStatus The status entered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function retime(string $caseId, string $toStatus): void {
		$this->statuses->retime(caseId: $caseId, toStatus: $toStatus);
	}//end retime()

	/**
	 * The actions the entered status brings with it.
	 *
	 * @param string $statusTypeId The status entered.
	 * @param array<string, mixed> $case The saved case.
	 * @param string $actor The acting user.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function checklistActions(string $statusTypeId, array $case, string $actor): array {
		return $this->checklist->actionsFor(statusTypeId: $statusTypeId, case: $case, actor: $actor);
	}//end checklistActions()
}//end class
