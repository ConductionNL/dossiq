<?php

/**
 * Dossiq unnarrowed listener registrar.
 *
 * The object listeners (today the objection procedure's guards and its
 * decision outcome) that are deliberately NOT narrowed to a
 * register/schema interest. The narrowed ones are subscribed from boot() by
 * {@see NarrowedSubscriptionRegistrar} — see that class for why the split exists.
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
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\ObjectionAdviceRequestedListener;
use OCA\Dossiq\Listener\ObjectionDecisionListener;
use OCA\Dossiq\Listener\ObjectionDecisionOutcomeListener;
use OCA\Dossiq\Listener\DeliberationStartGuard;
use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the object event listeners that are not narrowed to a schema.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */
class UnnarrowedListenerRegistrar {

	/**
	 * The decision app's conclusion event, under both namespaces (FQN strings: the app is optional).
	 *
	 * @var array<int, string>
	 */
	private const DECISION_CONCLUDED_EVENTS = [
		'OCA\Decidiq\Event\DecisionConcludedEvent',
		'OCA\Decidesk\Event\DecisionConcludedEvent',
	];

	/**
	 * Register the bezwaar listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-lifecycle/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerObjectionStatusListeners(context: $context);

		// One instance for AdvisoryCommitteeService and DeliberationStartGuard:
		// the service marks its save on it and the guard reads it.
		$context->registerService(
			name: InternalWriteMarker::class,
			factory: static fn (): InternalWriteMarker => new InternalWriteMarker(),
			shared: true
		);

		// Unnarrowed on purpose: a refusing guard must not depend on the
		// subscription filter resolving at boot.
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $preSave) {
			$context->registerEventListener(event: $preSave, listener: DeliberationStartGuard::class);
		}

		// T08 path 3: the decision app's conclusion moves a decision on an objection out of awaiting-decidesk.
		foreach (self::DECISION_CONCLUDED_EVENTS as $event) {
			if (class_exists('\\' . $event) === true) {
				$context->registerEventListener(event: $event, listener: ObjectionDecisionOutcomeListener::class);
			}
		}
	}//end register()

	/**
	 * Register the bezwaar status-driven listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-lifecycle/spec.md
	 */
	private function registerObjectionStatusListeners(IRegistrationContext $context): void {
		// Bezwaar-advisory-committee auto-assignment when a bezwaar enters
		// status "Hearing planned" — listener defers to
		// AdvisoryCommitteeService::autoAssignDefaultCommittee.
		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: ObjectionAdviceRequestedListener::class
		);

		// The hoorzitting is a session of the case type, planned from the case
		// (case-session-with-parties-and-minutes 2.3); nothing seeds one here.

		// Bezwaar-decision guard: a bezwaar may only enter status
		// "Decision on objection" when a published objectionDecision
		// exists for it. The listener reverts illegal transitions
		// without bypassing the status-transition-engine.
		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: ObjectionDecisionListener::class
		);
	}//end registerObjectionStatusListeners()
}//end class
