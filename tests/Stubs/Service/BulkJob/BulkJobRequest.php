<?php

/**
 * What an operator asked a bulk job to do: the action, the selection, the actor and the reason.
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
final readonly class BulkJobRequest {

	/**
	 * Constructor.
	 *
	 * @param BulkJobActionCall $call          The action and its parameters.
	 * @param BulkJobSelection  $selection     The objects it runs on.
	 * @param string            $actorUid      Who is doing it.
	 * @param string|null       $justification The reason they gave.
	 */
	public function __construct(
		public BulkJobActionCall $call,
		public BulkJobSelection $selection,
		public string $actorUid,
		public ?string $justification,
	) {
	}//end __construct()
}//end class
