<?php

/**
 * Dossiq lifecycle support: what the case edge guard found for one move.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Transitions\GuardFailedException;

/**
 * The first refusal of a move, or none, with every guard evaluation the status record keeps.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class EdgeJudgement {

	/**
	 * Constructor.
	 *
	 * @param RefusedException|GuardFailedException|null $refusal         The first refusal, or null when the move may go
	 * @param array<int, array<string, mixed>>           $evaluatedGuards Every guard evaluated, passed or not, in order
	 */
	public function __construct(
		public readonly RefusedException|GuardFailedException|null $refusal,
		public readonly array $evaluatedGuards = [],
	) {
	}//end __construct()
}//end class
