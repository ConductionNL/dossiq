<?php

/**
 * Contract of MandatoryAdviceRequests
 *
 * The public surface of MandatoryAdviceRequests that other components call, so they depend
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

use DateTimeImmutable;

/**
 * Contract of MandatoryAdviceRequests.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MandatoryAdviceRequestsInterface {

	/**
	 * Place the mandatory advice requests the case type names on a received case.
	 *
	 * @param string            $caseId     The case UUID.
	 * @param string            $caseTypeId The case type UUID.
	 * @param DateTimeImmutable $today      The day the terms count from.
	 *
	 * @return array<int, string> The advice types placed now; a type already on the case is not placed again.
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	public function placeFor(string $caseId, string $caseTypeId, DateTimeImmutable $today): array;
}//end interface
