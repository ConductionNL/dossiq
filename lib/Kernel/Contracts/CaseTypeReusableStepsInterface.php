<?php

/**
 * Contract of CaseTypeReusableSteps
 *
 * The public surface of CaseTypeReusableSteps that other components call, so they depend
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
 * Contract of CaseTypeReusableSteps.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseTypeReusableStepsInterface {

	/**
	 * The reusable steps a case type uses, each with a line saying who uses it.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{items: array<int, array{id: string, name: string, summary: string, usage: string, usedByCount: int}>, total: int}|null
	 *         The steps, or null when the register cannot be read.
	 *
	 * @spec openspec/changes/case-type-phases-tab-cards/specs/case-types/spec.md
	 */
	public function stepsFor(string $caseTypeId): ?array;
}//end interface
