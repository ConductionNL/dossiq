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
use OCA\Dossiq\Listener\CasePlannedEndListener;
use OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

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
	 * A listener that hears both the create and the update of an object.
	 *
	 * @var array<int, class-string>
	 */
	private const array CREATE_AND_UPDATE = [ObjectCreatingEvent::class, ObjectUpdatingEvent::class];

	/**
	 * Each listener, the events it hears and its priority, in registration order.
	 *
	 * - CaseAnchoredDeadlineListener, create and update: a case type's
	 *   deadlineRule counts from dates on the case, so a new case gets its
	 *   window and a changed date moves it.
	 * - CaseDeadlineFollowsTermListener, update only: no term exists before the
	 *   case does; the bind that follows the create writes the date back
	 *   through the mirror.
	 * - TermSaveMovesCaseDeadlineListener, create and update of a TERM inside a
	 *   system operation (an example set install): OpenRegister withholds the
	 *   after-save events there, so the term moves its case's deadline before
	 *   it is stored. Last, so it sees what the other listeners changed.
	 * - CasePlannedEndListener, create only: a new case without a planned end
	 *   date plans to end on its deadline (dossiq#5327); on an update an empty
	 *   one is a choice.
	 * - ApplicantTermNoteListener, create and update: a case created with its
	 *   dates (an example set, an import) is never updated, so a create alone
	 *   must carry them too.
	 *
	 * @var array<int, array{0: class-string, 1: array<int, class-string>, 2: int}>
	 */
	private const array REGISTRATIONS = [
		[CaseAnchoredDeadlineListener::class, self::CREATE_AND_UPDATE, CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY],
		[CaseDeadlineFollowsTermListener::class, [ObjectUpdatingEvent::class], CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY],
		[TermSaveMovesCaseDeadlineListener::class, self::CREATE_AND_UPDATE, self::TERM_FOLLOW_PRIORITY],
		[CasePlannedEndListener::class, [ObjectCreatingEvent::class], CaseTypeListenerRegistrar::PLANNED_END_PRIORITY],
		[ApplicantTermNoteListener::class, self::CREATE_AND_UPDATE, CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY],
	];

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
		foreach (self::REGISTRATIONS as [$listener, $events, $priority]) {
			foreach ($events as $event) {
				$context->registerEventListener(event: $event, listener: $listener, priority: $priority);
			}
		}
	}//end register()
}//end class
