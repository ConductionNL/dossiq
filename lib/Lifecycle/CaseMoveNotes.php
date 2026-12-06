<?php

/**
 * Dossiq case move notes.
 *
 * Carries what a person wrote with a status move from before the save to after
 * it (change case-status-on-the-openregister-edges-lifecycle, task 2.3). The
 * comment arrives as a transition input on the payload, which CaseMoveStamp
 * reads before the save; the status record is written by CaseMoveEffects after
 * the commit, from an event that carries no comment. This holder bridges the
 * two within one request. Nextcloud's container keeps one instance per request,
 * so the stamp and the listener share it.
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

/**
 * The comment of a case move, kept per case until its status record is written.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseMoveNotes {

	/**
	 * Comment per case id.
	 *
	 * @var array<string, string>
	 */
	private array $comments = [];

	/**
	 * Keep the comment of a move a case is about to make; an empty comment clears it.
	 *
	 * @param string $caseId  The case's id
	 * @param string $comment The comment
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function keep(string $caseId, string $comment): void {
		if ($caseId === '') {
			return;
		}

		if ($comment === '') {
			unset($this->comments[$caseId]);
			return;
		}

		$this->comments[$caseId] = $comment;
	}//end keep()

	/**
	 * The kept comment of a case's move, or null; it is handed out once.
	 *
	 * @param string $caseId The case's id
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function take(string $caseId): ?string {
		$comment = ($this->comments[$caseId] ?? null);
		unset($this->comments[$caseId]);

		return $comment;
	}//end take()
}//end class
