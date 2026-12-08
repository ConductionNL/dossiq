<?php

/**
 * Contract of ReusableProcessStepService
 *
 * The public surface of ReusableProcessStepService that other components call, so they depend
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
 * Contract of ReusableProcessStepService.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ReusableProcessStepServiceInterface {

	/**
	 * The reusable steps one case type uses.
	 *
	 * @param string $caseTypeId The case type's id.
	 *
	 * @return array<int, array<string, mixed>>|null The steps, or null when unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	public function stepsOf(string $caseTypeId): ?array;

	/**
	 * The case types using each of several reusable steps, read in one pass.
	 *
	 * @param array<int, string> $stepIds The steps' ids.
	 *
	 * @return array<string, array<int, string>>|null The titles of the case
	 *         types using each step, by step id, or null when unreachable.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function usersOfSteps(array $stepIds): ?array;

	/**
	 * Remove a reusable step, unless a case type still uses it.
	 *
	 * @param string $stepId The step's id.
	 *
	 * @return array{ok: bool, reason: string, usedBy: string} What happened, and
	 *         which case type stopped it when it did not.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	public function delete(string $stepId): array;

	/**
	 * Save one step of a case type as a reusable step, and point the case type at it.
	 *
	 * @param string               $caseTypeId The case type the step comes from.
	 * @param array<string, mixed> $step       The step: name, description, leadTimeDays, assigneeRole.
	 *
	 * @return array{ok: bool, reason: string, id: string} What happened, and the new step's id.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	public function saveAsReusable(string $caseTypeId, array $step): array;

	/**
	 * The case types that use one reusable step.
	 *
	 * @param string $stepId The step's id.
	 *
	 * @return array<int, array{id: string, title: string}>|null The case types,
	 *                                                           or null when unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/template-library/spec.md
	 */
	public function usedBy(string $stepId): ?array;
}//end interface
