<?php

/**
 * Dossiq case action list.
 *
 * The moves a case offers, as OpenRegister's lifecycle vocabulary wants them:
 * one entry per transition the engine answered, each with the inputs it needs
 * and a sentence saying why it is open or closed, and then the two rules that
 * block the whole list without hiding it.
 *
 * 🔑 IT DERIVES NOTHING. Every entry comes out of the engine's own answer. A
 * second derivation would eventually offer a move the write refuses, and the
 * user would meet that disagreement as a stage that highlights on hover and
 * then fails.
 *
 * A blocked act stays in the list carrying the reason. An act that vanished
 * would read as a permission problem and send somebody to the rights matrix
 * for an afternoon, which is the opposite of what either rule is saying.
 *
 * Split out of {@see CaseActionProvider}, which was over its complexity
 * ceiling and its coupling ceiling. What is left there is the two calls the
 * interface declares and the one thing only that class can do: say which of
 * OpenRegister's three failures the engine just had.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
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

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\CasePaymentReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseResultWriterInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ExternalHomeInterface;
use OCA\Dossiq\Kernel\Contracts\UnpaidCaseGateInterface;
use OCA\Dossiq\Service\Transitions\CaseTypeOfCase;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * The acts a case offers, and what blocks them.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseActionList {

	/**
	 * The input a closing move must carry.
	 *
	 * `CaseActionProvider::execute()` refuses a transition into a final status
	 * without a resultType, before it mutates anything. Declaring the input
	 * here is what lets a client collect the answer first instead of meeting
	 * the refusal, and it is one constant so the list and the write cannot
	 * disagree about the field's name.
	 */
	public const CLOSING_INPUT = 'resultTypeId';

	/**
	 * The free-form note a move may carry.
	 */
	public const COMMENT_INPUT = 'comment';

	/**
	 * Constructor.
	 *
	 * @param CaseResultWriterInterface  $resultWriter Decides whether a target status closes the case.
	 * @param ExternalHomeInterface      $externalHome Whether the work on this case lives in another app.
	 * @param CaseTypeReaderInterface    $caseTypes    What the case type declares about paying first.
	 * @param UnpaidCaseGateInterface    $unpaidCases  Whether an unpaid case proceeds.
	 * @param CasePaymentReaderInterface $payments     The live payment state of one case.
	 * @param IL10N|null        $l10n         Names the closing input; without it the input carries no label.
	 * @param CaseAccessGuardInterface|null $access Whether the caller may act on the case, not only read it.
	 * @param IUserManager|null $users        Resolves the caller's uid to the user the guard asks about.
	 */
	public function __construct(
		private readonly CaseResultWriterInterface $resultWriter,
		private readonly ExternalHomeInterface $externalHome,
		private readonly CaseTypeReaderInterface $caseTypes,
		private readonly UnpaidCaseGateInterface $unpaidCases,
		private readonly CasePaymentReaderInterface $payments,
		private readonly ?IL10N $l10n=null,
		private readonly ?CaseAccessGuardInterface $access=null,
		private readonly ?IUserManager $users=null,
	) {
	}//end __construct()

	/**
	 * Map every transition the engine answered onto OpenRegister's shape.
	 *
	 * Extracted from `availableActions()` rather than inlined: with the grant
	 * read beside it the method crossed phpmd's complexity thresholds, and a
	 * suppression would have been the wrong answer to a method that had simply
	 * grown two jobs.
	 *
	 * @param array<int, mixed> $transitions The engine's `transitions` list.
	 *
	 * @return list<array<string, mixed>> The publishable actions, in order.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function publishAll(array $transitions): array {
		$actions = [];
		foreach ($transitions as $transition) {
			if (is_array($transition) === false) {
				continue;
			}

			$action = $this->publish(transition: $transition);
			if ($action !== null) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end publishAll()

	/**
	 * Map one dossiq transition onto OpenRegister's published action shape.
	 *
	 * Role-hidden transitions need no filtering here: `getAvailableTransitions()`
	 * drops them itself, through `TransitionSpecReader::isRoleHidden()`, before
	 * the caller ever sees them. Re-filtering would be the second derivation
	 * this class exists to avoid.
	 *
	 * @param array<string, mixed> $transition One entry off the engine's answer.
	 *
	 * @return array{action:string,to:string,requires:null,description:string,inputs:list<array<string, mixed>>,label:string,blocked:bool}|null
	 *         Null when the transition names no action, which is unpublishable.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function publish(array $transition): ?array {
		$action = (string)($transition['id'] ?? '');
		if ($action === '') {
			return null;
		}

		$toStatus = (string)($transition['toStatus'] ?? '');
		$passed = (($transition['guardsPassed'] ?? true) !== false);

		return [
			'action' => $action,
			'to' => $toStatus,
			// Dossiq has no schema-declared `requires` on a transition: guards
			// are named per transition inside the workflowTemplate and are
			// already evaluated above, so there is no single class name to
			// publish. The failure reasons travel in `description` instead.
			'requires' => null,
			'description' => $this->describe(transition: $transition, passed: $passed),
			'inputs' => $this->inputsFor(toStatus: $toStatus, transition: $transition),
			'label' => (string)($transition['label'] ?? ''),
			'blocked' => ($passed === false),
		];
	}//end publish()

	/**
	 * The sentence a client shows under a move.
	 *
	 * A blocked move explains itself with the guards that refused it, joined
	 * in the order they were evaluated — a handler who is told only "blocked"
	 * has to guess which of four guards to satisfy. A move that passed carries
	 * the transition's own description when its workflowTemplate wrote one.
	 *
	 * @param array<string, mixed> $transition One entry off the engine's answer.
	 * @param bool $passed Whether every guard passed.
	 *
	 * @return string The description, empty when there is nothing to say.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function describe(array $transition, bool $passed): string {
		if ($passed === false) {
			$messages = [];
			foreach ((array)($transition['failedGuards'] ?? []) as $guard) {
				if (is_array($guard) === false) {
					continue;
				}

				$message = trim((string)($guard['failureMessage'] ?? ''));
				if ($message !== '') {
					$messages[] = $message;
				}
			}

			if ($messages !== []) {
				return implode(' ', $messages);
			}
		}

		return trim((string)($transition['description'] ?? ''));
	}//end describe()

	/**
	 * The inputs a move must carry before it can be applied.
	 *
	 * Only one exists today: a transition into a final status closes the case,
	 * and `StatusTransitionService::execute()` refuses it without a resultType.
	 * Publishing the input is what turns that refusal into a question the
	 * client asks first.
	 *
	 * The input offers the results the case may close with as `options`, so
	 * the handler picks one by name instead of typing a UUID. They are the
	 * `resultTypes` the engine already put on the offered move (the case
	 * type's own and the ones a parent case type contributes), read and not
	 * derived again, so the picker cannot offer a result the close refuses.
	 *
	 * @param string               $toStatus   The statusType UUID the move targets.
	 * @param array<string, mixed> $transition The offered move, carrying its `resultTypes`.
	 *
	 * @return list<array<string, mixed>> The declared inputs, empty for an ordinary move.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function inputsFor(string $toStatus, array $transition): array {
		if ($toStatus === '' || $this->resultWriter->isFinalStatus(statusTypeId: $toStatus) === false) {
			return [];
		}

		$input = ['field' => self::CLOSING_INPUT, 'required' => true];
		if ($this->l10n !== null) {
			$input['label'] = $this->l10n->t('Result');
		}

		$options = $this->resultOptions(resultTypes: ($transition['resultTypes'] ?? []));
		if ($options !== []) {
			$input['options'] = $options;
		}

		return [$input];
	}//end inputsFor()

	/**
	 * The results a closing move offers, as an input's `options`.
	 *
	 * @param mixed $resultTypes The offered move's `resultTypes`, `[{id, name}]`.
	 *
	 * @return list<array{value:string,label:string}> One option per result with an id, labelled by its name.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function resultOptions(mixed $resultTypes): array {
		if (is_array($resultTypes) === false) {
			return [];
		}

		$options = [];
		foreach ($resultTypes as $row) {
			if (is_array($row) === false || is_string(($row['id'] ?? null)) === false || trim($row['id']) === '') {
				continue;
			}

			$name = '';
			if (is_string(($row['name'] ?? null)) === true) {
				$name = trim($row['name']);
			}

			if ($name === '') {
				$name = trim($row['id']);
			}

			$options[] = ['value' => trim($row['id']), 'label' => $name];
		}

		return $options;
	}//end resultOptions()

	/**
	 * Disable the acts that perform work on a case handled elsewhere.
	 *
	 * @param list<array<string, mixed>> $actions The moves as published.
	 * @param array<string, mixed>       $object  The loaded case payload.
	 *
	 * @return list<array<string, mixed>> The moves, blocked when the work is elsewhere.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-case-may-be-homed-in-another-application-req-hand-04
	 */
	public function honourExternalHome(array $actions, array $object): array {
		$sentence = $this->externalHome->whereTheWorkIs(case: $object);
		if ($sentence === '') {
			return $actions;
		}

		return self::allBlocked(actions: $actions, sentence: $sentence);
	}//end honourExternalHome()

	/**
	 * Disable the acts on a case whose type says the money comes first.
	 *
	 * @param list<array<string, mixed>> $actions The moves as published.
	 * @param array<string, mixed>       $object  The loaded case payload.
	 * @param string                     $caseId  The case, for the live payment read.
	 *
	 * @return list<array<string, mixed>> The moves, blocked when payment is owed.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public function honourPaymentRule(array $actions, array $object, string $caseId): array {
		$sentence = $this->whyPaymentBlocks(object: $object, caseId: $caseId);
		if ($sentence === '') {
			return $actions;
		}

		return self::allBlocked(actions: $actions, sentence: $sentence);
	}//end honourPaymentRule()

	/**
	 * Disable the acts of a case the caller may read but not act on: claim it first.
	 *
	 * A handling-team member opens an unclaimed case of their team, but only
	 * its handler acts on it (REQ-ACC-11). The moves stay in the list, BLOCKED
	 * with the sentence that says to claim the case, the same sentence the act
	 * menu carries: a move offered as open and then refused by OpenRegister's
	 * generic permission error teaches the handler nothing.
	 *
	 * The case's own assignee is let through on the payload, without a read;
	 * anyone else is asked of the access guard, which lets an administrator
	 * through. No caller (the session decides), or no guard wired: the list
	 * is unchanged.
	 *
	 * @param list<array<string, mixed>> $actions The moves as published.
	 * @param array<string, mixed>       $object  The loaded case payload.
	 * @param string                     $caseId  The case UUID.
	 * @param string|null                $userId  The caller's uid, or null when the session decides.
	 *
	 * @return list<array<string, mixed>> The moves, blocked when the caller is not the case's handler.
	 *
	 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
	 */
	public function honourClaim(array $actions, array $object, string $caseId, ?string $userId): array {
		if ($actions === [] || $userId === null || $this->access === null || $this->users === null) {
			return $actions;
		}

		if ((string)($object['assignee'] ?? '') === $userId) {
			return $actions;
		}

		$user = $this->users->get($userId);
		if ($user !== null && $this->access->hasCaseMutationAccess(caseId: $caseId, user: $user) === true) {
			return $actions;
		}

		$sentence = 'Claim this case first: only its handler acts on it.';
		if ($this->l10n !== null) {
			$sentence = $this->l10n->t('Claim this case first: only its handler acts on it.');
		}

		return self::allBlocked(actions: $actions, sentence: $sentence);
	}//end honourClaim()

	/**
	 * Every action blocked, carrying the sentence that says why.
	 *
	 * @param array<int, array<string, mixed>> $actions  The actions.
	 * @param string                           $sentence Why they are blocked.
	 *
	 * @return array<int, array<string, mixed>> The actions, blocked.
	 */
	private static function allBlocked(array $actions, string $sentence): array {
		$disabled = [];
		foreach ($actions as $action) {
			$action['blocked'] = true;
			$action['description'] = $sentence;
			$disabled[] = $action;
		}

		return $disabled;
	}//end allBlocked()

	/**
	 * The payment rule's verdict on this case, as a sentence or an empty string.
	 *
	 * Public because both halves ask it: the list blocks the acts with it, and
	 * {@see CaseActionProvider::execute()} refuses the posted move with it. A
	 * flag the write path does not check is a suggestion, and the first client
	 * that posts the move anyway hands a case to a handler the gemeente has
	 * not been paid for.
	 *
	 * @param array<string, mixed> $object The loaded case payload.
	 * @param string               $caseId The case, for the live payment read.
	 *
	 * @return string The refusal, '' when the money is not in the way.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public function whyPaymentBlocks(array $object, string $caseId): string {
		$rule = $this->caseTypes->paymentRule(caseTypeId: (new CaseTypeOfCase())->idOf(case: $object));

		// THE RULE IS ASKED BEFORE SHILLINQ IS. Most case types cost nothing,
		// and a case type that does not wait for money must not pay for a
		// cross-app read on every listing of its acts.
		if ($this->unpaidCases->requiresPayment(caseType: $rule) === false) {
			return '';
		}

		// Live, not the stored projection. The projection is an hour old at
		// worst and it exists so the case LIST can be filtered; a refusal is a
		// decision, and a decision made on an hour-old word is a citizen who
		// paid at the counter this morning being told they have not.
		$projection = $this->payments->stateOf(caseId: $caseId);

		return $this->unpaidCases->whyItWaits(case: $projection, caseType: $rule);
	}//end whyPaymentBlocks()
}//end class
