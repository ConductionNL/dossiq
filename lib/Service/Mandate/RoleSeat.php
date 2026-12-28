<?php

/**
 * Who holds a role today, and the mandates the role holds.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

/**
 * A role's holders today, primair first, and the ids of its active mandates.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
final class RoleSeat {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $holders    Today's holders, the first one takes the work.
	 * @param array<int, string> $mandateIds The role's active mandates.
	 */
	public function __construct(
		public readonly array $holders,
		public readonly array $mandateIds,
	) {
	}//end __construct()

	/**
	 * Whether an escalation is open under one of the role's mandates with somebody who no longer holds the role.
	 *
	 * @param array<string, mixed> $row The escalation.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function isStale(array $row): bool {
		return (string)($row['status'] ?? '') === 'open'
			&& in_array((string)($row['targetMandateId'] ?? ''), $this->mandateIds, true) === true
			&& in_array((string)($row['targetUserId'] ?? ''), $this->holders, true) === false;
	}//end isStale()

	/**
	 * The escalation pointed at the role's holder, keeping the one it had.
	 *
	 * @param array<string, mixed> $row The escalation.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	public function retarget(array $row): array {
		$row['previousTargetUserId'] = (string)($row['targetUserId'] ?? '');
		$row['targetUserId']         = $this->holders[0];

		return $row;
	}//end retarget()
}//end class
