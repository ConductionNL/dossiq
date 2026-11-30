<?php

/**
 * Contract of FindingRecorder
 *
 * The public surface of FindingRecorder that other components call, so they depend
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
 * Contract of FindingRecorder.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface FindingRecorderInterface {

	/**
	 * Record a finding on a case.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $verdict    The key of one of the case type's findingVerdicts.
	 * @param string $motivation Why the worker reached this verdict.
	 * @param string $recordedBy The user who records it.
	 *
	 * @return array<string, mixed> The stored finding.
	 *
	 * @throws \InvalidArgumentException When the verdict is not declared or the motivation is empty.
	 * @throws \RuntimeException When the case cannot be read or the register refuses the write.
	 *
	 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	public function record(string $caseId, string $verdict, string $motivation, string $recordedBy): array;

	/**
	 * The verdicts the case's type offers and the findings the case holds, newest first.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{verdicts: list<array{key: string, label: string}>, findings: list<array<string, mixed>>}
	 *
	 * @throws \RuntimeException When the case cannot be read.
	 *
	 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	public function findingsFor(string $caseId): array;
}//end interface
