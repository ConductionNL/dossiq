<?php

/**
 * Dossiq case type listener registrar.
 *
 * The two save-time rules REQ-CT-20 gives a case type that derives from a
 * parent: a parent chain may not return to itself, and a case of a child
 * that sets no processing deadline gets its parent's. Both need the resolved
 * chain from `CaseTypeResolver`, which no declarative OpenRegister rule can
 * reach, so both are pre-persist listeners.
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

use OCA\Dossiq\Listener\CaseInheritedDeadlineListener;
use OCA\Dossiq\Listener\CaseGovernanceBodyListener;
use OCA\Dossiq\Listener\CasePortalFactsListener;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCA\Dossiq\Listener\CaseTypeParentCycleListener;
use OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener;
use OCA\Dossiq\Listener\RequestReadsForgetListener;
use OCA\Dossiq\Listener\MilestoneDependencyCycleListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Registers the case type inheritance listeners.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeListenerRegistrar {
	/**
	 * Where the inherited deadline listener runs relative to the rest.
	 *
	 * BELOW OpenRegister's `CalculationOnSaveListener`, which registers at the
	 * default priority of 0. A higher priority runs first, so a negative one
	 * runs after the calculation has filled in `startDate`, which is the date
	 * the inherited deadline is counted from.
	 */
	public const INHERITED_DEADLINE_PRIORITY = -100;

	/**
	 * Where the anchored deadline listener runs relative to the rest.
	 *
	 * After the calculation and the inherited deadline, whose dates a case
	 * type's `deadlineRule` replaces, and before the statutory term, which
	 * still decides while one is bound.
	 */
	public const ANCHORED_DEADLINE_PRIORITY = -105;

	/**
	 * Where the statutory term's deadline is put back into a case save.
	 *
	 * BELOW the inherited deadline listener and the calculation, because it
	 * overrides both: while a case has a statutory term, that term's end date
	 * is the deadline (one term engine, REQ-OTE-01), and a listener that ran
	 * before them would have its value replaced by the calculated one.
	 */
	public const TERM_DEADLINE_PRIORITY = -110;

	/**
	 * Where a new case's empty planned end date is filled from its deadline.
	 *
	 * BELOW the statutory term's deadline, so it plans on the deadline the
	 * save will store, and ABOVE the applicant's term note, which reads the
	 * planned end date as the day the handler plans to decide.
	 */
	public const PLANNED_END_PRIORITY = -115;

	/**
	 * Where the applicant's term note is put into a case save.
	 *
	 * BELOW the statutory term's deadline: the note reads the deadline that
	 * listener just wrote into the save, so it reads no term of its own.
	 */
	public const TERM_NOTE_PRIORITY = -120;

	/**
	 * The case type store forgets its request reads first after an object change.
	 *
	 * @var int
	 */
	public const STORE_FORGET_PRIORITY = 1000;

	/**
	 * Register the case type inheritance listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/specs/case-access-control/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerSavingListeners(context: $context);
		// A case's facts from its case type: opening defaults, a request's case facts, team access.
		(new CaseFactsListenerRegistrar())->register(context: $context);
		// The statutory term's deadline and the applicant's note, after the
		// inherited deadline (method-decomposition 8cs).
		(new CaseTermListenerRegistrar())->register(context: $context);
		// Before any other saved listener, so none of them reads a row the save replaced.
		foreach (RequestReadsForgetListener::EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: RequestReadsForgetListener::class, priority: self::STORE_FORGET_PRIORITY);
		}
	}//end register()

	/**
	 * Subscribe the ordered case deadline chain (from boot()).
	 *
	 * The inherited deadline (-100), the anchored deadline (-105), the term's
	 * deadline (-110), the planned end (-115), the term note (-120) and the
	 * handler's public name (-130) each sit alone at their priority on their
	 * event and each guards on the case schema first. They subscribe through
	 * case-schema-narrowed slots at those same priorities, so a write of any
	 * other object neither builds nor calls them, and their order against every
	 * other listener is what it was ({@see PrioritisedSubscription}).
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$via->add(
				dispatcher: $dispatcher,
				event: $event,
				listener: CaseInheritedDeadlineListener::class,
				priority: self::INHERITED_DEADLINE_PRIORITY
			);
		}

		(new CaseTermListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $via);
		(new CaseFactsListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $via);
	}//end subscribe()

	/**
	 * Register the listeners that guard and complete a case type or case save before it is written.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function registerSavingListeners(IRegistrationContext $context): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: CaseTypeParentCycleListener::class);
			// Two statuses of one case type cannot share a name (#6409). Named
			// by string so this registrar stays within its coupling budget.
			$context->registerEventListener(event: $event, listener: 'OCA\\Dossiq\\Listener\\StatusTypeUniqueNameListener');
			// A validity window that ends before it starts (CT-14f).
			$context->registerEventListener(event: $event, listener: 'OCA\\Dossiq\\Listener\\CaseTypeValidityWindowListener');
			// A withdrawal the portal offers must be one the workflow can
			// write, and a joint filing must have a co-applicant role type to
			// seat the partner on, so the save that declares either is the
			// one refused.
			(new CaseTypePortalGuardRegistrar())->register(context: $context, event: $event);
			// A status action named by role or name gets its status uuid key,
			// the key the portal reads.
			$context->registerEventListener(event: $event, listener: CaseTypeStatusActionKeysListener::class);
			// A draft case type cannot be the default New case pre-selects (CT-13b).
			$context->registerEventListener(event: $event, listener: 'OCA\\Dossiq\\Listener\\CaseTypeDefaultGuard');
			// The same shape one level down: a milestone whose `dependsOn`
			// closes a loop is refused by the edit that creates it, not by
			// whatever touches the case type next.
			$context->registerEventListener(event: $event, listener: MilestoneDependencyCycleListener::class);
			// A case carries its case type's portal theme, the field the
			// portal's theme page reads it by.
			$context->registerEventListener(event: $event, listener: CasePortalThemeListener::class);
			// A case carries the properties its case type shows the resident,
			// the field the portal's case page reads them by.
			$context->registerEventListener(event: $event, listener: CasePortalFactsListener::class);
			// A case carries its case type's governance body, the body a
			// decision a flow raises about it in decidiq is decided under.
			$context->registerEventListener(event: $event, listener: CaseGovernanceBodyListener::class);
			// A case carries its case type's extension rule, the fields the
			// deadline card reads to offer Extend (CM-06e/06f).
			$context->registerEventListener(event: $event, listener: 'OCA\\Dossiq\\Listener\\CaseTypeExtensionStampListener');
		}

		// A new case type without an identifier gets one from its title (CT-01a).
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: 'OCA\\Dossiq\\Listener\\CaseTypeIdentifierListener');
		// A case posted over the API with an expired or not yet valid case
		// type is refused (CT-03b/03c); imports and seeds pass.
		$context->registerEventListener(event: ObjectCreatingEvent::class, listener: 'OCA\\Dossiq\\Listener\\CaseTypeValidityGuard');
		// One default case type at a time, recorded for New case (CT-13a/13c).
		foreach (['OCA\\OpenRegister\\Event\\ObjectCreatedEvent', 'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent'] as $saved) {
			$context->registerEventListener(event: $saved, listener: 'OCA\\Dossiq\\Listener\\CaseTypeDefaultKeeper');
		}
	}//end registerSavingListeners()
}//end class
