<?php

/**
 * Registers the derived-status listener.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Listener\Registrar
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

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\DerivedStatusListener;
use OCA\Dossiq\Listener\DerivedStatusTimelineListener;
use OCA\Dossiq\Service\Status\DerivedStatusJournal;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Wires the listener that moves a case into a status that has become true.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class DerivedStatusListenerRegistrar {

	/**
	 * Where the derivation runs relative to the rest.
	 *
	 * BELOW the priority derivation at -200, so the status is settled last.
	 * The order matters in one direction only: a listener that reads the
	 * status must not read the one the case had before the derivation, and
	 * every such listener today sits above this number.
	 *
	 * @var int
	 */
	public const DERIVATION_PRIORITY = -300;

	/**
	 * Register the derived-status journal and the post-persist timeline listener.
	 *
	 * The derivation itself subscribes from boot(), see subscribe(). It runs
	 * ONLY on update. A case being created has no documents and no form
	 * answers, so every condition is false; its status comes from the case
	 * type's `initialStatus` through OpenRegister's own prefill, and racing
	 * that prefill for a verdict of "nothing derives" would be work with a
	 * chance of harm and none of benefit.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// ONE journal for the two listeners. An autowired class is built again
		// for every consumer, and two empty journals would stage into one and
		// take from the other, so the derived move would never be recorded and
		// nothing would say why. `registerService()` memoises; that is the
		// whole reason this registration is explicit.
		$context->registerService(
			DerivedStatusJournal::class,
			static function (): DerivedStatusJournal {
				return new DerivedStatusJournal();
			}
		);

		// The pre-persist half subscribes from boot(): see subscribe().

		// The post-persist half: it records the staged move on the case
		// timeline once the save that carried it has actually landed.
		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: DerivedStatusTimelineListener::class
		);
	}//end register()

	/**
	 * Subscribe the derived-status listener (from boot()), on update only.
	 *
	 * Through a case-schema-narrowed slot at the same priority
	 * ({@see PrioritisedSubscription}). BootRegistrar subscribes it after the
	 * case marker derivation, which shares this priority, so the two keep the
	 * order they had as plain registrations.
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		$via->add(
			dispatcher: $dispatcher,
			slot: new ListenerSlot(
				event: ObjectUpdatingEvent::class,
				listener: DerivedStatusListener::class,
				priority: self::DERIVATION_PRIORITY
			)
		);
	}//end subscribe()
}//end class
