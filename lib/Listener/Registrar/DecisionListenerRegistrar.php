<?php

/**
 * Dossiq decision listener registrar.
 *
 * Attaches the decision-outcome listeners to the decidesk and decidiq
 * `DecisionConcludedEvent`, whichever of the two spellings is installed.
 * Wired by {@see WorkflowListenerRegistrar}, after its termijn listeners.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\ContractDecisionOutcomeListener;
use OCA\Dossiq\Listener\DecisionConcludedListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the decision-outcome listeners.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-09-09-dossiq-delegation-via-events/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-003-the-zgw-besluit-is-materialised-from-the-decisionconcludedevent
 */
class DecisionListenerRegistrar {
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
	public function register(IRegistrationContext $context): void {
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
	}//end register()
}//end class
