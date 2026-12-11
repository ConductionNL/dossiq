<?php

/**
 * Dossiq cache-invalidation listener registrar.
 *
 * The listeners that drop or move what is kept about cases when an object
 * changes (KPI caches, dependent terms, role resolution), moved out of
 * {@see ObjectListenerRegistrar} unchanged (method-decomposition 8gi).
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\DependentTermListener;
use OCA\Dossiq\Listener\KpiCacheInvalidationListener;
use OCA\Dossiq\Listener\RoleMutationListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners that invalidate what is kept when an object changes.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class CacheInvalidationListenerRegistrar {
	/**
	 * Registers the listeners that invalidate what is kept when an object changes.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerCacheInvalidationListeners(context: $context);
	}//end register()

	/**
	 * Register the KPI and role-routing cache-invalidation listeners.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerCacheInvalidationListeners(IRegistrationContext $context): void {
		$this->registerKpiCacheInvalidation(context: $context);

		// A term event that moves a date offers the same move to the cases
		// waiting on that case. Registered on the create only: the event row
		// is written once per move, and the instance it names is rewritten
		// several times for the same one.
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: DependentTermListener::class
		);

		$this->registerRoleMutationListeners(context: $context);
	}//end registerCacheInvalidationListeners()

	/**
	 * Register the KPI cache invalidation on create, update and delete.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerKpiCacheInvalidation(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: KpiCacheInvalidationListener::class
		);

		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: KpiCacheInvalidationListener::class
		);

		$context->registerEventListener(
			event: ObjectDeletedEvent::class,
			listener: KpiCacheInvalidationListener::class
		);
	}//end registerKpiCacheInvalidation()

	/**
	 * Register the role-routing cache invalidation on role mutations.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerRoleMutationListeners(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectCreatedEvent::class,
			listener: RoleMutationListener::class
		);
		$context->registerEventListener(
			event: ObjectUpdatedEvent::class,
			listener: RoleMutationListener::class
		);
		$context->registerEventListener(
			event: ObjectDeletedEvent::class,
			listener: RoleMutationListener::class
		);
	}//end registerRoleMutationListeners()
}//end class
