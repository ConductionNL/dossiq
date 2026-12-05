<?php

/**
 * Contract of CompanyNumberLookup
 *
 * The public surface of CompanyNumberLookup that other components call, so they depend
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

use Throwable;

/**
 * Contract of CompanyNumberLookup.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CompanyNumberLookupInterface {

	/**
	 * The companies with this KvK number: `results`, and a `notice` when the
	 * registry could not be asked.
	 *
	 * @param string $kvkNumber The KvK number typed.
	 *
	 * @return array{results: array<int, array<string, mixed>>, notice?: string}
	 *
	 * @throws Throwable When the register cannot be read.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/brp-register/spec.md#requirement-a-person-or-company-is-looked-up-in-the-live-registry-when-one-is-connected-req-crs-23
	 */
	public function find(string $kvkNumber): array;
}//end interface
