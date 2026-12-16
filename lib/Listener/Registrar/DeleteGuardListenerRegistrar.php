<?php

/**
 * Dossiq delete guard listener registrar.
 *
 * The guards that refuse to delete a case, a Woo refusal ground or a case
 * type still in use, each on the delete and on the move away, moved out of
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

use OCA\Dossiq\Listener\CaseDeleteGuardListener;
use OCA\Dossiq\Listener\CaseTypeDeleteGuard;
use OCA\Dossiq\Listener\CaseTypePartDeleteGuard;
use OCA\Dossiq\Listener\DisclosureRefusalGroundDeleteGuard;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the guards that refuse a delete.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DeleteGuardListenerRegistrar {
	/**
	 * Registers the guards that refuse a delete.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerCaseDeleteGuard(context: $context);
		$this->registerWooRefusalGroundDeleteGuard(context: $context);
		$this->registerCaseTypeDeleteGuard(context: $context);
		$this->registerCaseTypePartDeleteGuard(context: $context);
	}//end register()

	/**
	 * Register the case delete guard (REQ-CM-35).
	 *
	 * The binding is by schema: `CaseDeleteGuardListener` guards the schema
	 * named by {@see CaseDeleteGuardListener::GUARDED_SCHEMA_CONFIG_KEY} and
	 * returns for every other schema on the instance. Nextcloud's
	 * registration API takes an event class and a listener class and has no
	 * place for a schema, so the binding is named here and honoured there.
	 *
	 * The PRE-persist event is the only one that can refuse: `ObjectDeletedEvent`
	 * fires after the row is gone (ADR-078).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerCaseDeleteGuard(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectDeletingEvent::class,
			listener: CaseDeleteGuardListener::class
		);
		$context->registerEventListener(
			event: ObjectLeavingEvent::class,
			listener: CaseDeleteGuardListener::class
		);
	}//end registerCaseDeleteGuard()

	/**
	 * Register the Woo refusal-ground delete guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerWooRefusalGroundDeleteGuard(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectDeletingEvent::class,
			listener: DisclosureRefusalGroundDeleteGuard::class
		);
		$context->registerEventListener(
			event: ObjectLeavingEvent::class,
			listener: DisclosureRefusalGroundDeleteGuard::class
		);
	}//end registerWooRefusalGroundDeleteGuard()

	/**
	 * Register the case type delete guard.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerCaseTypeDeleteGuard(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectDeletingEvent::class,
			listener: CaseTypeDeleteGuard::class
		);
		$context->registerEventListener(
			event: ObjectLeavingEvent::class,
			listener: CaseTypeDeleteGuard::class
		);
	}//end registerCaseTypeDeleteGuard()

	/**
	 * Register the guard on status, result and role types that cases use.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function registerCaseTypePartDeleteGuard(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: ObjectDeletingEvent::class,
			listener: CaseTypePartDeleteGuard::class
		);
		$context->registerEventListener(
			event: ObjectLeavingEvent::class,
			listener: CaseTypePartDeleteGuard::class
		);
	}//end registerCaseTypePartDeleteGuard()
}//end class
