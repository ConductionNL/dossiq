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
use OCA\Dossiq\Listener\PublicRestrictionRegistrationListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		(new CacheInvalidationListenerRegistrar())->register(context: $context);
		(new DeleteGuardListenerRegistrar())->register(context: $context);
		(new TemplateAndLayerListenerRegistrar())->registerEmailTemplateVersion(context: $context);
		(new TenderListenerRegistrar())->register(context: $context);
		(new TemplateAndLayerListenerRegistrar())->registerMapLayerHost(context: $context);
		// A decision on a case type that declares a public-law restriction is handed to integriq.
		$context->registerEventListener(event: ObjectCreatedEvent::class, listener: PublicRestrictionRegistrationListener::class);
		(new SubsystemListenerRegistrars())->register(context: $context);
		// A user's tenant ids are kept for a minute; a tenantUser change drops them.
		foreach (TenantMembershipChangedListener::EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: TenantMembershipChangedListener::class);
		}
	}//end register()

}//end class
