<?php

/**
 * The old CaseAccessGuard presented as the CaseAccessQuestion contract, for tests that pin the guard's rows.
 *
 * Used by the WOO assessment controller tests while CaseAccessGuard still
 * exists (case-access-declared-not-guarded, until task 4.1 deletes it and
 * those rows move onto tests/Unit/Access/CaseAccessParityTest).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\IUser;

/**
 * Asks the guard what the question would ask OpenRegister.
 */
final class GuardBackedCaseAccess implements CaseAccessQuestionInterface {

	/**
	 * Constructor.
	 *
	 * @param CaseAccessGuardInterface $guard The guard.
	 */
	public function __construct(
		private readonly CaseAccessGuardInterface $guard,
	) {
	}//end __construct()

	/**
	 * The guard's read.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return bool The answer.
	 */
	public function allowsRead(string $caseId, IUser $user): bool {
		return $this->guard->hasCaseReadAccess(caseId: $caseId, user: $user);
	}//end allowsRead()

	/**
	 * The guard's mutation.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return bool The answer.
	 */
	public function allowsHandle(string $caseId, IUser $user): bool {
		return $this->guard->hasCaseMutationAccess(caseId: $caseId, user: $user);
	}//end allowsHandle()

	/**
	 * The guard's assertion.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The user.
	 *
	 * @return void
	 */
	public function assertAllowsHandle(string $caseId, IUser $user): void {
		$this->guard->assertCaseMutationAccess(caseId: $caseId, user: $user);
	}//end assertAllowsHandle()
}//end class
