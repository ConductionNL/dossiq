<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\BulkActionRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar;
use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\ListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\TermTimerRegistrar;
use OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The top-level registrar runs every part in its order, so a listener that
 * must run before another (object listeners before the immutability guard,
 * the case type guards before the derived status) keeps its place.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\ListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TermTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\BulkActionRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class ListenerRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testEveryPartRunsOnceInItsOrder(): void {
		$parts = [
			new ObjectListenerRegistrar(),
			new ImmutabilityListenerRegistrar(),
			new CaseTypeListenerRegistrar(),
			new DerivedStatusListenerRegistrar(),
			new UnnarrowedListenerRegistrar(),
			new WorkflowListenerRegistrar(),
			new IntakeObligationListenerRegistrar(),
			new TermTimerRegistrar(),
			new CaseMergeRegistrar(),
			new BulkActionRegistrar(),
			new CrossAppListenerRegistrar(),
		];
		foreach ($parts as $part) {
			$part->register(context: $this->recordingContext());
		}

		$expectedListeners = $this->listeners;
		$expectedServices  = array_column($this->services, 0);
		$this->listeners   = [];
		$this->services    = [];

		(new ListenerRegistrar())->register(context: $this->recordingContext());

		self::assertSame($expectedListeners, $this->listeners);
		self::assertSame($expectedServices, array_column($this->services, 0));
		self::assertGreaterThan(50, count($this->listeners));
	}//end testEveryPartRunsOnceInItsOrder()
}//end class
