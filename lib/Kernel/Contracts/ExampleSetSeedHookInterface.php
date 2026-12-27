<?php

/**
 * Contract of an example-set seed hook
 *
 * The shape OpenRegister's example-set runner calls on a hook a dossiq
 * fragment names in its `seed` block: apply() on every install and refresh,
 * revert() with each record apply() returned. OpenRegister resolves the hook
 * by class name and calls both methods with positional arguments, so the
 * signatures are fixed here whether or not a hook reads every argument.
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

/**
 * Contract of an example-set seed hook.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ExampleSetSeedHookInterface {

	/**
	 * Apply a seed. Called on every install and refresh, so it must be idempotent.
	 *
	 * @param string               $seed    The seed id the fragment names.
	 * @param array<string, mixed> $options The fragment's options for the seed, plus `accounts`
	 *                                      and, when the run has one, `password`.
	 *
	 * @return array<string, mixed> What this call created, for revert(); [] when it created nothing.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function apply(string $seed, array $options): array;

	/**
	 * Revert what one apply() call recorded.
	 *
	 * @param string               $seed   The seed id.
	 * @param array<string, mixed> $record What apply() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function revert(string $seed, array $record): void;
}//end interface
