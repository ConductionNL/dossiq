<?php

/**
 * Dossiq boot-time registrar.
 *
 * The composite over everything that must happen in Application::boot() rather
 * than register(): the narrowed bezwaar subscriptions (which need every app's
 * register() to have completed) and the map Content-Security-Policy allowlist.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\AppInfo\Registrar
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

namespace OCA\Dossiq\AppInfo\Registrar;

use OCA\Dossiq\Listener\Registrar\CasePriorityListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\NarrowedSubscriptionRegistrar;
use OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PreSaveBlock;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Runs every boot-time registrar.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */
class BootRegistrar {
	/**
	 * Run the boot-time registrations.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-lifecycle/spec.md
	 */
	public function boot(IEventDispatcher $dispatcher, $server): void {
		(new NarrowedSubscriptionRegistrar(container: $server))->subscribe(dispatcher: $dispatcher);

		// The prioritised pre-persist case listeners, each at the priority it
		// had as a plain registration: the receipt dates (100), the deadline chain (-100 .. -130), then
		// priority (-200), markers (-300) and the derived status (-300, update
		// only), the -300 pair in the order it was registered in.
		$prioritised = new PrioritisedSubscription(container: $server);
		// Dossiq's priority-0 pre-save listeners, as one block in registration order.
		(new PreSaveBlock())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new IntakeListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new CaseTermListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new CaseFactsListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new CasePriorityListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new DerivedStatusListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $prioritised);
		(new MapCspRegistrar())->register(dispatcher: $dispatcher, server: $server);
	}//end boot()
}//end class
