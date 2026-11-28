<?php

/**
 * Dossiq CaseChangeGate
 *
 * Refuses a caller who may not change a case, before anything is written.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;

/**
 * The per-case mutation guard a route runs before it writes.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class CaseChangeGate {

	/**
	 * Constructor.
	 *
	 * @param CaseAccessGuardInterface $caseAccessGuard Per-case mutation authorization (fails closed).
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly CaseAccessGuardInterface $caseAccessGuard,
	) {
	}//end __construct()

	/**
	 * Throw unless the caller may change the case.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The caller.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException If the caller may not change the case.
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireChange(string $caseId, IUser $user): void {
		$this->caseAccessGuard->assertCaseMutationAccess(caseId: $caseId, user: $user);
	}//end requireChange()
}//end class
