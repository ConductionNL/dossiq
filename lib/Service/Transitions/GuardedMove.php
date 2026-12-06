<?php

/**
 * Dossiq status transitions: a guarded move, from the ask to its aftermath.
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
use OCA\Dossiq\Lifecycle\CaseEdgeGuard;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Loads the asked move, judges it, and has OpenRegister perform it along the edge.
 *
 * The case's status moves on OpenRegister's edges lifecycle (change
 * case-status-on-the-openregister-edges-lifecycle, 4.1, 4.2). The judgement
 * here is the courtesy that answers in dossiq's typed refusals (D-9); the rule
 * is OpenRegister's save path, which runs the same `CaseEdgeGuard`, then
 * `CaseMoveStamp` on the payload, and after the commit fires the event the
 * `CaseMoveEffects` listener records, retimes and dispatches on. The move as
 * the engine knows it travels to that listener, and the written record back,
 * through `CaseMoveNotes`.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class GuardedMove {

	/**
	 * The checks before a move.
	 *
	 * @var CaseEdgeGuard
	 */
	private readonly CaseEdgeGuard $edgeGuard;

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader $templates     Reads the asked edge from the case's own template
	 * @param CaseDeclarations       $declarations  What the case declares about its status and its moves
	 * @param TransitionAuthorizer   $authorizer    The groups and roles an edge is open to
	 * @param GuardRegistry          $guardRegistry Evaluates the typed guards
	 * @param TransitionSpecReader   $specReader    The edge's guards and actions
	 * @param CaseMoveLedger         $ledger        Reads the case, and re-reads it before the move
	 * @param TransitionLabel        $labels        A transition's label as text
	 * @param LoggerInterface        $logger        Notes a move its guards refused
	 * @param OpenRegisterCaseMovesInterface $moves OpenRegister's moves along the case's edges
	 * @param CaseMoveNotes          $notes         Carries the move to the listener and its record back
	 * @param IUserSession           $userSession   The acting user when none is named
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templates,
		CaseDeclarations $declarations,
		TransitionAuthorizer $authorizer,
		GuardRegistry $guardRegistry,
		TransitionSpecReader $specReader,
		private readonly CaseMoveLedger $ledger,
		private readonly TransitionLabel $labels,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterCaseMovesInterface $moves,
		private readonly CaseMoveNotes $notes,
		private readonly IUserSession $userSession,
	) {
		$this->edgeGuard = new CaseEdgeGuard(
			templates: $templates,
			declarations: $declarations,
			authorizer: $authorizer,
			guardRegistry: $guardRegistry,
			specReader: $specReader,
		);
	}//end __construct()

	/**
	 * Carry out a guarded transition, by the named user or the session's.
	 *
	 * @param string      $caseId       Case UUID
	 * @param string      $transitionId Transition id from the workflow the case runs on
	 * @param string|null $comment      Optional free-form comment
	 * @param string|null $userId       Optional explicit user UID; defaults to the session's
	 * @param string|null $resultTypeId ResultType chosen for a closing transition
	 *
	 * @return array<string, mixed> As executeAsked().
	 *
	 * Fails: As perform().
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function execute(
		string $caseId,
		string $transitionId,
		?string $comment,
		?string $userId = null,
		?string $resultTypeId = null,
	): array {
		$actor = ActingUser::uid(session: $this->userSession, explicit: $userId);

		return $this->executeAsked(
			ask: new TransitionAsk(caseId: $caseId, transitionId: $transitionId, userId: $actor, resultTypeId: $resultTypeId),
			comment: $comment,
		);
	}//end execute()

	/**
	 * Carry out a guarded transition as asked, and say what it did.
	 *
	 * The way in for a caller that says more about the move than execute()
	 * takes: the assistant's tool asks with `via` set, so the record says the
	 * handler made the move through the assistant (REQ-CRS-24).
	 *
	 * @param TransitionAsk $ask     The move as asked, with its acting user.
	 * @param string|null   $comment Optional free-form comment
	 *
	 * @return array{
	 *     status: string,
	 *     statusRecord: array<string, mixed>,
	 *     dispatchedActions: array<int, array<string, mixed>>,
	 *     failedActions: array<int, array{type: string, error: string}>,
	 *     version: int,
	 * }
	 *         `status` is `ok`, or `partial` when the case moved and an action it should have brought did not run.
	 *
	 * Fails: As perform().
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function executeAsked(TransitionAsk $ask, ?string $comment): array {
		[$recorded, $version] = $this->perform(ask: $ask, comment: $comment);

		return ((new MoveOutcome(logger: $this->logger))->of(caseId: $ask->caseId, recorded: $recorded) + ['version' => $version]);
	}//end executeAsked()

	/**
	 * Perform a move as asked, by the user the ask names.
	 *
	 * @param TransitionAsk $ask     The move as asked, with its acting user.
	 * @param string|null   $comment Optional free-form comment
	 *
	 * @return array{0: array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}, 1: int}
	 *         The written-back status record with the dispatched-action results, and the case's new version.
	 *
	 * Fails: A GuardFailedException when a guard fails; a RefusedException when the
	 *      from-status, a declaration or the group gate refuses; otherwise when the
	 *      case or transition is not found, the transition names no target, the case
	 *      changed since it was read, or a closing move carries no result type.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function perform(TransitionAsk $ask, ?string $comment): array {
		$step = $this->stepFor(ask: $ask);
		$evaluatedGuards = $this->assertAllowed(step: $step);
		$step->assertHasTarget();

		// H2: Optimistic concurrency guard. Re-load the case immediately before
		// asking and abort if its status changed since we read it.
		$this->ledger->reloadUnchanged(caseId: $ask->caseId, readVersion: $step->readVersion(), currentId: $step->currentId());

		$this->notes->keepMove(caseId: $ask->caseId, move: $step->move(comment: $comment, evaluatedGuards: $evaluatedGuards));
		try {
			$saved = $this->askOpenRegister(ask: $ask, comment: $comment);
		} finally {
			// Taken by the listener on a committed move; dropped when the move was refused.
			$this->notes->takeMove(caseId: $ask->caseId);
		}

		$savedVersion = (int)(($saved['@self']['version'] ?? ($saved['version'] ?? 0)));

		// The listener wrote the record and dispatched the actions; without its
		// outcome (an effect failed, it logged why) the move still stands.
		$recorded = ($this->notes->takeOutcome(caseId: $ask->caseId) ?? [[], []]);

		return [$recorded, $savedVersion];
	}//end perform()

	/**
	 * Load the case and the transition a move asks for.
	 *
	 * @param TransitionAsk $ask The move as asked.
	 *
	 * @return TransitionStep The move on the loaded case.
	 *
	 * Fails: When the case or the transition does not exist.
	 */
	private function stepFor(TransitionAsk $ask): TransitionStep {
		$loaded = $ask->present(found: $this->ledger->load(caseId: $ask->caseId), error: 'case_not_found');
		$transition = $ask->present(
			found: $this->templates->getTransitionForCase(case: $loaded, transitionId: $ask->transitionId),
			error: 'transition_not_found'
		);

		// The move is recorded with its label's source text. A recorded label
		// names an act (FourEyesRule reads who performed it), so it must not
		// depend on the language of the person who moved the case.
		if (array_key_exists('label', $transition) === true) {
			$transition['label'] = $this->labels->source(transition: $transition);
		}

		return new TransitionStep(ask: $ask, caseData: $loaded, transition: $transition);
	}//end stepFor()

	/**
	 * Re-evaluate every server-side precondition for a move, through the case edge guard.
	 *
	 * @param TransitionStep $step The move on the loaded case, with the acting user
	 *
	 * @return array<int, array<string, mixed>> Every guard evaluated, for the status record
	 *
	 * Fails: A RefusedException when the from-status, a declaration or the
	 *      group gate refuses, a GuardFailedException when any guard fails
	 */
	private function assertAllowed(TransitionStep $step): array {
		$step->assertStartsFromCurrent();
		$ask = $step->ask;

		// Re-asked on the server: the list a browser holds was true when it was
		// fetched. Withholding is the courtesy; this is the rule.
		$judgement = $this->edgeGuard->judge(transition: $step->transition, object: $step->caseData, caseId: $ask->caseId, userId: $ask->userId);
		if ($judgement->guardsFailed() === true) {
			$this->logger->info('StatusTransitionService: guards failed', ['caseId' => $ask->caseId, 'transitionId' => $ask->transitionId]);
		}

		$judgement->assertAllowed();

		return $judgement->evaluatedGuards;
	}//end assertAllowed()

	/**
	 * Ask OpenRegister to move the case along the edge, with the move's inputs.
	 *
	 * The closing result type and the comment travel as the edge's declared
	 * inputs; `CaseMoveStamp` takes them off the payload before the save. A
	 * named user moves as that user; a move with no user (a cascade, a
	 * decision applied in the background) is dossiq's own and moves as the
	 * system, after the judgement above.
	 *
	 * @param TransitionAsk $ask     The move as asked.
	 * @param string|null   $comment The free-form comment.
	 *
	 * @return array<string, mixed> The saved case.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function askOpenRegister(TransitionAsk $ask, ?string $comment): array {
		$inputs = [];
		if ($ask->resultTypeId !== null && $ask->resultTypeId !== '') {
			$inputs['resultType'] = $ask->resultTypeId;
		}

		if ($comment !== null && $comment !== '') {
			$inputs['moveComment'] = $comment;
		}

		if ($ask->userId === '') {
			return $this->moves->moveAsSystem(caseId: $ask->caseId, edgeId: $ask->transitionId, inputs: $inputs);
		}

		return $this->moves->move(caseId: $ask->caseId, edgeId: $ask->transitionId, inputs: $inputs, userId: $ask->userId);
	}//end askOpenRegister()
}//end class
