<?php

/**
 * Dossiq object-lifecycle listener registrar.
 *
 * The notifier plus the OpenRegister object-lifecycle listeners that are not
 * scoped to a single subsystem: KPI cache invalidation and role-routing
 * cache invalidation. Subsystem-scoped listeners live in their own
 * registrars ({@see IntakeListenerRegistrar}, {@see TermTimerRegistrar}).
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\TenantMembershipChangedListener;
use OCA\Dossiq\Listener\EmailTemplateVersionListener;
use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCA\Dossiq\Listener\PublishedTenderFactsRecorder;
use OCA\Dossiq\Listener\MapLayerHostListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the notifier and the cross-subsystem object-lifecycle listeners.
 *
 * @psalm-suppress UnusedClass
 *
 * What it binds itself are the listeners of no one subsystem (e-mail template
 * versions, the submission closing date, map layer hosts, tenant
 * memberships). The cache-invalidation listeners, the delete guards and the
 * per-subsystem registrars each have a registrar of their own
 * ({@see CacheInvalidationListenerRegistrar}, {@see DeleteGuardListenerRegistrar},
 * {@see SubsystemListenerRegistrars}), called in the order they were always
 * bound in (method-decomposition 8gi).
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ObjectListenerRegistrar {
	/**
	 * Register the notifier and the cross-subsystem object listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		(new CacheInvalidationListenerRegistrar())->register(context: $context);
		(new DeleteGuardListenerRegistrar())->register(context: $context);
		$this->registerEmailTemplateVersionListener(context: $context);
		$this->registerSubmissionClosingDate(context: $context);
		$this->registerMapLayerHostListener(context: $context);
		(new SubsystemListenerRegistrars())->register(context: $context);
		// A user's tenant ids are kept for a minute; a tenantUser change drops them.
		foreach (TenantMembershipChangedListener::EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: TenantMembershipChangedListener::class);
		}
	}//end register()

	/**
	 * Register the marker that writes whether a submission came in on time for
	 * its case's closing date (on the create only: what came in on time stays
	 * on time), and the guard that admits a late one only with a reason.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tenders-run-on-the-tender-case-type
	 */
	private function registerSubmissionClosingDate(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectCreatingEvent::class,
			listener: SubmissionClosingDateMarker::class
		);
		$context->registerEventListener(
			event: ObjectUpdatingEvent::class,
			listener: LateSubmissionAdmissionGuard::class
		);
		// A confirmed contract notice keeps the tender's facts as published (REQ-PPP-004).
		$context->registerEventListener(
			event: ObjectCreatingEvent::class,
			listener: PublishedTenderFactsRecorder::class
		);
		$context->registerEventListener(
			event: ObjectUpdatingEvent::class,
			listener: PublishedTenderFactsRecorder::class
		);
	}//end registerSubmissionClosingDate()

	/**
	 * Register the email template version listener on create and update.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerEmailTemplateVersionListener(IRegistrationContext $context): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $templateEvent) {
			$context->registerEventListener(
				event: $templateEvent,
				listener: EmailTemplateVersionListener::class
			);
		}
	}//end registerEmailTemplateVersionListener()

	/**
	 * Register the map layer host listener on create and update.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/gis-integration/spec.md
	 */
	private function registerMapLayerHostListener(IRegistrationContext $context): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $layerEvent) {
			$context->registerEventListener(
				event: $layerEvent,
				listener: MapLayerHostListener::class
			);
		}
	}//end registerMapLayerHostListener()
}//end class
