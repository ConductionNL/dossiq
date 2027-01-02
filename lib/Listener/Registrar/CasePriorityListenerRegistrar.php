<?php

/**
 * Dossiq case priority listener registrar.
 *
 * One listener, on both pre-persist events, so a case's priority is derived in
 * the same save as the impact or the urgency that changed it. A post-persist
 * derivation would be a second write, and the case would sit in the queue at
 * the wrong priority for however long that took.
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
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CasePriorityDerivationListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Subscribes the case priority derivation listener.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-priority/spec.md
 */
class CasePriorityListenerRegistrar {
	/**
	 * Where the derivation runs relative to the rest.
	 *
	 * BELOW the inherited deadline listener, which sits at -100. The
	 * derivation reads nothing either of the earlier listeners writes, but it
	 * writes the priority LAST so that a listener added later cannot quietly
	 * overwrite the derived answer with a stale one it read before the
	 * derivation ran.
	 */
	public const DERIVATION_PRIORITY = -200;

	/**
	 * Subscribe the case priority derivation listener (from boot()).
	 *
	 * Through a case-schema-narrowed slot at the same priority, so a write of
	 * any other object neither builds nor calls it ({@see PrioritisedSubscription}).
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-priority/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$via->add(
				dispatcher: $dispatcher,
				slot: new ListenerSlot(
					event: $event,
					listener: CasePriorityDerivationListener::class,
					priority: self::DERIVATION_PRIORITY
				)
			);
		}

		// The marker derivation subscribes HERE rather than beside this class in
		// BootRegistrar, because the two are one ordering decision. Both run
		// pre-persist on the same two events, and the marker derivation sits
		// BELOW this one deliberately (-300 against -200) so a case type that
		// reads its impact from the risk assessment has the priority derived
		// from the assessment in the same save. Subscribing them in two places
		// would let somebody change one priority without seeing the other.
		(new CaseMarkerListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $via);
	}//end subscribe()
}//end class
