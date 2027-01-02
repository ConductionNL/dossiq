<?php

/**
 * Dossiq case term listener registrar.
 *
 * The two listeners that follow a case's statutory term into its save: the
 * deadline the term sets, and the applicant's note about that deadline.
 * Wired by `CaseTypeListenerRegistrar`, after its own save listeners, at the
 * priorities that registrar declares beside the inherited deadline's, so the
 * three deadline priorities stay readable in one place.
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
 * @spec openspec/specs/termijn-binding/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\ApplicantTermNoteListener;
use OCA\Dossiq\Listener\CaseAnchoredDeadlineListener;
use OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener;
use OCA\Dossiq\Listener\CaseInheritedDeadlineListener;
use OCA\Dossiq\Listener\CasePlannedEndListener;
use OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Registers the listeners that write the anchored deadline, the statutory term's deadline, a new case's planned end and the applicant's term note.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class CaseTermListenerRegistrar {
	/**
	 * After every other listener on a save, so the term is followed as it will be stored.
	 */
	public const TERM_FOLLOW_PRIORITY = -1000;

	/**
	 * Register the term deadline and the applicant's term note listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	public function register(IRegistrationContext $context): void {
		// Create and update of a TERM inside a system operation (an example set
		// install): OpenRegister withholds the after-save events there, so the
		// term moves its case's deadline before it is stored. Last, so it sees
		// what the other listeners changed in the save. A term, not a case, so
		// it stays a plain listener rather than a case-schema-narrowed one.
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$context->registerEventListener(
				event: $event,
				listener: TermSaveMovesCaseDeadlineListener::class,
				priority: self::TERM_FOLLOW_PRIORITY
			);
		}
	}//end register()

	/**
	 * Subscribe the case deadline chain (from boot()): inherited (-100),
	 * anchored (-105), term deadline (-110), planned end (-115), term note (-120).
	 *
	 * Each sits alone at its priority on its event, and each guards on the case
	 * schema first, so it subscribes through a case-schema-narrowed slot at the
	 * same priority: a write of any other object neither builds nor calls it,
	 * and its order against every other listener is unchanged
	 * ({@see PrioritisedSubscription}).
	 *
	 * @param IEventDispatcher        $dispatcher The live event dispatcher.
	 * @param PrioritisedSubscription $via        The prioritised case subscription.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
	 */
	public function subscribe(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		$this->subscribeDeadlines(dispatcher: $dispatcher, via: $via);
		$this->subscribePlanning(dispatcher: $dispatcher, via: $via);
	}//end subscribe()

	/**
	 * Subscribe the listeners that set and move a case's deadline.
	 *
	 * @param IEventDispatcher       $dispatcher The dispatcher.
	 * @param PrioritisedSubscription $via        The subscription helper.
	 *
	 * @return void
	 */
	private function subscribeDeadlines(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		// CREATE AND UPDATE: the deadline a case inherits from its case type,
		// after the calculation has filled in the start date it counts from.
		$via->addOnSaves(
			dispatcher: $dispatcher,
			listener: CaseInheritedDeadlineListener::class,
			priority: CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY
		);

		// CREATE AND UPDATE: a case type's deadlineRule counts from dates on
		// the case, so a new case gets its window and a changed date moves it.
		$via->addOnSaves(
			dispatcher: $dispatcher,
			listener: CaseAnchoredDeadlineListener::class,
			priority: CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY
		);

		// UPDATE ONLY. No term exists before the case does; the bind that
		// follows the create writes the date back through the mirror.
		$via->add(
			dispatcher: $dispatcher,
			slot: new ListenerSlot(
				event: ObjectUpdatingEvent::class,
				listener: CaseDeadlineFollowsTermListener::class,
				priority: CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY
			)
		);
	}//end subscribeDeadlines()

	/**
	 * Subscribe the listeners that plan a new case's end and note its term dates.
	 *
	 * @param IEventDispatcher       $dispatcher The dispatcher.
	 * @param PrioritisedSubscription $via        The subscription helper.
	 *
	 * @return void
	 */
	private function subscribePlanning(IEventDispatcher $dispatcher, PrioritisedSubscription $via): void {
		// CREATE ONLY: a new case without a planned end date plans to end on
		// its deadline (dossiq#5327); on an update an empty one is a choice.
		$via->add(
			dispatcher: $dispatcher,
			slot: new ListenerSlot(
				event: ObjectCreatingEvent::class,
				listener: CasePlannedEndListener::class,
				priority: CaseTypeListenerRegistrar::PLANNED_END_PRIORITY
			)
		);

		// Create and update: a case created with its dates (an example set,
		// an import) is never updated, so a create alone must carry them too.
		$via->addOnSaves(
			dispatcher: $dispatcher,
			listener: ApplicantTermNoteListener::class,
			priority: CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY
		);
	}//end subscribePlanning()
}//end class
