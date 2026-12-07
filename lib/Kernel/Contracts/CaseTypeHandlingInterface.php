<?php

/**
 * Contract of CaseTypeHandling
 *
 * The public surface of CaseTypeHandling that other components call, so they depend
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
 * Contract of CaseTypeHandling.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseTypeHandlingInterface {

	/**
	 * The declared handling block of a case type, with the legacy fallbacks applied.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return array{
	 *     defaultGroup: string,
	 *     teams: array<int, string>,
	 *     defaultHandler: string,
	 *     automaticMessages: array<int, string>,
	 *     intakeScreen: string,
	 *     teamHandlesUnclaimed: bool
	 * }
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function block(array $caseType): array;

	/**
	 * The group a new case of this type goes to.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return string The group id, or '' when the type names none.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function defaultGroup(array $caseType): string;
}//end interface
