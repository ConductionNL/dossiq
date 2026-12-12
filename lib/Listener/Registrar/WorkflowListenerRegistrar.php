<?php

/**
 * Dossiq workflow listener registrar.
 *
 * The two delegation-boundary listeners: the AWB termijn binding that runs on
 * case creation, and the decidesk decision-outcome listener that materialises a
 * ZGW Besluit from a concluded decision. Both are pure observers (ADR-022).
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\AcknowledgementOnCreateListener;
use OCA\Dossiq\Listener\CaseNumberListener;
use OCA\Dossiq\Listener\CasePhaseTermListener;
use OCA\Dossiq\Listener\CasePlanProjectionListener;
use OCA\Dossiq\Listener\CustodyCaseCreatedListener;
use OCA\Dossiq\Listener\DeadlineCaseCreatedListener;
use OCA\Dossiq\Listener\IntakeTermStartListener;
use OCA\Dossiq\Listener\ContractDecisionOutcomeListener;
use OCA\Dossiq\Listener\DecisionConcludedListener;
use OCA\Dossiq\Listener\MandatoryAdviceOnReceiptListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the termijnbewaking and decision-outcome listeners.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
 */
class WorkflowListenerRegistrar {
	/**
	 * Every spelling of the decision-concluded event, newest first.
	 *
	 * A cross-app event class name is a RUNTIME lookup: this app cannot move it,
	 * only follow it. When the other app renamed its namespace without an alias,
	 * naming one spelling meant the listener silently stopped registering — so
	 * both are listed, and the listener attaches to whichever exists. The old
	 * entry can be dropped once no supported install still ships it.
	 *
	 * @var array<int, string>
	 */
	private const DECISION_CONCLUDED_EVENTS = [
		'OCA\Decidiq\Event\DecisionConcludedEvent',
		'OCA\Decidesk\Event\DecisionConcludedEvent',
	];

	/**
	 * The event OpenRegister sends when a draft is sent (it leaves status `draft`).
	 *
	 * By name, so an OpenRegister without the draft lifecycle never sends it
	 * and this app does not need its class. The same name as
	 * {@see \OCA\Dossiq\Service\Intake\ReceiptMoment::ACTIVATED_EVENT};
	 * ReceiptDatesRegistrationTest holds the two together.
	 *
	 * @var string
	 */
	private const DRAFT_SENT_EVENT = 'OCA\OpenRegister\Event\ObjectActivatedEvent';

	/**
	 * Register the termijn and decision listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerTermListeners(context: $context);
		$this->registerDecisionListeners(context: $context);
		$this->registerCasePlanListeners(context: $context);

		// The task-completion listeners are their own registrar: they answer
		// to the flow engine rather than to termijnbewaking or to a decision,
		// and they fail in their own way. Called from here rather than from
		// ListenerRegistrar because a human step IS part of the workflow, so
		// this is where a reader looks for it.
		(new TaskListenerRegistrar())->register(context: $context);
	}//end register()

	/**
	 * Register the CMMN case-plan projection listener.
	 *
	 * A caseType with `handlingModel: cmmn` gets its published `caseModel`
	 * projected onto OpenRegister's case layer the moment a case of that type
	 * is created. The listener observes; every decision, including whether the
	 * caseType is CMMN-managed at all, lives in
	 * {@see \OCA\Dossiq\Service\CasePlanProjectionService}.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retire-cmmn-caseplanstate/spec.md#requirement-req-rcmn-001-case-semantics-are-consumed-from-openregister
	 */
	private function registerCasePlanListeners(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: CasePlanProjectionListener::class
		);
		// A draft has no plan. The plan is projected when the draft is sent.
		$context->registerEventListener(
			event: self::DRAFT_SENT_EVENT,
			listener: CasePlanProjectionListener::class
		);
	}//end registerCasePlanListeners()

	/**
	 * Register termijnbewaking (AWB deadline engine) listeners.
	 *
	 * On case creation, an AWB TermijnInstance is automatically bound to
	 * the case using the active TermijnDefinitie for the zaaktype. The
	 * listener is a pure observer (ADR-022); all logic lives in
	 * {@see \OCA\Dossiq\Service\TermService}.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	private function registerTermListeners(IRegistrationContext $context): void {
		$this->registerDeadlineAndCustodyListeners(context: $context);
		$this->registerClockListeners(context: $context);
		$this->registerCaseNumberListeners(context: $context);
		$this->registerAcknowledgementListeners(context: $context);
	}//end registerTermListeners()

	/**
	 * Register the deadline binding and the chain-of-custody start on case creation.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	private function registerDeadlineAndCustodyListeners(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: DeadlineCaseCreatedListener::class
		);
		// A draft binds no term; sending it does (decision 180).
		$context->registerEventListener(
			event: self::DRAFT_SENT_EVENT,
			listener: DeadlineCaseCreatedListener::class
		);

		// The chain of custody starts where the case was registered. Without
		// this the chain would begin at the first MOVE, which reads as though
		// nobody held the case until it changed hands. The backfill repairs the
		// cases that already existed; this stops the hole reopening.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: CustodyCaseCreatedListener::class
		);
	}//end registerDeadlineAndCustodyListeners()

	/**
	 * Register the receipt-date stamp and the phase clock.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	private function registerClockListeners(IRegistrationContext $context): void {
		// When the request arrived, and when its clock starts. Written once at
		// creation and never recomputed: the stamp is a record of what the
		// citizen was told, not a derivation of what today's calendar says.
		// It also runs before the case is stored, and in the save that sends a
		// draft, registered with the intake listeners
		// (IntakeListenerRegistrar::RECEIPT_DATES_PRIORITY). This registration
		// is the fallback for the bulk save, which sends no creating event.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: IntakeTermStartListener::class
		);

		// A phase carries its own clock, and the clock moves when the case
		// does. The listener reconciles rather than compares, so it needs no
		// before-image and is correct on a replay.
		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: CasePhaseTermListener::class
		);
	}//end registerClockListeners()

	/**
	 * Register the case number backfill.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	private function registerCaseNumberListeners(IRegistrationContext $context): void {
		// The case number is DECLARED on the schema, as an OpenRegister
		// calculation using the `sequence` operator. On an install whose
		// OpenRegister ships that operator this listener writes nothing: it
		// reads the number back off the created case and returns. On an older
		// one the declaration evaluates to nothing at all — in the register, at
		// evaluation time, where no gate here can see it — and every case is
		// filed without a number. This is the backfill for exactly that case.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: CaseNumberListener::class
		);
		// A draft gets no case number; it gets one when it is sent (decision 201).
		$context->registerEventListener(
			event: self::DRAFT_SENT_EVENT,
			listener: CaseNumberListener::class
		);
	}//end registerCaseNumberListeners()

	/**
	 * Register the Awb 4:3a confirmation of receipt.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-02-termijn-binding-lifecycle/tasks.md
	 */
	private function registerAcknowledgementListeners(IRegistrationContext $context): void {
		// Awb 4:3a: a case created from an electronic submission owes its
		// sender a confirmation of receipt. The text, the renderer and the
		// requirement all shipped and nothing ever triggered them, so a
		// statutory duty sat unperformed behind a spec that described it. This
		// is that trigger. It queues rather than sends, so a mail server that
		// is down cannot stop a case being created.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: AcknowledgementOnCreateListener::class
		);
		// A draft owes nobody a confirmation; the moment it is sent does.
		$context->registerEventListener(
			event: self::DRAFT_SENT_EVENT,
			listener: AcknowledgementOnCreateListener::class
		);
		// The mandatory advice requests of the case type are placed at the
		// same moment, queued for the same reason (case-type-advice-types).
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: MandatoryAdviceOnReceiptListener::class
		);
		$context->registerEventListener(
			event: self::DRAFT_SENT_EVENT,
			listener: MandatoryAdviceOnReceiptListener::class
		);
	}//end registerAcknowledgementListeners()

	/**
	 * Register the decidesk decision-outcome listener.
	 *
	 * Dossiq delegates contract / besluit / bezwaar / advice DECISIONS to
	 * decidesk by dispatching `DecisionRequestedEvent`; the terminal outcome
	 * arrives back as decidesk's `DecisionConcludedEvent`. This listener
	 * materialises the ZGW `Besluit` from that outcome (filtered to this app via
	 * `getSourceApp()`). The event class is registered by FQN string and only
	 * when decidesk is installed, so dossiq carries no hard compile-time
	 * dependency on the optional decidesk app.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
	 */
	private function registerDecisionListeners(IRegistrationContext $context): void {
		// BOTH spellings, and the old one is not optional politeness — it is the
		// only thing that keeps this integration working during an upgrade where
		// the two apps move at different times.
		//
		// The app renamed its namespace from OCA\Decidesk to OCA\Decidiq with no
		// compatibility alias. This guard named only the OLD class, so from the
		// moment that landed it returned false, the listener was never
		// registered, and every concluded decision stopped materialising a ZGW
		// Besluit here. Nothing errored: a class_exists() guard that goes false
		// looks exactly like the optional app not being installed.
		//
		// FQN strings (not ::class) so there is no hard compile-time dependency
		// on the optional app — mirrors the OpenRegister approval-event
		// registration in UnnarrowedListenerRegistrar.
		foreach (self::DECISION_CONCLUDED_EVENTS as $event) {
			if (class_exists('\\' . $event) === false) {
				continue;
			}

			$context->registerEventListener(event: $event, listener: DecisionConcludedListener::class);
			// #6041: a contract's renewal or termination outcome goes back onto the contract.
			$context->registerEventListener(event: $event, listener: ContractDecisionOutcomeListener::class);
		}
	}//end registerDecisionListeners()
}//end class
