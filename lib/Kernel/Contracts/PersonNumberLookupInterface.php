<?php

/**
 * Contract of PersonNumberLookup
 *
 * The public surface of PersonNumberLookup that other components call, so they depend
 * on this contract instead of the implementation.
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

use OCP\IUser;
use Throwable;

/**
 * Contract of PersonNumberLookup.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PersonNumberLookupInterface {

	/**
	 * The people with this BSN, or null when the caller may not look citizens up.
	 *
	 * @param IUser  $user The caller.
	 * @param string $bsn  The BSN typed.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-11-28-bsn-exact-lookup/specs/initiator-selection/spec.md#requirement-a-person-is-found-by-bsn-through-a-guarded-recorded-lookup
	 */
	public function find(IUser $user, string $bsn): ?array;

	/**
	 * The people with this BSN, asking the connected registry when the register
	 * knows nobody, with a notice when it could not be asked; null when the
	 * caller may not look citizens up.
	 *
	 * @param IUser  $user The caller.
	 * @param string $bsn  The BSN typed.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}|null
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public function findWithRegistry(IUser $user, string $bsn): ?array;
}//end interface
