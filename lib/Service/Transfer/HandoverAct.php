<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transfer;

/**
 * What a case handover to another team says: the receiving team, why, who hands it on and whether it is a doorzending.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-case-is-handed-to-another-team-as-a-recorded-act-req-hand-01
 */
final class HandoverAct {
	/**
	 * Constructor.
	 *
	 * @param string $targetTeam  The receiving team's Nextcloud group id.
	 * @param string $reason      Why the case is moving.
	 * @param string $initiatedBy Who handed it on.
	 * @param bool   $doorzending Whether this is a doorzending under Awb 2:3.
	 */
	public function __construct(
		public readonly string $targetTeam,
		public readonly string $reason,
		public readonly string $initiatedBy,
		public readonly bool $doorzending,
	) {
	}//end __construct()
}//end class
