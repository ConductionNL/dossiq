<?php

/**
 * Dossiq cross-app listener registrar.
 *
 * The registrations that reach into another app's event classes: the flow
 * nodes dossiq contributes to OpenRegister, the seams integriq concludes, and
 * the citizen facts portaliq raises. Every one of those apps is optional
 * at runtime.
 *
 * They live here rather than in {@see ListenerRegistrar} because a class that
 * names another app's event AND its own listener couples to three more objects
 * than a registrar that only delegates, and ListenerRegistrar had reached the
 * coupling ceiling.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners that depend on another app being installed.
 *
 * BY NAME, WITHOUT A `class_exists` GUARD, for every app that is not
 * OpenRegister. Nextcloud runs this register() before the autoloader of an
 * app that registers after dossiq exists, so a guard on integriq's,
 * portaliq's, filinq's or forms' event class read false on a live instance
 * and the listener never registered: integriq routed messages nobody
 * answered, and a delivery outcome never reached the case (measured on
 * djb-live, 2026-10-07: integriq installed, `class_exists` true afterwards,
 * no dossiq listener on its events). Registering by name autoloads nothing;
 * without that app nobody raises the event and the listener never runs.
 * OpenRegister's guards stay: it is loaded before dossiq registers, and the
 * flow node listener is the one registration here that must not exist
 * without it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */
class CrossAppListenerRegistrar {
	/**
	 * What a resident did on their own case in the portal, and the other
	 * OpenRegister and portal seams beside it: [event, listener] pairs, in
	 * registration order. Every name is a string or a dossiq constant, never an
	 * other app's ::class (see BY NAME in the class docblock).
	 */
	private const PORTAL_LISTENERS = [
		// Issue dossiq#3142. Portaliq raises one typed fact per act a resident takes
		// on their own case (`portal.write.client`) and a separate one when
		// they withdraw it (`portal.withdraw.client`). portaliq is the source
		// and does nothing further by design; the case app tells the handler.
		// FQN string, the same as the integriq seams (registerDeliveryListeners), for the same
		// reason: portaliq is optional (ADR-046) and a cross-app event class
		// name is a runtime lookup this app can only follow. No `class_exists`
		// guard: see BY NAME in the class docblock.
		[\OCA\Dossiq\Listener\PortalClientWriteListener::EVENT, \OCA\Dossiq\Listener\PortalClientWriteListener::class],

		// The contact channel a resident picks in the portal reaches their
		// running cases (portal-contact-channel-follows-the-resident). FQN
		// strings, no `class_exists` guard, the same as the two above; the
		// listener is named as a string too, so the registrar's coupling stays
		// under phpmd's ceiling (PortalContactDetailsChangedListener::EVENT).
		['OCA\\Portaliq\\Event\\PortalContactDetailsChangedEvent', 'OCA\\Dossiq\\Listener\\PortalContactDetailsChangedListener'],

		[\OCA\Dossiq\Listener\PortalClientWithdrawalListener::EVENT, \OCA\Dossiq\Listener\PortalClientWithdrawalListener::class],

		// A custodian's reveal of a report's reporter goes on the case for the custodians alone
		// (a-report-without-an-account-is-a-case-type T04). FQN strings, as above.
		['OCA\\Portaliq\\Event\\PortalReportRevealedEvent', 'OCA\\Dossiq\\Listener\\PortalReportRevealedListener'],

		// A case that just closed is handed to pipelinq's satisfaction loop
		// (REQ-PLQ-07), after the save so it can never block the close. Here
		// beside the other cross-app seams; FQN strings for the reason above.
		['OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', 'OCA\\Dossiq\\Listener\\CaseCompletedSatisfactionListener'],

		// A case save that reached a message moment (a status change, a decision,
		// the close) queues the case type's templates on it
		// (message-template-sent-on-its-moment). After the save; FQN strings as above.
		['OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', 'OCA\\Dossiq\\Listener\\MessageTemplateMomentListener'],

		// A case that names a BRP person or KvK company as requester asks
		// OpenRegister to keep that row current from the source (contacts-domain
		// 4.3, Tier B B22, openregister registry-subscriptions). After the save;
		// FQN strings for the reason above.
		['OCA\\OpenRegister\\Event\\ObjectCreatedEvent', 'OCA\\Dossiq\\Listener\\RequesterRegistrySubscriptionListener'],
		['OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', 'OCA\\Dossiq\\Listener\\RequesterRegistrySubscriptionListener'],

		// A report filed without an account on a portal opens a case of the
		// case type that declares it (a-report-without-an-account-is-a-case-type
		// T03). Portaliq stores the report as an object and raises nothing of
		// its own, so the created object is the seam. FQN strings as above.
		['OCA\\OpenRegister\\Event\\ObjectCreatedEvent', 'OCA\\Dossiq\\Listener\\PortalReportReceivedListener'],

		// An example set's rows raise no object events (OpenRegister writes them
		// as a system operation), so dossiq catches up once the install is
		// announced: the private records' grants and the tenants' audit anchors
		// (REQ-CRA-013). An OpenRegister without the event never fires it.
		['OCA\\OpenRegister\\Event\\ExampleSetInstalledEvent', 'OCA\\Dossiq\\Listener\\ExampleSetInstalledListener'],
	];

	/**
	 * Register the cross-app event listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/automatic-actions/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerFlowNodes(context: $context);
		$this->registerOwnedStepListeners(context: $context);
		$this->registerDeliveryListeners(context: $context);
		$this->registerIntakeListeners(context: $context);
		$this->registerPortalListeners(context: $context);
		$this->registerConnectionListeners(context: $context);
		// New case as a Nextcloud 35 app-menu action, read by the app menu and a theme's New button. By name.
		$context->registerEventListener('OCP\Navigation\Events\LoadAdditionalEntriesEvent', 'OCA\Dossiq\Listener\AppMenuCreateActionListener');
	}//end register()

	/**
	 * Report the Document templates connection when an app it depends on changes.
	 *
	 * Below integriq's own AppEnableEvent listener, which creates the row the
	 * report lands on (see {@see \OCA\Dossiq\Listener\TemplatesConnectionListener}).
	 * By name, like the rest of this registrar.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerConnectionListeners(IRegistrationContext $context): void {
		foreach (['OCP\App\Events\AppEnableEvent', 'OCP\App\Events\AppDisableEvent'] as $appEvent) {
			$context->registerEventListener($appEvent, 'OCA\Dossiq\Listener\TemplatesConnectionListener', -100);
		}
	}//end registerConnectionListeners()

	/**
	 * Take back what the apps that own mail and documents did for a case.
	 *
	 * Dossiq's mail and document steps are OpenRegister's and Filinq's now.
	 * Each announces what it did, and dossiq files it on the case: the sent
	 * mail on the case and its timeline, the generated document in the
	 * dossier. Named by string, because both apps are optional at runtime.
	 * OpenRegister's is guarded on the event class, because an older
	 * OpenRegister does not announce sent mail at all; filinq's is registered
	 * by name (see BY NAME above).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
	 */
	private function registerOwnedStepListeners(IRegistrationContext $context): void {
		if (class_exists(\OCA\Dossiq\Listener\FlowEmailSentListener::EVENT) === true) {
			$context->registerEventListener(
				\OCA\Dossiq\Listener\FlowEmailSentListener::EVENT,
				\OCA\Dossiq\Listener\FlowEmailSentListener::class
			);
		}

		$context->registerEventListener(
			\OCA\Dossiq\Listener\DocumentGeneratedListener::EVENT,
			\OCA\Dossiq\Listener\DocumentGeneratedListener::class
		);
		// Signing-through-filinq: filinq signs a decision dossiq asked it to
		// sign and concludes the request (signed, declined, cancelled or
		// expired). By name, as filinq's document event above.
		// Both named by string, which keeps this registrar under phpmd's
		// coupling ceiling (SigningConcludedListener::EVENT is the same name).
		$context->registerEventListener(
			'OCA\Filinq\Event\SigningConcludedEvent',
			'OCA\Dossiq\Listener\SigningConcludedListener'
		);
		// A decision template on a vendor engine renders asynchronously:
		// filinq announces the filed document (or the vendor's failure) and
		// the waiting beschikking records it. By name, as the two above.
		$context->registerEventListener(
			'OCA\Filinq\Event\VendorRenderSettledEvent',
			'OCA\Dossiq\Listener\VendorRenderSettledListener'
		);
	}//end registerOwnedStepListeners()

	/**
	 * Offer OpenRegister's flow engine what a case can do and no other app owns.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerFlowNodes(IRegistrationContext $context): void {
		// ADR-065: OpenRegister owns the flow engine; dossiq contributes what
		// only a case can do. Mail, notifications, object writes, decision
		// tables, documents, decisions and outbound calls are their owners'.
		//
		// Guarded on the event class, the same way hermiq guards its node
		// listener: `::class` is a compile-time string and does not autoload, so
		// an instance without OpenRegister still boots — it simply offers no
		// nodes rather than failing at registration.
		if (class_exists(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class) === true) {
			$context->registerEventListener(
				\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class,
				\OCA\Dossiq\Flow\DossiqFlowNodeListener::class
			);
		}

		// Typed flow principals (8.1): a step may name `{type: 'role', id}`, an
		// organisation role whose group answers it. By name, with the same
		// guard: no OpenRegister, no `role` type.
		if (class_exists('OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent') === true) {
			$context->registerEventListener(
				'OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent',
				'OCA\Dossiq\Flow\DossiqPrincipalResolverListener'
			);
		}
	}//end registerFlowNodes()

	/**
	 * Listen for what became of something this app sent out.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerDeliveryListeners(IRegistrationContext $context): void {
		// ADR-041 delivery seam: integriq concludes a besluit-publication
		// delivery this app requested (PublicationService) with a terminal
		// DeliveryConcludedEvent; the listener projects the outcome onto the
		// case's publication record. FQN string, not ::class — integriq is an
		// optional runtime dependency and a cross-app event class name is a
		// runtime lookup this app can only follow (see the decidesk→decidiq
		// rename incident in WorkflowListenerRegistrar). By name, with no
		// `class_exists` guard: see BY NAME in the class docblock.
		$context->registerEventListener(
			'OCA\Integriq\Event\DeliveryConcludedEvent',
			\OCA\Dossiq\Listener\DeliveryConcludedListener::class
		);
		// Decision 193: integriq sends dossiq's StUF and concludes each message
		// with StufZdsCaseConcludedEvent; a failure reaches the administrators
		// as the Notifier's stuf_* notification. By name, for the same reason;
		// the listener is named by string too, which keeps this registrar under
		// phpmd's coupling ceiling (StufZdsCaseConcludedListener::EVENT_CLASS).
		$context->registerEventListener(
			'OCA\Integriq\Event\StufZdsCaseConcludedEvent',
			'OCA\Dossiq\Listener\StufZdsCaseConcludedListener'
		);
		// Decision 199: integriq answers StUF provider requests (zakLv01, zakLk01,
		// npsLv01, edcLk01) and asks the owning app through these typed events.
		// By name, as above; one listener answers the two questions.
		foreach (['StufCaseQueryEvent', 'StufPersonQueryEvent'] as $providerEvent) {
			$context->registerEventListener('OCA\Integriq\Event\\' . $providerEvent, 'OCA\Dossiq\Listener\StufProviderQueryListener');
		}

		// Dossiq#3226: integriq's directory sync asks how much open work a
		// removed account still holds. By name, as above.
		$context->registerEventListener(
			'OCA\Integriq\Event\OpenWorkQueryEvent',
			'OCA\Dossiq\Listener\OpenWorkQueryListener'
		);

		// Decision 206: the two write events go to their own listener, which
		// carries a mapped operation out as the background service account.
		foreach (['StufCaseMutationEvent', 'StufDocumentMutationEvent'] as $providerEvent) {
			$context->registerEventListener('OCA\Integriq\Event\\' . $providerEvent, 'OCA\Dossiq\Listener\StufProviderWriteListener');
		}

		// REQ: digital-post-reaches-integriq, what became of a letter. Integriq
		// dispatches DigitalPostDeliveredEvent on EVERY status change of a
		// tracked message, `failed` and `read` included, so this is how a case
		// learns that a letter did not arrive rather than going on showing the
		// last good news anyone heard. FQN string, and NO `class_exists`
		// guard: Nextcloud runs this register() before integriq's autoloader
		// exists, so the guard read false on every live instance and the
		// listener never registered (measured on idp-live, 2026-10-07).
		// Registering by name autoloads nothing; without integriq nobody
		// raises the event and the listener never runs.
		$context->registerEventListener(
			\OCA\Dossiq\Listener\DigitalPostDeliveredListener::EVENT,
			\OCA\Dossiq\Listener\DigitalPostDeliveredListener::class
		);
	}//end registerDeliveryListeners()

	/**
	 * Listen for work arriving from a form, a channel or a message.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerIntakeListeners(IRegistrationContext $context): void {
		$this->registerFormIntake(context: $context);
		$this->registerRoutedIntake(context: $context);
		$this->registerReceivedMessageIntake(context: $context);
	}//end registerIntakeListeners()

	/**
	 * Open a case from a submitted form.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerFormIntake(IRegistrationContext $context): void {
		// REQ-LEAF-103 (leaf-integrations): a submission of a form a case type
		// bound opens a case with the statutory clock already running. `forms`
		// is optional: the event name is an FQN STRING on the listener, never
		// an import, because a type hint on a class the instance does not have
		// is a fatal when the container builds the listener. Registered by
		// name, the container only builds it when forms raises the event, so
		// an instance without forms boots and never builds it. No
		// `class_exists` guard: see BY NAME in the class docblock.
		$context->registerEventListener(
			\OCA\Dossiq\Listener\FormSubmittedListener::EVENT,
			\OCA\Dossiq\Listener\FormSubmittedListener::class
		);
	}//end registerFormIntake()

	/**
	 * Open a case for a message integriq routed to a case schema.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRoutedIntake(IRegistrationContext $context): void {
		// REQ: an-intake-message-opens-a-case. Integriq receives on a channel,
		// matches a routing rule and asks whoever owns the target to open one.
		// Nothing answered, so every form submission, messaging message and
		// public space report it routed was held with "No app opened a case
		// for this message". An FQN string for the reason the delivery seam
		// above uses one: integriq is optional, and a cross-app event class
		// name is a runtime lookup this app can only follow. No `class_exists`
		// guard: see BY NAME in the class docblock.
		$context->registerEventListener(
			\OCA\Dossiq\Listener\IntakeMessageRoutedListener::EVENT,
			\OCA\Dossiq\Listener\IntakeMessageRoutedListener::class
		);
	}//end registerRoutedIntake()

	/**
	 * Answer integriq's offer of a received message.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerReceivedMessageIntake(IRegistrationContext $context): void {
		// REQ: inbound-messages-consume-integriq. Integriq offers every received
		// message to whichever app owns cases, with a result slot the listener
		// answers linked, created or declined. Nothing listened for it, so
		// every offer went unanswered and landed in integriq's `unassigned`.
		// That is correct behaviour on integriq's part, and the app that had
		// gone quiet was this one. FQN string and no `class_exists` guard,
		// the same as the ones above and for the same reason.
		//
		// It is a DIFFERENT event from IntakeMessageRoutedEvent above, and the
		// two listeners are not duplicates. That one answers a routing rule
		// that already decided a message belongs to a case schema; this one is
		// offered a message and its detected reference and has to decide.
		$context->registerEventListener(
			\OCA\Dossiq\Listener\MessageReceivedListener::EVENT,
			\OCA\Dossiq\Listener\MessageReceivedListener::class
		);
	}//end registerReceivedMessageIntake()

	/**
	 * Listen for what a resident did on their own case in the portal.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerPortalListeners(IRegistrationContext $context): void {
		foreach (self::PORTAL_LISTENERS as [$event, $listener]) {
			$context->registerEventListener($event, $listener);
		}
	}//end registerPortalListeners()
}//end class
