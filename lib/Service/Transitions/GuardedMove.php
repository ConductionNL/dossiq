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

use OCA\Dossiq\Lifecycle\CaseEdgeGuard;
use OCA\Dossiq\Lifecycle\CaseMoveAftermath;
use OCA\Dossiq\Lifecycle\CaseMoveStamp;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use Psr\Log\LoggerInterface;

/**
 * Loads the asked move, judges it, writes it in one save and runs what follows.
 *
 * The checks, the stamp and the aftermath are the ones OpenRegister's edges
 * lifecycle runs (`CaseEdgeGuard`, `CaseMoveStamp`, `CaseMoveAftermath`), so a
 * move through the status-transition engine and a move through OpenRegister
 * run one code path (change case-status-on-the-openregister-edges-lifecycle,
 * task 2.4).
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class GuardedMove {

	/**
	 * The checks before a move.
	 *
	 * @var CaseEdgeGuard
	 */
	private readonly CaseEdgeGuard $edgeGuard;

	/**
	 * What a move writes on the case in its one save.
	 *
	 * @var CaseMoveStamp
	 */
	private readonly CaseMoveStamp $moveStamp;

	/**
	 * What follows a written move: retime, record, dispatch, write back.
	 *
	 * @var CaseMoveAftermath
	 */
	private readonly CaseMoveAftermath $aftermath;

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader $templates     Reads the asked edge from the case's own template
	 * @param CaseDeclarations       $declarations  What the case declares about its status and its moves
	 * @param TransitionAuthorizer   $authorizer    The groups and roles an edge is open to
	 * @param GuardRegistry          $guardRegistry Evaluates the typed guards
	 * @param TransitionSpecReader   $specReader    The edge's guards and actions
	 * @param CaseMoveLedger         $ledger        What a move writes, and what earlier moves wrote
	 * @param TransitionLabel        $labels        A transition's label as text
	 * @param LoggerInterface        $logger        Notes a move its guards refused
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
	) {
		$this->edgeGuard = new CaseEdgeGuard(
			templates: $templates,
			declarations: $declarations,
			authorizer: $authorizer,
			guardRegistry: $guardRegistry,
			specReader: $specReader,
		);
		$this->moveStamp = new CaseMoveStamp(ledger: $ledger, declarations: $declarations);
		$this->aftermath = new CaseMoveAftermath(declarations: $declarations, specReader: $specReader, ledger: $ledger);
	}//end __construct()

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
		// writing and abort if its status changed since we read it.
		$caseAtSave = $this->ledger->reloadUnchanged(caseId: $ask->caseId, readVersion: $step->readVersion(), currentId: $step->currentId());

		[$saved, $savedVersion] = $this->writeMove(step: $step, caseAtSave: $caseAtSave);

		// After the save: retime the status clocks, record the move, dispatch
		// the entered status's checklist actions and then the edge's own.
		$recorded = $this->aftermath->follow(
			caseId: $ask->caseId,
			case: $saved,
			transition: $step->transition,
			move: $step->move(comment: $comment, evaluatedGuards: $evaluatedGuards)
		);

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
	 * Settle everything this move writes on the case, and write it, once.
	 *
	 * The closing result, the declared stamps and the status land in ONE save:
	 * two saves is two chances for the bookkeeping to go missing while the
	 * status lands. REQ-STE-12: a closing move without its result is refused
	 * here, before the mutation. REQ-STE-5-002: the status mutation happens
	 * before any side effect, and the `@self.version` read first travels with
	 * the payload, so the store refuses a write another move got in front of.
	 *
	 * @param TransitionStep       $step       The move on the case as first read.
	 * @param array<string, mixed> $caseAtSave The case as re-read immediately before writing.
	 *
	 * @return array{0: array<string, mixed>, 1: int} The saved case and its new version.
	 *
	 * Fails: When a closing transition carries no result type.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	private function writeMove(TransitionStep $step, array $caseAtSave): array {
		$toStatus = $step->toStatus();
		$caseAtSave = $this->moveStamp->stamp(
			case: $caseAtSave,
			caseId: $step->ask->caseId,
			toStatus: $toStatus,
			resultTypeId: $step->ask->resultTypeId,
		);

		return $this->ledger->save(case: $caseAtSave, toStatus: $toStatus, readVersion: $step->readVersion());
	}//end writeMove()
}//end class
