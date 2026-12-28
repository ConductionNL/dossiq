<?php

/**
 * The case delete guard is registered, on the event that can still refuse.
 *
 * A guard that is defined but never registered looks exactly like a guard that
 * passes: no listener runs, no error is raised, and every delete succeeds.
 * `ChecklistRunImmutabilityListener` sat unreferenced by any registrar for
 * months for precisely that reason, so the registration is pinned here rather
 * than assumed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/case-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar;
use OCA\Dossiq\Listener\CaseDeleteGuardListener;
use OCA\Dossiq\Listener\TenantMembershipChangedListener;
use OCA\Dossiq\Listener\ContactMomentPipelinqListener;
use OCA\Dossiq\Listener\ReportGroupingOnCreateListener;
use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\PreSaveBlockRows;

#[UsesClass(\OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar::class)]
class ObjectListenerRegistrarTest extends TestCase {

	/**
	 * The closing date marker runs before a submission is created, and not on
	 * its later updates; the late admission guard runs on the updates.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
	 */
	public function testTheClosingDateMarkerIsOnTheCreateAndTheAdmissionGuardOnTheUpdate(): void {
		$registered = $this->registrations();

		$this->assertContains(
			needle: SubmissionClosingDateMarker::class,
			haystack: PreSaveBlockRows::withBlock(registered: $registered, event: 'OCA\OpenRegister\Event\ObjectCreatingEvent'),
			message: 'a submission is marked on time or late before it is written',
		);
		$this->assertNotContains(
			needle: SubmissionClosingDateMarker::class,
			haystack: PreSaveBlockRows::withBlock(registered: $registered, event: 'OCA\OpenRegister\Event\ObjectUpdatingEvent'),
			message: 'what came in on time stays on time',
		);
		$this->assertContains(
			needle: LateSubmissionAdmissionGuard::class,
			haystack: PreSaveBlockRows::withBlock(registered: $registered, event: 'OCA\OpenRegister\Event\ObjectUpdatingEvent'),
			message: 'a late submission is admitted only with a reason',
		);
	}//end testTheClosingDateMarkerIsOnTheCreateAndTheAdmissionGuardOnTheUpdate()

	/**
	 * The delete guard is registered on OpenRegister's pre-persist delete event.
	 *
	 * @return void
	 */
	public function testTheCaseDeleteGuardIsRegistered(): void {
		$registered = $this->registrations();

		$this->assertContains(
			needle: CaseDeleteGuardListener::class,
			haystack: ($registered['OCA\OpenRegister\Event\ObjectDeletingEvent'] ?? []),
			message: 'the guard must be registered, or every delete succeeds and nothing says why',
		);
	}//end testTheCaseDeleteGuardIsRegistered()

	/**
	 * A created contact moment reaches the pipelinq append, on the post-persist
	 * create event that both the KCC werkplek and the case page's Log contact
	 * form cross.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pipelinq-consumption/spec.md#requirement-a-contact-moment-logged-on-a-case-is-appended-to-pipelinqs-record-req-plq-02
	 */
	public function testTheContactMomentAppendIsOnTheCreateEvent(): void {
		$registered = $this->registrations();

		$this->assertContains(
			needle: ContactMomentPipelinqListener::class,
			haystack: ($registered['OCA\OpenRegister\Event\ObjectCreatedEvent'] ?? []),
			message: 'without it a moment logged on a case never reaches pipelinq',
		);
	}//end testTheContactMomentAppendIsOnTheCreateEvent()

	/**
	 * It is NOT registered on the post-persist event, which cannot refuse.
	 *
	 * `ObjectDeletedEvent` fires after the row is gone, so a guard there stops
	 * nothing (ADR-078). Registering on both would look twice as safe and be
	 * exactly as safe.
	 *
	 * @return void
	 */
	/**
	 * A create, update or delete of a tenantUser row reaches the listener that drops kept memberships.
	 *
	 * @return void
	 */
	public function testATenantUserChangeDropsTheKeptMemberships(): void {
		$registered = $this->registrations();

		foreach (['Created', 'Updated', 'Deleted'] as $change) {
			$this->assertContains(
				needle: TenantMembershipChangedListener::class,
				haystack: ($registered['OCA\OpenRegister\Event\Object' . $change . 'Event'] ?? []),
				message: 'without it a user keeps a tenant they left for up to a minute',
			);
		}
	}//end testATenantUserChangeDropsTheKeptMemberships()

	/**
	 * A created case reaches the report grouping, through the intake registrar
	 * this one calls (ai-features-on-the-case, REQ-AIC-04).
	 *
	 * @return void
	 */
	public function testTheReportGroupingIsRegisteredOnCreation(): void {
		$this->assertContains(
			needle: ReportGroupingOnCreateListener::class,
			haystack: ($this->registrations()['OCA\OpenRegister\Event\ObjectCreatedEvent'] ?? []),
			message: 'without the registration no case is ever grouped, and every grouping test stays green',
		);
	}//end testTheReportGroupingIsRegisteredOnCreation()

	/**
	 * The guard is not on the post persist event.
	 *
	 * @return void
	 */
	public function testTheGuardIsNotOnThePostPersistEvent(): void {
		$registered = $this->registrations();

		$this->assertNotContains(
			needle: CaseDeleteGuardListener::class,
			haystack: ($registered['OCA\OpenRegister\Event\ObjectDeletedEvent'] ?? []),
		);
	}//end testTheGuardIsNotOnThePostPersistEvent()

	/**
	 * The guard is bound to the case schema and to nothing else.
	 *
	 * @return void
	 */
	public function testTheGuardIsBoundToTheCaseSchema(): void {
		$this->assertSame(
			expected: 'case_schema',
			actual: CaseDeleteGuardListener::GUARDED_SCHEMA_CONFIG_KEY,
		);
	}//end testTheGuardIsBoundToTheCaseSchema()

	/**
	 * Run the registrar over a recording context.
	 *
	 * @return array<string, array<int, string>> Listener classes per event class.
	 */
	private function registrations(): array {
		$registered = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[$event][] = $listener;
			}
		);

		(new ObjectListenerRegistrar())->register(context: $context);

		return $registered;
	}//end registrations()
}//end class
