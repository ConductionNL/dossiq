<?php

/**
 * The objects a bulk job runs on: the criteria, and the register and schema they live in.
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
final readonly class BulkJobSelection {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $criteria   Either `{"ids": [...]}` or `{"query": {...}}`.
	 * @param int|null             $registerId The register the selection lives in.
	 * @param int|null             $schemaId   The schema the selection lives in.
	 */
	public function __construct(
		public array $criteria,
		public ?int $registerId,
		public ?int $schemaId,
	) {
	}//end __construct()
}//end class
