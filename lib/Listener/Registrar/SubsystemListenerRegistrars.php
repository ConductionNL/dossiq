<?php

/**
 * Dossiq subsystem listener registrars.
 *
 * The per-subsystem object-lifecycle registrars, called in their fixed
 * order, moved out of {@see ObjectListenerRegistrar} unchanged
 * (method-decomposition 8gi).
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

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Runs every per-subsystem object-lifecycle registrar.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class SubsystemListenerRegistrars {
	/**
	 * Runs every per-subsystem object-lifecycle registrar.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerSubsystemRegistrars(context: $context);
	}//end register()

	/**
	 * Hand the context to each subsystem's own registrar.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function registerSubsystemRegistrars(IRegistrationContext $context): void {
		(new IntakeListenerRegistrar())->register(context: $context);
		(new CaseTypeIntakeListenerRegistrar())->register(context: $context);
		(new ContactListenerRegistrar())->register(context: $context);
		(new DocumentListenerRegistrar())->register(context: $context);
		(new PersonListenerRegistrar())->register(context: $context);
		(new CaseRequesterListenerRegistrar())->register(context: $context);
		(new CaseAccessListenerRegistrar())->register(context: $context);
		(new DisclosureListenerRegistrar())->register(context: $context);
		(new CaseLinkListenerRegistrar())->register(context: $context);
		(new ForfeitInvoiceListenerRegistrar())->register(context: $context);
		(new OnboardingListenerRegistrar())->register(context: $context);
		(new CaseActivityListenerRegistrar())->register(context: $context);
	}//end registerSubsystemRegistrars()
}//end class
