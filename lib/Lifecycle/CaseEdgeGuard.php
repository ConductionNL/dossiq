<?php

/**
 * Dossiq case edge guard.
 *
 * OpenRegister lifecycle guard for a case's status moves (change
 * case-status-on-the-openregister-edges-lifecycle, D-2). OpenRegister calls it
 * with the edge id as the action; the guard reads that edge from the case's own
 * workflow template and runs the checks dossiq runs before a move, in the same
 * order: what must be settled first, the four-eyes rule and payment first, the
 * groups and roles the edge is open to, then the typed guards with the implicit
 * ones (checklist, capacity, approval, entry requirements). The first refusal
 * is the answer, worded as before.
 *
 * Read-only: no mutations, no side effects (ADR-022, ADR-031).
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
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleInputsInterface;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use Override;

/**
 * Allows a case's status edge only when every check dossiq declares for it holds.
 *
 * As OpenRegister's inputs source it also says what a listed closing move asks
 * for: the result, picked from the case type's own results.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseEdgeGuard implements LifecycleTransitionGuardInterface, LifecycleInputsInterface {


	/**
	 * The refusal for an edge the case's template does not list.
	 */
	public const NOT_IN_ROUTES = 'This move is not one of the case type\'s routes.';

	/**
	 * The refusal for a caller outside the edge's groups and roles, as TransitionStep words it.
	 */
	public const NOT_AUTHORIZED = 'You are not in a group this move is open to.';

	/**
	 * The rule name of a refusal for an edge the case's template does not list.
	 */
	public const RULE_NOT_IN_ROUTES = 'transition-not-in-routes';

	/**
	 * The rule name of a refusal for a caller outside the edge's groups and roles, as TransitionStep names it.
	 */
	public const RULE_NOT_AUTHORIZED = 'transition-unauthorized';

	/**
	 * The refusal for a failed guard that carries no message of its own.
	 */
	public const GUARD_FAILED = 'A condition for this move is not met.';

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader $templates     Reads the edge from the case's own template
	 * @param CaseDeclarations       $declarations  What must be settled first, four eyes, payment first
	 * @param TransitionAuthorizer   $authorizer    The groups and roles an edge is open to
	 * @param GuardRegistry          $guardRegistry Evaluates the typed guards
	 * @param TransitionSpecReader   $specReader    The edge's guards with the implicit ones
	 * @param GuardVerdict           $verdict       Builds OpenRegister's allow and deny results
	 * @param ClosingEdgeInputs|null $inputs        What a closing edge asks for; null keeps the declared inputs
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templates,
		private readonly CaseDeclarations $declarations,
		private readonly TransitionAuthorizer $authorizer,
		private readonly GuardRegistry $guardRegistry,
		private readonly TransitionSpecReader $specReader,
		private readonly GuardVerdict $verdict = new GuardVerdict(),
		private readonly ?ClosingEdgeInputs $inputs = null,
	) {
	}//end __construct()

	/**
	 * Decide one edge for one case and one user.
	 *
	 * @param array<string, mixed> $object The case as OpenRegister holds it
	 * @param string               $action The edge id
	 * @param string               $userId The acting user, '' for the system
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		$refusal = $this->refusal(object: $object, action: $action, userId: $userId);
		if ($refusal === null) {
			return $this->verdict->allow();
		}

		return $this->verdict->deny($this->messageOf(refusal: $refusal));
	}//end check()

	/**
	 * What a listed move asks for: a closing edge asks for the result, out of the case type's results.
	 *
	 * Any other edge asks for nothing, and so does an edge the case's template
	 * does not list. Without the inputs reader the declared inputs stay.
	 *
	 * @param array<string, mixed> $object The case as OpenRegister holds it
	 * @param string               $action The edge id
	 * @param string               $userId The reader
	 *
	 * @return list<array{field: string, required?: bool, label?: string, options?: list<array{value: string, label: string}>}>|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) the reader does not change what a move asks for
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function inputsFor(array $object, string $action, string $userId): ?array {
		if ($this->inputs === null) {
			return null;
		}

		$transition = $this->templates->getTransitionForCase(case: $object, transitionId: $action);
		if ($transition === null) {
			return [];
		}

		return $this->inputs->asked(transition: $transition, case: $object);
	}//end inputsFor()

	/**
	 * Decide one edge on the case as it is stored, before the move.
	 *
	 * OpenRegister hands a plain guard the INCOMING data, which already
	 * carries the status the case is moving to. The implicit checklist guard
	 * reads the status the case is in, so on the incoming data it judged the
	 * target's checklist: a case could not enter a status whose required item
	 * is the very task entering it creates. dossiq's own pre-check judges the
	 * stored case, and so does this, so both answer the same move the same way.
	 *
	 * @param LifecycleGuardContext $context The incoming data, the stored case, the edge id and the caller
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/changes/case-status-on-the-openregister-edges-lifecycle/specs/case-status-machinery/spec.md
	 */
	#[Override]
	public function checkTransition(LifecycleGuardContext $context): GuardResult {
		return $this->check(object: $this->storedCase(context: $context), action: $context->action, userId: $context->userId);
	}//end checkTransition()

	/**
	 * The stored case, with its id.
	 *
	 * @param LifecycleGuardContext $context The guard context
	 *
	 * @return array<string, mixed>
	 */
	private function storedCase(LifecycleGuardContext $context): array {
		$stored = $context->storedData();
		if ($this->caseIdOf(object: $stored) === '') {
			$stored['id'] = $context->uuid();
		}

		return $stored;
	}//end storedCase()

	/**
	 * The first refusal of one edge for one case and one user, typed as the engine throws it, or null.
	 *
	 * A RefusedException carries the rule, the sentence and the HTTP status; a
	 * GuardFailedException carries every failed guard, as the case page lists
	 * them (design D-9). Callers that answer a person use this before asking
	 * OpenRegister to perform the move, which runs check() again.
	 *
	 * @param array<string, mixed> $object The case
	 * @param string               $action The edge id
	 * @param string               $userId The acting user, '' for the system
	 *
	 * @return RefusedException|GuardFailedException|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function refusal(array $object, string $action, string $userId): RefusedException|GuardFailedException|null {
		$transition = $this->templates->getTransitionForCase(case: $object, transitionId: $action);
		if ($transition === null) {
			return new RefusedException(rule: self::RULE_NOT_IN_ROUTES, sentence: self::NOT_IN_ROUTES, status: RefusedException::STATUS_REFUSED);
		}

		return $this->judge(transition: $transition, object: $object, caseId: $this->caseIdOf(object: $object), userId: $userId)->refusal;
	}//end refusal()

	/**
	 * Judge one loaded edge for one case and one user: the first refusal, and every guard evaluated.
	 *
	 * The checks run in the engine's order: what must be settled first, four
	 * eyes and payment first, the groups and roles the edge is open to, then
	 * the typed guards with the implicit ones. The status-transition engine
	 * calls this with the edge it already loaded, so the move it writes and
	 * the refusal it answers come from this one place.
	 *
	 * @param array<string, mixed> $transition The edge
	 * @param array<string, mixed> $object     The case
	 * @param string               $caseId     The case's id
	 * @param string               $userId     The acting user, '' for the system
	 *
	 * @return EdgeJudgement
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function judge(array $transition, array $object, string $caseId, string $userId): EdgeJudgement {
		try {
			$this->declarations->assertOpen(transition: $transition, case: $object, caseId: $caseId, userId: $userId);
		} catch (RefusedException $refused) {
			return new EdgeJudgement(refusal: $refused);
		}

		if ($this->authorizer->isTransitionGroupAuthorized(transition: $transition, userId: $userId) === false) {
			return new EdgeJudgement(
				refusal: new RefusedException(rule: self::RULE_NOT_AUTHORIZED, sentence: self::NOT_AUTHORIZED, status: RefusedException::STATUS_FORBIDDEN)
			);
		}

		$evaluated = $this->evaluatedGuards(transition: $transition, object: $object, userId: $userId);
		$failed = array_values(array_filter($evaluated, static fn (array $guard): bool => ($guard['passed'] ?? false) !== true));
		if ($failed !== []) {
			return new EdgeJudgement(refusal: new GuardFailedException(failedGuards: $failed), evaluatedGuards: $evaluated);
		}

		return new EdgeJudgement(refusal: null, evaluatedGuards: $evaluated);
	}//end judge()

	/**
	 * Every guard evaluated, typed and implicit, in evaluation order.
	 *
	 * @param array<string, mixed> $transition The edge
	 * @param array<string, mixed> $object     The case
	 * @param string               $userId     The acting user
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function evaluatedGuards(array $transition, array $object, string $userId): array {
		$guards = $this->specReader->guardsWithImplicit(
			transition: $transition,
			approvalsWired: $this->guardRegistry->knows(type: GuardRegistry::APPROVAL_GATE),
			entryGuardWired: $this->guardRegistry->knows(type: GuardRegistry::STATUS_ENTRY_REQUIREMENTS),
		);

		return $this->guardRegistry->evaluateAll(guards: $guards, case: $object, userId: $userId);
	}//end evaluatedGuards()

	/**
	 * The one message a typed refusal reduces to: the sentence, or the first failed guard's message.
	 *
	 * @param RefusedException|GuardFailedException $refusal The refusal
	 *
	 * @return string
	 */
	private function messageOf(RefusedException|GuardFailedException $refusal): string {
		if ($refusal instanceof RefusedException) {
			return $refusal->getSentence();
		}

		$first = ($refusal->getFailedGuards()[0] ?? []);
		$message = (string)($first['failureMessage'] ?? '');
		if ($message === '') {
			return self::GUARD_FAILED;
		}

		return $message;
	}//end messageOf()

	/**
	 * The case's id from the object OpenRegister passes.
	 *
	 * @param array<string, mixed> $object The case
	 *
	 * @return string
	 */
	private function caseIdOf(array $object): string {
		$self = ($object['@self'] ?? []);
		if (is_array($self) === true && isset($self['id']) === true) {
			return (string)$self['id'];
		}

		return (string)($object['id'] ?? ($object['uuid'] ?? ''));
	}//end caseIdOf()
}//end class
