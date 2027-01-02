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

namespace OCA\Dossiq\Service\Transitions;

/**
 * What a caller says about a status move besides the case: where it goes, why, by whom and with which result.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class StatusMoveRequest {

	/**
	 * Constructor.
	 *
	 * @param string      $target       The transition id (guarded move) or the target statusType UUID (free-form move).
	 * @param string|null $comment      Optional free-form comment.
	 * @param string|null $userId       Optional explicit user UID; the session's user when null.
	 * @param string|null $resultTypeId The result a move into a final status closes with, or null.
	 */
	public function __construct(
		public readonly string $target,
		public readonly ?string $comment = null,
		public readonly ?string $userId = null,
		public readonly ?string $resultTypeId = null,
	) {
	}//end __construct()
}//end class
