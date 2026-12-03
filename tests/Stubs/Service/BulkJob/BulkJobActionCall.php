<?php

/**
 * The action a bulk job runs: its id and its parameters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

/**
 * Stand-in for OpenRegister's value class of the same name, for a unit suite
 * that runs without OpenRegister.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-bulk-act-is-handed-to-a-job-and-reports-per-row-req-blk-01
 */
final readonly class BulkJobActionCall {

	/**
	 * Constructor.
	 *
	 * @param string               $actionId   The action to run.
	 * @param array<string, mixed> $parameters The action's parameters.
	 */
	public function __construct(
		public string $actionId,
		public array $parameters,
	) {
	}//end __construct()
}//end class
