<?php

/**
 * Dossiq status transitions: the parts a caller of a case's status moves takes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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

namespace OCA\Dossiq\Service\Transitions;

/**
 * The status panel, the guarded move and the administrator's free-form move, handed over as one.
 *
 * A caller that offers moves and carries them out (the status controller, the
 * assistant's case tools) needs all three; they arrive together so the caller
 * depends on one thing, the way {@see \OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff}
 * hands over OpenRegister's side.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class CaseStatusMoves {

	/**
	 * Constructor.
	 *
	 * @param CaseStatusPanel $panel    Where the case is, the moves it offers, and its history
	 * @param GuardedMove     $guarded  Carries out a move along the case's edges
	 * @param FreeFormMove    $freeForm An administrator's status change off the edges
	 */
	public function __construct(
		public readonly CaseStatusPanel $panel,
		public readonly GuardedMove $guarded,
		public readonly FreeFormMove $freeForm,
	) {
	}//end __construct()
}//end class
