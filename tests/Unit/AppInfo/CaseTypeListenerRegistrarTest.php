<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\ApplicantTermNoteListener;
use OCA\Dossiq\Listener\CasePlannedEndListener;
use OCA\Dossiq\Listener\CaseAnchoredDeadlineListener;
use OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener;
use OCA\Dossiq\Listener\CaseFlowPinListener;
use OCA\Dossiq\Listener\CaseInheritedDeadlineListener;
use OCA\Dossiq\Listener\CaseOpeningDefaultsListener;
use OCA\Dossiq\Listener\RequestCaseFactsListener;
use OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener;
use OCA\Dossiq\Listener\CaseTeamAccessListener;
use OCA\Dossiq\Listener\CaseGovernanceBodyListener;
use OCA\Dossiq\Listener\CaseTypeExtensionStampListener;
use OCA\Dossiq\Listener\CasePortalFactsListener;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCA\Dossiq\Listener\CaseTypeIdentifierListener;
use OCA\Dossiq\Listener\CaseTypeParentCycleListener;
use OCA\Dossiq\Listener\StatusTypeUniqueNameListener;
use OCA\Dossiq\Listener\CaseTypeValidityWindowListener;
use OCA\Dossiq\Listener\CaseTypePortalWithdrawalListener;
use OCA\Dossiq\Listener\CaseTypePortalJointFilingListener;
use OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener;
use OCA\Dossiq\Listener\MilestoneDependencyCycleListener;
use OCA\Dossiq\Listener\RequestReadsForgetListener;
use OCA\Dossiq\Listener\HandlerPublicNameListener;
use OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\PreSaveBlockRows;

/**
 * The case type guards run before both kinds of save, the inherited
 * deadline after them, the term-following deadline and the applicant note
 * after that, and team access after the save.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class CaseTypeListenerRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testEveryListenerIsRegisteredWithItsPriority(): void {
		(new CaseTypeListenerRegistrar())->register(context: $this->recordingContext());

		$expected = [];
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $event) {
			$expected[] = [$event, CaseTypeParentCycleListener::class, 0];
			$expected[] = [$event, StatusTypeUniqueNameListener::class, 0];
			$expected[] = [$event, CaseTypeValidityWindowListener::class, 0];
			$expected[] = [$event, CaseTypePortalWithdrawalListener::class, 0];
			$expected[] = [$event, CaseTypePortalJointFilingListener::class, 0];
			$expected[] = [$event, CaseTypeStatusActionKeysListener::class, 0];
			$expected[] = [$event, 'OCA\\Dossiq\\Listener\\CaseTypeDefaultGuard', 0];
			$expected[] = [$event, MilestoneDependencyCycleListener::class, 0];
			$expected[] = [$event, CasePortalThemeListener::class, 0];
			$expected[] = [$event, CasePortalFactsListener::class, 0];
			$expected[] = [$event, CaseGovernanceBodyListener::class, 0];
			$expected[] = [$event, CaseTypeExtensionStampListener::class, 0];
		}

		$expected[] = [ObjectCreatingEvent::class, CaseTypeIdentifierListener::class, 0];
		$expected[] = [ObjectCreatingEvent::class, 'OCA\\Dossiq\\Listener\\CaseTypeValidityGuard', 0];
		$expected[] = ['OCA\\OpenRegister\\Event\\ObjectCreatedEvent', 'OCA\\Dossiq\\Listener\\CaseTypeDefaultKeeper', 0];
		$expected[] = ['OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', 'OCA\\Dossiq\\Listener\\CaseTypeDefaultKeeper', 0];
		$expected[] = [ObjectCreatingEvent::class, CaseOpeningDefaultsListener::class, 0];
		$expected[] = [ObjectCreatingEvent::class, CaseFlowPinListener::class, 0];
		$expected[] = [ObjectCreatingEvent::class, RequestCaseFactsListener::class, 0];
		$expected[] = [ObjectCreatedEvent::class, CaseTeamAccessListener::class, 0];
		$expected[] = [ObjectUpdatedEvent::class, CaseTeamAccessListener::class, 0];
		$expected[] = [ObjectCreatingEvent::class, TermSaveMovesCaseDeadlineListener::class, -1000];
		$expected[] = [ObjectUpdatingEvent::class, TermSaveMovesCaseDeadlineListener::class, -1000];
		// The priority-0 pre-save listeners are subscribed at boot in the pre-save block.
		$expected = PreSaveBlockRows::outside(rows: $expected);
		foreach (RequestReadsForgetListener::EVENTS as $event) {
			$expected[] = [$event, RequestReadsForgetListener::class, CaseTypeListenerRegistrar::STORE_FORGET_PRIORITY];
		}

		self::assertSame($expected, $this->listeners);
	}//end testEveryListenerIsRegisteredWithItsPriority()

	/**
	 * The deadline chain subscribes from boot(), each listener at the priority
	 * it had as a plain registration. Without an OpenRegister that takes a
	 * subscription priority (as here), each is the plain service listener at
	 * that priority, exactly as before.
	 *
	 * @return void
	 */
	public function testTheDeadlineChainSubscribesAtItsPriorities(): void {
		$dispatcher = $this->recordingDispatcher();
		$via        = new PrioritisedSubscription();
		(new CaseTermListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $via);
		(new CaseFactsListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: $via);

		self::assertSame(
			expected: [
				[ObjectCreatingEvent::class, CaseInheritedDeadlineListener::class, -100],
				[ObjectUpdatingEvent::class, CaseInheritedDeadlineListener::class, -100],
				[ObjectCreatingEvent::class, CaseAnchoredDeadlineListener::class, -105],
				[ObjectUpdatingEvent::class, CaseAnchoredDeadlineListener::class, -105],
				[ObjectUpdatingEvent::class, CaseDeadlineFollowsTermListener::class, -110],
				[ObjectCreatingEvent::class, CasePlannedEndListener::class, -115],
				[ObjectCreatingEvent::class, ApplicantTermNoteListener::class, -120],
				[ObjectUpdatingEvent::class, ApplicantTermNoteListener::class, -120],
				[ObjectCreatingEvent::class, HandlerPublicNameListener::class, CaseFactsListenerRegistrar::HANDLER_NAME_PRIORITY],
				[ObjectUpdatingEvent::class, HandlerPublicNameListener::class, CaseFactsListenerRegistrar::HANDLER_NAME_PRIORITY],
			],
			actual: $this->listeners
		);
	}//end testTheDeadlineChainSubscribesAtItsPriorities()

	/**
	 * No two listeners of the chain share a priority, so a slot per priority
	 * keeps each one's exact position.
	 *
	 * @return void
	 */
	public function testEveryChainPriorityIsHeldByOneListener(): void {
		$priorities = [
			CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY,
			CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY,
			CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY,
			CaseTypeListenerRegistrar::PLANNED_END_PRIORITY,
			CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY,
			CaseFactsListenerRegistrar::HANDLER_NAME_PRIORITY,
		];

		self::assertSame(expected: $priorities, actual: array_values(array_unique($priorities)));
	}//end testEveryChainPriorityIsHeldByOneListener()

	public function testTheDeadlineListenersRunInOrderAfterTheGuards(): void {
		// Lower runs later: the inherited deadline is set before the term moves it,
		// and the applicant's note is written last, about the deadline that stands.
		self::assertGreaterThan(CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY, CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY);
		self::assertGreaterThan(CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY, CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY);
		self::assertLessThan(0, CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY);
	}//end testTheDeadlineListenersRunInOrderAfterTheGuards()
}//end class
