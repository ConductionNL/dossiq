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
 * What a case move carries from the one who asked it to the one who records it.
 *
 * The comment, and for a move dossiq's engine asked, the move as its status
 * record says it (label, guards evaluated, via); after the record is written,
 * the record and the dispatched actions go back the other way, because a
 * listener cannot change the transition engine's answer. One instance per
 * request, so the engine and the listener share it.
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
	 * The engine's move per case id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $moves = [];

	/**
	 * The written-back record and dispatched actions per case id.
	 *
	 * @var array<string, array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}>
	 */
	private array $outcomes = [];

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

	/**
	 * Keep the move as its status record should say it, before the engine asks OpenRegister.
	 *
	 * @param string               $caseId The case's id
	 * @param array<string, mixed> $move   The move as the record holds it
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function keepMove(string $caseId, array $move): void {
		if ($caseId !== '') {
			$this->moves[$caseId] = $move;
		}
	}//end keepMove()

	/**
	 * The kept move of a case, or null; it is handed out once.
	 *
	 * @param string $caseId The case's id
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function takeMove(string $caseId): ?array {
		$move = ($this->moves[$caseId] ?? null);
		unset($this->moves[$caseId]);

		return $move;
	}//end takeMove()

	/**
	 * Keep what the record of a committed move became, for the engine's answer.
	 *
	 * @param string                                                              $caseId  The case's id
	 * @param array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} $outcome The record and the dispatched actions
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function keepOutcome(string $caseId, array $outcome): void {
		if ($caseId !== '') {
			$this->outcomes[$caseId] = $outcome;
		}
	}//end keepOutcome()

	/**
	 * The kept outcome of a case's move, or null when no record was written; handed out once.
	 *
	 * @param string $caseId The case's id
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}|null
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function takeOutcome(string $caseId): ?array {
		$outcome = ($this->outcomes[$caseId] ?? null);
		unset($this->outcomes[$caseId]);

		return $outcome;
	}//end takeOutcome()
}//end class
