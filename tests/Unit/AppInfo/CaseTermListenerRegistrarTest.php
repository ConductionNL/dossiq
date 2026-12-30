<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\ApplicantTermNoteListener;
use OCA\Dossiq\Listener\CaseAnchoredDeadlineListener;
use OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener;
use OCA\Dossiq\Listener\CaseInheritedDeadlineListener;
use OCA\Dossiq\Listener\CasePlannedEndListener;
use OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener;
use OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The statutory term's deadline and the applicant's note run on updates only,
 * the note after the deadline it reads.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
class CaseTermListenerRegistrarTest extends TestCase {
	use RecordsRegistrations;

	/**
	 * The anchored deadline runs on creates and updates (deadlines-anchored-on-case-dates, REQ-TERM-ANCHOR-01);
	 * the term deadline and the note run on updates, the note after the deadline.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function testTheTermListenersRunOnUpdatesAtTheirPriorities(): void {
		(new CaseTermListenerRegistrar())->subscribe(dispatcher: $this->recordingDispatcher(), via: new PrioritisedSubscription());

		self::assertSame(
			expected: [
				[ObjectCreatingEvent::class, CaseInheritedDeadlineListener::class, CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY],
				[ObjectUpdatingEvent::class, CaseInheritedDeadlineListener::class, CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY],
				[ObjectCreatingEvent::class, CaseAnchoredDeadlineListener::class, CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY],
				[ObjectUpdatingEvent::class, CaseAnchoredDeadlineListener::class, CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY],
				[ObjectUpdatingEvent::class, CaseDeadlineFollowsTermListener::class, CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY],
				[ObjectCreatingEvent::class, CasePlannedEndListener::class, CaseTypeListenerRegistrar::PLANNED_END_PRIORITY],
				[ObjectCreatingEvent::class, ApplicantTermNoteListener::class, CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY],
				[ObjectUpdatingEvent::class, ApplicantTermNoteListener::class, CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY],
			],
			actual: $this->listeners
		);
	}//end testTheTermListenersRunOnUpdatesAtTheirPriorities()

	/**
	 * The term-follow listener acts on terms, not cases, so it stays a plain
	 * registration, last on both pre-persist events.
	 *
	 * @return void
	 */
	public function testTheTermFollowListenerStaysAPlainRegistration(): void {
		(new CaseTermListenerRegistrar())->register(context: $this->recordingContext());

		self::assertSame(
			expected: [
				[ObjectCreatingEvent::class, TermSaveMovesCaseDeadlineListener::class, CaseTermListenerRegistrar::TERM_FOLLOW_PRIORITY],
				[ObjectUpdatingEvent::class, TermSaveMovesCaseDeadlineListener::class, CaseTermListenerRegistrar::TERM_FOLLOW_PRIORITY],
			],
			actual: $this->listeners
		);
	}//end testTheTermFollowListenerStaysAPlainRegistration()

	/**
	 * The registrar registers no services and no other listeners.
	 *
	 * @return void
	 */
	public function testNothingElseIsRegistered(): void {
		(new CaseTermListenerRegistrar())->register(context: $this->recordingContext());

		self::assertSame(expected: [], actual: $this->services);
		self::assertCount(expectedCount: 2, haystack: $this->listeners);
	}//end testNothingElseIsRegistered()
}//end class
