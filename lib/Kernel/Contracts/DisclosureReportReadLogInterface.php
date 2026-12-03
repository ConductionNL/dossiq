<?php

/**
 * Contract of DisclosureReportReadLog
 *
 * The public surface of DisclosureReportReadLog that other components call, so they depend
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

use OCA\Dossiq\Exception\RefusedException;

/**
 * Contract of DisclosureReportReadLog.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DisclosureReportReadLogInterface {

	/**
	 * Record a throughput read on every case it covered that still exists.
	 *
	 * @param string $readerId The user who read.
	 * @param array<string, string> $scope What was read: `case`, or `from` and `to`.
	 * @param list<string> $caseIds The Woo cases whose assessments the answer counted.
	 *
	 * @return array{written: int, gone: list<string>} The entries written, and the cases that are gone.
	 *
	 * @throws RefusedException When an entry cannot be written.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	public function recordThroughputRead(string $readerId, array $scope, array $caseIds): array;
}//end interface
