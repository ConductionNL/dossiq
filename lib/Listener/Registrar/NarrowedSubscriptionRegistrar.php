<?php

/**
 * Dossiq narrowed subscription registrar (boot-time).
 *
 * The object listeners that declare a register/schema interest up front.
 * Driven from boot() rather than register(): the OpenRegister
 * `ObjectEventSubscription` guard is only resolvable once every app's
 * register() has run, so from register() the guard is boot-order dependent and
 * every app registering before OpenRegister silently took the unfiltered
 * fallback. The deliberately unnarrowed registrations stay in
 * {@see UnnarrowedListenerRegistrar}.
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

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Listener\CaseLegalHoldListener;
use OCA\Dossiq\Listener\RecordLifecycleObserver;
use OCA\Dossiq\Listener\RoleHandoverListener;
use OCA\Dossiq\Listener\Support\ObservedProcedureRecords;
use OCA\Dossiq\Service\Archival\HeldCaseRecords;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Subscribes the narrowed object listeners once every app has registered.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/bezwaar-lifecycle/spec.md
 */
class NarrowedSubscriptionRegistrar {
	/**
	 * The legal-hold listener's schema interest: the records that open and
	 * close a held proceeding ({@see HeldCaseRecords}).
	 *
	 * @var array<int,string>
	 */
	private const LEGAL_HOLD_SCHEMAS = [
		...HeldCaseRecords::OPENING_SCHEMAS,
		...HeldCaseRecords::CLOSING_SCHEMAS,
	];

	/**
	 * The register slugs both narrowed listeners react to.
	 *
	 * The OpenRegister register SLUG, not this app's id. OpenRegister tags its
	 * object events with the slug, so this value and the register row must say
	 * the same thing or both bezwaar listeners stop firing — silently, because
	 * an event nobody subscribes to is not an error. `MigrateRegisterSlug`
	 * renames the row from `procest` to `dossiq` ahead of every register step,
	 * which is what lets this move with it.
	 *
	 * @var array<int,string>
	 */
	private const REGISTERS = ['dossiq'];

	/**
	 * The narrowed listeners and the schemas each reacts to, on create and on update.
	 *
	 * - Record lifecycle observer: logs the procedure records' events
	 *   (ObservedProcedureRecords) without transition logic. See ADR-022 + REQ-BL-8.
	 *   Declares its register/schema interest up front instead of re-deriving
	 *   it inside every handler call. Registered globally this listener was
	 *   invoked on every object write on the instance — a larpingapp character
	 *   create reached `handle()` and bailed at the
	 *   `in_array($schemaSlug, ObservedProcedureRecords::SCHEMAS)` guard.
	 * - Bezwaar/beroep legal hold: when an Awb proceeding (objection) is
	 *   registered the linked case gets an OpenRegister legal hold; when the
	 *   proceeding reaches its final outcome (objectionDecision / appealDecision,
	 *   or an objection proceeding written into a final status) the hold is
	 *   released. Updates are subscribed for that last case: a withdrawn or
	 *   inadmissible proceeding produces no decision record. Hold storage +
	 *   enforcement are OpenRegister's (ADR-022 / migrate-archival-to-or).
	 * - Mandate escalations follow the role: a created or changed role
	 *   assignment queues a handover of that role's open escalations to
	 *   whoever holds it today (mandaat-matrix, escalation rerouting).
	 *
	 * @var array<int, array{0: class-string, 1: array<int, string>}>
	 */
	private const SUBSCRIPTIONS = [
		[RecordLifecycleObserver::class, ObservedProcedureRecords::SCHEMAS],
		[CaseLegalHoldListener::class, self::LEGAL_HOLD_SCHEMAS],
		[RoleHandoverListener::class, [RoleHandoverListener::SCHEMA]],
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container The container the fallback's logger comes from.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * Subscribe the object listeners that declare a register/schema interest.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-lifecycle/spec.md
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-finished-objection-releases-its-hold/tasks.md
	 */
	public function subscribe(IEventDispatcher $dispatcher): void {
		foreach (self::SUBSCRIPTIONS as [$listener, $schemas]) {
			foreach (self::eventsOf(listener: $listener) as $event) {
				$this->subscribeFiltered(
					dispatcher: $dispatcher,
					subscription: new FilteredSubscription(event: $event, listener: $listener, schemas: $schemas)
				);
			}
		}
	}//end subscribe()

	/**
	 * Subscribe one object-lifecycle listener that declares its interest up front.
	 *
	 * OpenRegister's `ObjectEventSubscription` records the register/schema slugs
	 * a listener reacts to and routes dispatches through a single shared proxy,
	 * so an uninterested listener is neither constructed nor invoked. When
	 * OpenRegister is absent — dossiq carries no hard dependency on it — this
	 * degrades to the plain global registration it replaced, which is exactly
	 * the behaviour every listener had before.
	 *
	 * StaticAccess is unavoidable here: `ObjectEventSubscription::subscribe()`
	 * is OpenRegister's published static entry point and is reached through a
	 * `class_exists()` guard on a variable class name precisely so dossiq keeps
	 * no compile-time dependency on the optional app; there is no instance to
	 * inject.
	 *
	 * @param IEventDispatcher     $dispatcher   The live event dispatcher.
	 * @param FilteredSubscription $subscription The event, the listener and the schemas it reacts to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-lifecycle/spec.md
	 */
	private function subscribeFiltered(IEventDispatcher $dispatcher, FilteredSubscription $subscription): void {
		$event = $subscription->event;
		$listener = $subscription->listener;
		$proxy = '\\OCA\\OpenRegister\\Event\\ObjectEventSubscription';
		if (class_exists($proxy) === true) {
			$proxy::subscribe(
				dispatcher: $dispatcher,
				event: $event,
				listener: $listener,
				registers: self::REGISTERS,
				schemas: $subscription->schemas
			);
			return;
		}

		// Loud on purpose. This fallback is correct but UNFILTERED, and while it
		// was silent it was indistinguishable from a working narrowing.
		$logger = $this->container?->get(LoggerInterface::class);
		if ($logger instanceof LoggerInterface) {
			$logger->warning(
				'OpenRegister ObjectEventSubscription unavailable: ' . $listener
				. ' fell back to an UNFILTERED registration for ' . $event
				. ' and will be invoked on every object write instance-wide.',
				['app' => AppIdentity::APP_ID]
			);
		}

		$dispatcher->addServiceListener($event, $listener);
	}//end subscribeFiltered()

	/**
	 * The events a listener hears: every listener a created and an updated object; the role handover also a
	 * deleted assignment, so an escalation does not wait with someone whose assignment is gone.
	 *
	 * @param string $listener The listener class.
	 *
	 * @return list<class-string> The event classes.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	private static function eventsOf(string $listener): array {
		$events = [ObjectCreatedEvent::class, ObjectUpdatedEvent::class];
		if ($listener === RoleHandoverListener::class) {
			$events[] = ObjectDeletedEvent::class;
		}

		return $events;
	}//end eventsOf()
}//end class
