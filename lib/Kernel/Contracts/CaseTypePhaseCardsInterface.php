<?php

/**
 * Contract of CaseTypePhaseCards
 *
 * The public surface of CaseTypePhaseCards that other components call, so they depend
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
 * Contract of CaseTypePhaseCards.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseTypePhaseCardsInterface {

	/**
	 * How a case of this type is handled: the handling block of the effective case type.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{
	 *     defaultGroup: string,
	 *     teams: array<int, string>,
	 *     defaultHandler: string,
	 *     automaticMessages: array<int, string>,
	 *     intakeScreen: string,
	 *     unreadSwitches: array<int, string>
	 * }|null The block, or null when the case type cannot be found.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function handlingFor(string $caseTypeId): ?array;

	/**
	 * The reusable steps a case type uses, each with a line saying who uses it.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{items: array<int, array{id: string, name: string, summary: string, usage: string, usedByCount: int}>, total: int}|null
	 *         The steps, or null when the register cannot be read.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function reusableStepsFor(string $caseTypeId): ?array;

	/**
	 * The forms of other apps that open a case of this type, each with a line and its state.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{items: array<int, array{id: string, title: string, summary: string, fits: bool, problem: string}>, total: int}|null
	 *         The forms, or null when the case type cannot be found.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function boundFormsFor(string $caseTypeId): ?array;
}//end interface
