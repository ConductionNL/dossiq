<?php

/**
 * Dossiq case marker listener registrar.
 *
 * One listener, on both pre-persist events, so the risk mirror and the marker
 * set of a case are derived in the same save as the change that made them
 * true. ADR-078 asks that raising a marker never slow the write that caused
 * it; computing it into the write that is already happening spends nothing,
 * where a post-persist listener would spend a second write.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseMarkerDerivationListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Subscribes the case marker derivation listener.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseMarkerListenerRegistrar {

	/**
	 * Where the derivation runs relative to the rest.
	 *
	 * BELOW the priority derivation at -200, because a case type that reads
	 * its impact from the risk assessment needs the priority derived from the
	 * assessment as it is being saved, and the priority listener reads the
	 * payload rather than anything this one writes. Running last also means a
	 * listener added later cannot overwrite the marker set with a stale one it
	 * read before this ran.
	 */
	public const DERIVATION_PRIORITY = -300;

	/**
	 * Subscribe the case marker derivation listener (from boot()).
	 *
	 * Through a case-schema-narrowed slot at the same priority
	 * ({@see PrioritisedSubscription}).
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$via->add(
				dispatcher: $dispatcher,
				slot: new ListenerSlot(
					event: $event,
					listener: CaseMarkerDerivationListener::class,
					priority: self::DERIVATION_PRIORITY
				)
			);
		}
	}//end subscribe()
}//end class
