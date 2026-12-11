<?php

/**
 * Dossiq handoff of a case move to OpenRegister.
 *
 * What the status-transition engine needs to have OpenRegister perform a move
 * and hear back what its listener recorded: OpenRegister's moves on the case's
 * edges (and off them), the notes the move travels in to the listener, and
 * the label text its status record carries
 * (change case-status-on-the-openregister-edges-lifecycle, 4.2).
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Service\Transitions\TransitionLabel;

/**
 * OpenRegister's case moves, with the notes a move carries to its listener.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class OpenRegisterMoveHandoff {

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterCaseMovesInterface $moves  OpenRegister's moves on the case's edges, and off them
	 * @param CaseMoveNotes                  $notes  Carries a move to the listener that records it, and the record back
	 * @param TransitionLabel                $labels A transition's label as text, for the record
	 */
	public function __construct(
		public readonly OpenRegisterCaseMovesInterface $moves,
		public readonly CaseMoveNotes $notes,
		public readonly TransitionLabel $labels = new TransitionLabel(),
	) {
	}//end __construct()
}//end class
