<?php

/**
 * Contract of CaseAccessQuestion
 *
 * The public surface of CaseAccessQuestion that other components call, so they
 * depend on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;

/**
 * Contract of CaseAccessQuestion: what a user may do to a case, as OpenRegister answers it.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseAccessQuestionInterface {

	/**
	 * The declared verb a gesture on a case asks for: the case's assignee (and administrators).
	 *
	 * Declared on the case schema in `lib/Settings/register.d/99-case-handle-and-posture.json`.
	 * A rights-matrix `update` does not carry it (Ruben, 5 December 2026, option b).
	 *
	 * @var string
	 */
	public const HANDLE = 'handle';

	/**
	 * Whether the user may read the case, as the case schema's `read` rules decide it.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer (fail closed).
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function allowsRead(string $caseId, IUser $user): bool;

	/**
	 * Whether the user may act on the case, as the declared `handle` verb decides it.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer (fail closed).
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function allowsHandle(string $caseId, IUser $user): bool;

	/**
	 * Whether the user with this uid may act on the case; for callers that hold a uid, not a user.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $userId The uid asked about.
	 *
	 * @return bool False also when OpenRegister cannot answer (fail closed).
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function allowsUserToHandle(string $caseId, string $userId): bool;

	/**
	 * Refuse unless the user may act on the case.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser  $user   The user asked about.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the user may not act on the case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-case-access-declared-not-guarded/tasks.md
	 */
	public function assertAllowsHandle(string $caseId, IUser $user): void;
}//end interface
