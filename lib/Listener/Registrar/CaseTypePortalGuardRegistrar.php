<?php

/**
 * Dossiq case type portal guard registrar.
 *
 * The two guards on what a case type promises the portal: a withdrawal the
 * workflow can write (REQ-PORTAL-014) and a joint filing a co-applicant role
 * type can seat (REQ-PORTAL-033). Wired by {@see CaseTypeListenerRegistrar}
 * per pre-persist event, in this order, between its parent cycle and
 * milestone cycle guards.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseTypePortalJointFilingListener;
use OCA\Dossiq\Listener\CaseTypePortalWithdrawalListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the case type's portal guards on one pre-persist event.
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
 */
class CaseTypePortalGuardRegistrar {

	/**
	 * The guards, in the order they run.
	 *
	 * @var array<int, class-string>
	 */
	public const GUARDS = [
		CaseTypePortalWithdrawalListener::class,
		CaseTypePortalJointFilingListener::class,
	];

	/**
	 * Register every portal guard on the event.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 * @param string               $event   The pre-persist event class.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-case-type-declares-a-joint-filing-only-with-a-co-applicant-role-type-req-portal-033
	 */
	public function register(IRegistrationContext $context, string $event): void {
		foreach (self::GUARDS as $guard) {
			$context->registerEventListener(event: $event, listener: $guard);
		}
	}//end register()
}//end class
