<?php

/**
 * Contract of MyComplaints
 *
 * The public surface of MyComplaints that other components call, so they depend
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
 * Contract of MyComplaints.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MyComplaintsInterface {

	/**
	 * The reader's open complaints.
	 *
	 * @param string            $userId The reader.
	 * @param DateTimeImmutable $today  Today, in the reader's time zone.
	 *
	 * @return array<string, mixed> `available`, `open`, `late`, `dueSoon` and `items`.
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
	 */
	public function forReader(string $userId, DateTimeImmutable $today): array;
}//end interface
