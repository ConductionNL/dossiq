<?php

/**
 * Contract of RelatedCaseStarter
 *
 * The public surface of RelatedCaseStarter that other components call, so they depend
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

use RuntimeException;

/**
 * Contract of RelatedCaseStarter.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface RelatedCaseStarterInterface {

	/**
	 * Start a case of another case type from a case and link it as its follow-up.
	 *
	 * @param string $caseId   The case it starts from.
	 * @param string $caseType The new case's case type.
	 * @param string $title    The new case's title; empty takes the source's title.
	 *
	 * @return array<string, mixed> The new case, with `linked` saying whether the link was written.
	 *
	 * @throws RuntimeException `storage_unavailable`, `case_not_found`, `case_type_required`,
	 *                          `case_type_not_found` or `start_failed`.
	 *
	 * @spec openspec/changes/complaints-are-a-case-type/specs/complaint-management/spec.md
	 */
	public function start(string $caseId, string $caseType, string $title = ''): array;
}//end interface
