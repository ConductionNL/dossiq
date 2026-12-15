<?php

/**
 * Dossiq case facts listener registrar.
 *
 * The listeners that give a case the facts its case type holds: the opening
 * defaults of a case written outside the intake, the case facts a request
 * written without the send carries, and the handling teams a saved case type
 * writes onto the case access rules. Wired by `CaseTypeListenerRegistrar`,
 * after the case type's own save guards.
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseFlowPinListener;
use OCA\Dossiq\Listener\CaseOpeningDefaultsListener;
use OCA\Dossiq\Listener\CaseTeamAccessListener;
use OCA\Dossiq\Listener\HandlerPublicNameListener;
use OCA\Dossiq\Listener\RequestCaseFactsListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Registers the listeners that carry a case type's facts onto its cases.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseFactsListenerRegistrar {
	/**
	 * After OpenRegister's calculations (priority 0), so the team's opt-in is read as stored.
	 */
	public const HANDLER_NAME_PRIORITY = -130;


	/**
	 * Register the case facts listeners, in the order they run at the same priority.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 * @spec openspec/specs/workflow-variants/spec.md
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// A case created through the API or a dialog opens the way the
		// intake's cases do: its case type's team, handler and first status
		// where the writer gave none (CaseOpeningDefaults).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: CaseOpeningDefaultsListener::class);

		// A new case is pinned to the workflow definition dossiq resolves for
		// it, so OpenRegister moves it on the same edges dossiq offers, also
		// where its case type carries two active definitions on one route.
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: CaseFlowPinListener::class);

		// A request written without the send (an example set, an import)
		// carries its case's portal account, title and theme as a sent one
		// does, the fields the portal reads it by.
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: RequestCaseFactsListener::class);

		// A saved case type writes its handling teams onto the case schema's
		// access rules (case-access-by-handling-team). After the save, so the
		// projector reads the row as it now is.
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: CaseTeamAccessListener::class);
		}
	}//end register()

	/**
	 * Subscribe the handler's public name (from boot()).
	 *
	 * The handler's name for the resident, only where the handling team opts in
	 * (handler-public-name). Below OpenRegister's calculation listener, so it
	 * reads the team's opt-in as the save stores it. It sits alone at its
	 * priority and guards on the case schema first, so it subscribes through a
	 * case-schema-narrowed slot at that priority ({@see PrioritisedSubscription}).
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$via->add(
				dispatcher: $dispatcher,
				event: $event,
				listener: HandlerPublicNameListener::class,
				priority: self::HANDLER_NAME_PRIORITY
			);
		}
	}//end subscribe()
}//end class
