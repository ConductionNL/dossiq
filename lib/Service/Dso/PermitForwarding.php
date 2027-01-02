<?php

/**
 * Dossiq PermitForwarding
 *
 * A case forwarded through the DSO: which case, to which authority, why and by whom.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Dso;

/**
 * A case forwarded through the DSO: which case, to which authority, why and by whom.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 */
final class PermitForwarding {
	/**
	 * Constructor.
	 *
	 * @param string $caseId          The case UUID.
	 * @param string $targetAuthority The receiving competent authority.
	 * @param string $reason          The reason for forwarding.
	 * @param string $userId          The acting user id.
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $targetAuthority,
		public readonly string $reason,
		public readonly string $userId,
	) {
	}//end __construct()
}//end class
