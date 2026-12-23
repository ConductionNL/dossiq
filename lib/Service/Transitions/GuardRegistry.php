<?php

/**
 * Dossiq Guard Registry.
 *
 * Strategy-pattern registry mapping guard `type` strings to the corresponding
 * GuardEvaluatorInterface implementations. Built-in evaluators are injected
 * via DI; downstream specs MAY register additional types via
 * `registerEvaluator()` (e.g. an integration hook in `Application::register()`).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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

namespace OCA\Dossiq\Service\Transitions;

use Psr\Log\LoggerInterface;

/**
 * Registry of guard evaluators keyed by guard type.
 *
 * @spec openspec/changes/status-transition-engine/tasks.md#T06
 */
class GuardRegistry {

	/**
	 * The guard type every transition is checked against, template or not.
	 *
	 * The list it reads is authored on the STATUS, so a transition that never
	 * names it is still subject to it — see StatusChecklistGuard.
	 */
	public const STATUS_CHECKLIST = 'statusChecklist';

	/**
	 * The other guard type every transition is checked against.
	 *
	 * The limit is authored on the STATUS BEING ENTERED, so a transition that
	 * never names it is still subject to it — see CapacityGuard. Unlike the
	 * checklist it needs one value from the transition, `toStatus`, because it
	 * evaluates the status the case is moving INTO rather than the one it is
	 * in.
	 */
	public const STATUS_CAPACITY = 'statusCapacity';

	/**
	 * The documents a status requires before a case enters it, appended by the engine.
	 */
	public const STATUS_ENTRY_REQUIREMENTS = 'statusEntryRequirements';

	/**
	 * The guard type every transition is checked against for a walked approval.
	 *
	 * The case type decides which acts it gates, so a transition that never
	 * names it is still subject to it: see ApprovalGuard.
	 */
	public const APPROVAL_GATE = 'approvalGate';

	/**
	 * Whether a case's documents are gathered, or gathered and every one assessed.
	 */
	public const DOCUMENT_ASSESSMENT = 'documentAssessment';

	/**
	 * Registered evaluators keyed by guard type.
	 *
	 * @var array<string, GuardEvaluatorInterface>
	 */
	private array $evaluators = [];

	/**
	 * Constructor.
	 *
	 * @param ChecklistGuard $checklist Built-in checklist evaluator
	 * @param RequiredFieldGuard $requiredField Built-in required-field evaluator
	 * @param RequiredDocumentGuard $requiredDocument Built-in required-document evaluator
	 * @param RoleGuard $roleGuard Built-in role evaluator
	 * @param DelegatedAuthorityGuard $authority Asks decidiq whether the acting person holds the authority
	 * @param StatusChecklistGuard $statusChecklist Required-items-of-the-current-status evaluator
	 * @param CapacityGuard $capacity Capacity-of-the-status-being-entered evaluator
	 * @param LoggerInterface $logger Logger for unknown guard types
	 * @param ApprovalGuard|null $approvalGuard The walked-approval evaluator. Optional, so a
	 *                                          registry built before it existed builds as it did.
	 * @param DocumentAssessmentGuard|null $documentAssessment Whether a case's documents are gathered
	 *                                          and assessed. Optional for the same reason.
	 * @param StatusEntryRequirementsGuard|null $entryRequirements The documents the status being entered
	 *                                          requires. Optional for the same reason.
	 * @param DateReachedGuard|null $dateReached Whether a date on the case is reached. Optional for the
	 *                                          same reason.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Twelve: one evaluator per guard kind, which is
	 *   what this registry is. The container builds it, and nothing calls registerEvaluator(),
	 *   so a guard kind that is not a parameter is not registered at all.
	 */
	public function __construct(
		ChecklistGuard $checklist,
		RequiredFieldGuard $requiredField,
		RequiredDocumentGuard $requiredDocument,
		RoleGuard $roleGuard,
		DelegatedAuthorityGuard $authority,
		StatusChecklistGuard $statusChecklist,
		CapacityGuard $capacity,
		private readonly LoggerInterface $logger,
		?ApprovalGuard $approvalGuard = null,
		?DocumentAssessmentGuard $documentAssessment = null,
		?StatusEntryRequirementsGuard $entryRequirements = null,
		?DateReachedGuard $dateReached = null,
	) {
		$this->evaluators = [
			'checklist' => $checklist,
			'requiredField' => $requiredField,
			'requiredDocument' => $requiredDocument,
			'roleGuard' => $roleGuard,
			'delegatedAuthorityGuard' => $authority,
			// The legacy key stays answered: workflow definitions stored on live
			// instances still name it with no config, and an unknown guard type
			// refuses every transition. Its act key was the case property below.
			'mandaatGuard' => $authority->withDefaults(defaults: ['actField' => 'mandaatCategorie']),
			// Registered like any other type, but declared by no template: the
			// engine appends it to every transition's guard list itself.
			self::STATUS_CHECKLIST => $statusChecklist,
			// Appended by the engine too, and carrying the one thing it needs
			// from the transition: which status is being entered.
			self::STATUS_CAPACITY => $capacity,
		];

		if ($approvalGuard !== null) {
			$this->evaluators[self::APPROVAL_GATE] = $approvalGuard;
		}

		if ($documentAssessment !== null) {
			$this->evaluators[self::DOCUMENT_ASSESSMENT] = $documentAssessment;
		}

		if ($entryRequirements !== null) {
			$this->evaluators[self::STATUS_ENTRY_REQUIREMENTS] = $entryRequirements;
		}

		if ($dateReached !== null) {
			$this->evaluators['dateReached'] = $dateReached;
		}
	}//end __construct()

	/**
	 * Whether an evaluator answers for a guard type.
	 *
	 * The engine asks before it appends an implicit guard. An implicit guard
	 * with no evaluator would be answered "Onbekende guard" and refuse every
	 * transition of every case, which is a broken engine, not a closed gate.
	 *
	 * @param string $type Guard type identifier
	 *
	 * @return bool True when the type is registered
	 *
	 * @spec openspec/changes/decision-outcomes-on-the-case/specs/besluitvorming-leaf/spec.md
	 */
	public function knows(string $type): bool {
		return isset($this->evaluators[$type]);
	}//end knows()

	/**
	 * Register an additional evaluator (DI extension point).
	 *
	 * @param string $type Guard type identifier
	 * @param GuardEvaluatorInterface $evaluator Evaluator implementation
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function registerEvaluator(string $type, GuardEvaluatorInterface $evaluator): void {
		$this->evaluators[$type] = $evaluator;
	}//end registerEvaluator()

	/**
	 * Evaluate every guard in declaration order and collect snapshots.
	 *
	 * @param array<int, array<string, mixed>> $guards List of guard configs
	 * @param array<string, mixed> $case The case
	 * @param string $userId Current user UID
	 *
	 * @return array<int, array{type: string, passed: bool, failureMessage: ?string, details?: array<string, mixed>}>
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function evaluateAll(array $guards, array $case, string $userId): array {
		$results = [];
		foreach ($guards as $guard) {
			$type = (string)($guard['type'] ?? '');
			if ($type === '') {
				continue;
			}

			$this->warnOnNestedConfig(type: $type, guard: $guard);

			if (isset($this->evaluators[$type]) === false) {
				$this->logger->warning('Unknown guard type', ['type' => $type]);
				$results[] = [
					'type' => $type,
					'passed' => false,
					'failureMessage' => 'Onbekende guard',
					'details' => ['unknown' => true],
				];
				continue;
			}

			$result = $this->evaluators[$type]->evaluate(guardConfig: $guard, case: $case, userId: $userId);

			$snapshot = [
				'type' => $type,
				'passed' => $result->passed,
				'failureMessage' => $result->failureMessage,
			];

			// EMPTY DETAILS ARE OMITTED. The key carries no value at all here,
			// and every other spelling of "nothing to report" is refused.
			//
			// This snapshot is persisted as `statusRecord.evaluatedGuards`,
			// whose `details` is declared `type: object` and is NOT required.
			// All four shapes were posted to a running register and read back:
			//
			//     omitted   accepted
			//     {"x": 1}  accepted
			//     {}        refused, "expects object but got empty ({})"
			//     []        refused, the same message
			//     null      refused, "should be type 'object' but is 'null'"
			//
			// ⚠️ The refusal of `{}` ADVISES null: "For non-required object
			// properties, set this to null to clear the field." Following that
			// advice is what #1941 did, and null is refused in turn, so every
			// status transition answered 500 from that merge until this one.
			// Omission is the only shape the validator accepts.
			//
			// `GuardResult::$details` defaults to `[]`, and a guard that
			// simply PASSES has nothing to report, so the empty case is the
			// common one. It went unnoticed until the status checklist guard
			// was appended to every transition: before that, a transition with
			// no declared guards produced no snapshot entries at all, so there
			// was nothing to reject. Afterwards every transition had at least
			// entry 0, and `StatusTransitionController::execute()` catches
			// Throwable and answers 500, so the failure surfaces as a dialog
			// that never closes rather than as a validation message.
			if ($result->details !== []) {
				$snapshot['details'] = $result->details;
			}

			$results[] = $snapshot;
		}//end foreach

		return $results;
	}//end evaluateAll()

	/**
	 * Report a guard that declares its parameters at a position nothing reads.
	 *
	 * Every evaluator reads its parameters from the top level of the guard
	 * entry. A guard written as `{"type": "requiredField", "config": {"field":
	 * "x"}}` therefore resolves no field at all, and the evaluator answers
	 * with its empty-configuration failure — which reads as "the case is not
	 * ready" rather than "this guard was never wired up". Three shipped
	 * besluitvorming bundles carried exactly that, and a case could not leave
	 * Parafering on any fresh install. Saying so out loud is what makes the
	 * next one findable.
	 *
	 * @param string $type The guard type.
	 * @param array<string, mixed> $guard The guard entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function warnOnNestedConfig(string $type, array $guard): void {
		$config = ($guard['config'] ?? null);
		if (is_array($config) === false || $config === []) {
			return;
		}

		$this->logger->warning(
			'Dossiq: a guard declares its parameters under `config`, a position the transition engine '
			. 'never reads; the guard will evaluate as unconfigured. Declare them at the top level of '
			. 'the guard entry.',
			['type' => $type, 'keys' => array_keys($config)],
		);
	}//end warnOnNestedConfig()

	/**
	 * Check if all guards in the result set passed.
	 *
	 * @param array<int, array{passed: bool}> $results The evaluateAll() output
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function allPassed(array $results): bool {
		foreach ($results as $result) {
			if ($result['passed'] !== true) {
				return false;
			}
		}

		return true;
	}//end allPassed()
}//end class
