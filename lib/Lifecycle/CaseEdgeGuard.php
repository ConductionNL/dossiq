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
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use Override;

/**
 * Allows a case's status edge only when every check dossiq declares for it holds.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseEdgeGuard implements LifecycleGuardInterface {

	/**
	 * The refusal for an edge the case's template does not list.
	 */
	public const NOT_IN_ROUTES = 'This move is not one of the case type\'s routes.';

	/**
	 * The refusal for a caller outside the edge's groups and roles, as TransitionStep words it.
	 */
	public const NOT_AUTHORIZED = 'You are not in a group this move is open to.';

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
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templates,
		private readonly CaseDeclarations $declarations,
		private readonly TransitionAuthorizer $authorizer,
		private readonly GuardRegistry $guardRegistry,
		private readonly TransitionSpecReader $specReader,
		private readonly GuardVerdict $verdict = new GuardVerdict(),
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
		$transition = $this->templates->getTransitionForCase(case: $object, transitionId: $action);
		if ($transition === null) {
			return $this->verdict->deny(self::NOT_IN_ROUTES);
		}

		try {
			$this->declarations->assertOpen(transition: $transition, case: $object, caseId: $this->caseIdOf(object: $object), userId: $userId);
		} catch (RefusedException $refused) {
			return $this->verdict->deny($refused->getSentence());
		}

		if ($this->authorizer->isTransitionGroupAuthorized(transition: $transition, userId: $userId) === false) {
			return $this->verdict->deny(self::NOT_AUTHORIZED);
		}

		return $this->guardsVerdict(transition: $transition, object: $object, userId: $userId);
	}//end check()

	/**
	 * The typed and implicit guards' verdict: the first failure's message, or allow.
	 *
	 * @param array<string, mixed> $transition The edge
	 * @param array<string, mixed> $object     The case
	 * @param string               $userId     The acting user
	 *
	 * @return GuardResult
	 */
	private function guardsVerdict(array $transition, array $object, string $userId): GuardResult {
		$guards = $this->specReader->guardsWithImplicit(
			transition: $transition,
			approvalsWired: $this->guardRegistry->knows(type: GuardRegistry::APPROVAL_GATE),
			entryGuardWired: $this->guardRegistry->knows(type: GuardRegistry::STATUS_ENTRY_REQUIREMENTS),
		);

		foreach ($this->guardRegistry->evaluateAll(guards: $guards, case: $object, userId: $userId) as $evaluated) {
			if (($evaluated['passed'] ?? false) !== true) {
				$message = (string)($evaluated['failureMessage'] ?? '');
				if ($message === '') {
					$message = self::GUARD_FAILED;
				}

				return $this->verdict->deny($message);
			}
		}

		return $this->verdict->allow();
	}//end guardsVerdict()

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
