<?php

/**
 * Contract of DossierRegister
 *
 * The public surface of DossierRegister that other components call, so they depend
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

/**
 * Contract of DossierRegister.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DossierRegisterInterface {

	/**
	 * The object service and the register, or an exception.
	 *
	 * @return array{0: object, 1: string} The service and the register.
	 *
	 * @throws \RuntimeException When OpenRegister is absent or unconfigured.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function context(): array;

	/**
	 * A configured schema, or an exception naming the key.
	 *
	 * @param string $key The configuration key.
	 *
	 * @return string The schema id or slug.
	 *
	 * @throws \RuntimeException When the key is unset.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function schema(string $key): string;

	/**
	 * The stored case, or a refusal saying what was not done.
	 *
	 * A read that fails is indeterminate; a case that is not there is unprocessable.
	 *
	 * @param string $caseId   The case uuid.
	 * @param string $rule     The rule both refusals carry.
	 * @param string $sentence The sentence both refusals carry.
	 *
	 * @return array<string, mixed> The stored case.
	 *
	 * @throws \OCA\Dossiq\Exception\RefusedException When it cannot be read.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function requireCase(string $caseId, string $rule, string $sentence): array;

	/**
	 * Save a case's payload over the stored case.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $payload The case without its identity fields.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the register is not configured or the save fails.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function saveCase(string $caseId, array $payload): void;
}//end interface
