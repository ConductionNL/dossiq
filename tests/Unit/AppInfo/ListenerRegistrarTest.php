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
use PHPUnit\Framework\TestCase;

/**
 * The top-level registrar runs every part in its order, so a listener that
 * must run before another (object listeners before the immutability guard,
 * the case type guards before the derived status) keeps its place.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @uses \OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DerivedStatusListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\WorkflowListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TermTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMergeRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\BulkActionRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CrossAppListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PrioritisedSubscription
 * @uses \OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeadlineTimerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars
 * @uses \OCA\Dossiq\Listener\Registrar\TaskListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\DecisionListenerRegistrar
 * @uses \OCA\Dossiq\Listener\Registrar\PreSaveBlock
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\ListenerRegistrar::class)]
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
