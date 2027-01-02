<?php

/**
 * The steps of a stored decision on the decision-document lifecycle: approval with its grant record, signing, sending and archiving.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Exception\InvalidTransitionException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionMoves;
use RuntimeException;

/**
 * The steps of a stored decision, on the core.
 *
 * The kind comes from the decision's case type ({@see MandaatVerifier::definitionFor()}),
 * the check and the status from {@see DecisionDocumentLifecycle::transition()}.
 * What it writes back is the decision's own record of the grant:
 * `mandateGranted` with decidiq's allocation, the act, the approver and the moment.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
 */
class DecisionDocumentSteps {

	/**
	 * The actor of the system's own moves, as the state-machine log has always named it.
	 *
	 * @var string
	 */
	public const SYSTEM = 'systeem';

	/**
	 * Constructor.
	 *
	 * @param MandaatVerifier           $kinds     Reads the decision's kind and acts from its case type.
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document lifecycle.
	 * @param DecisionMoves             $moves     The declared lifecycle's guard and the state-machine log.
	 */
	public function __construct(
		private readonly MandaatVerifier $kinds,
		private readonly DecisionDocumentLifecycle $lifecycle,
		private readonly DecisionMoves $moves,
	) {
	}//end __construct()

	/**
	 * The decision, approved by the actor: its stored status and its grant record.
	 *
	 * The decision's `legalRemediesClause` is its remedy clause, so a kind that
	 * requires one is checked against it. Nothing is saved here.
	 *
	 * @param array<string, mixed> $decision   The stored decision.
	 * @param string               $approvedBy The approver's Nextcloud UID.
	 *
	 * @return array<string, mixed> The decision to save.
	 *
	 * @throws RefusedException 409 for a move the core does not allow or an act the case type does not name;
	 *                          422 when invalid; 403 when the approver does not hold the act; 503 when the
	 *                          case type or decidiq could not be asked.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function approve(array $decision, string $approvedBy): array {
		$changes = $this->lifecycle->transition(
			to: 'approved',
			move: new DecisionDocumentMove(
				definition: $this->kinds->definitionFor(decision: $decision),
				document: $decision + ['remedyClause' => ($decision['legalRemediesClause'] ?? null)],
				actor: $approvedBy,
				moment: new DateTimeImmutable(),
			),
		);

		$decision['mandateGranted'] = [
			'mandateSchemeId' => (string)($changes['approvedUnder'] ?? ''),
			'mandateLevel' => (string)($changes['approvedAct'] ?? ''),
			'approvedBy' => $approvedBy,
			'approvedDate' => (string)$changes['approvedAt'],
		];
		$decision['currentStatus'] = (string)$changes['currentStatus'];

		return $decision;
	}//end approve()

	/**
	 * Refuse a send the declared lifecycle or the core does not allow, and keep the status the core names for `sent`.
	 *
	 * Asked before the letter is dispatched, so a refusal leaves nothing sent.
	 * When the letter went out is the transport's answer (`dispatch.sentAt`),
	 * not this moment.
	 *
	 * @param DecisionDocumentSendRun $run The send, with the stored decision read.
	 *
	 * @return void
	 *
	 * @throws RuntimeException invalid_transition when the declared lifecycle does not allow the move.
	 * @throws RefusedException 409 for a move the core does not allow or an incomplete kind; 503 when the case
	 *                          type could not be read.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function prepareSend(DecisionDocumentSendRun $run): void {
		$run->sentStatus = $this->guardedStatus(decisionId: $run->decisionId, decision: $run->decision, to: 'sent', actor: $run->actor);
	}//end prepareSend()

	/**
	 * Refuse an archiving the declared lifecycle or the core does not allow, and answer the status the core names.
	 *
	 * Asked before the decision is handed to the archive, so a refusal leaves
	 * nothing ingested. A decision whose receipt was confirmed moves on as a
	 * sent one (the kind's status alias).
	 *
	 * @param string               $decisionId The decision's id.
	 * @param array<string, mixed> $decision   The stored decision.
	 *
	 * @return string The status to store once it is archived.
	 *
	 * @throws RuntimeException invalid_transition when the declared lifecycle does not allow the move.
	 * @throws RefusedException 409 for a move the core does not allow or an incomplete kind; 503 when the case
	 *                          type could not be read.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function prepareArchive(string $decisionId, array $decision): string {
		return $this->guardedStatus(decisionId: $decisionId, decision: $decision, to: 'archived', actor: self::SYSTEM);
	}//end prepareArchive()

	/**
	 * Log the archiving in the state-machine log, as the system's own move.
	 *
	 * @param string $decisionId The decision's id.
	 * @param string $from       The status it was in.
	 * @param string $stored     The status it is stored under now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function logArchived(string $decisionId, string $from, string $stored): void {
		$this->moves->logTransition($decisionId, $from, $stored, ['actor' => self::SYSTEM, 'actorType' => self::SYSTEM, 'trigger' => 'automatic']);
	}//end logArchived()

	/**
	 * The status the core names for a concluded signature, or null when the move is refused.
	 *
	 * Asked once filinq concluded the request, with the signature on the
	 * decision: the core refuses `signed` without one. A refusal is an
	 * answer here, not an error, so the caller can record the request as
	 * not concluded instead of losing the conclusion.
	 *
	 * @param string               $decisionId The decision's id.
	 * @param array<string, mixed> $decision   The decision, its signature written.
	 * @param string               $signatory  Who signed.
	 *
	 * @return string|null The status to store, or null when the declared lifecycle or the core refuses.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/specs/decision-document/spec.md
	 */
	public function signedStatus(string $decisionId, array $decision, string $signatory): ?string {
		try {
			return $this->guardedStatus(decisionId: $decisionId, decision: $decision, to: 'signed', actor: $signatory);
		} catch (RuntimeException) {
			return null;
		}
	}//end signedStatus()

	/**
	 * Log a move in the state-machine log.
	 *
	 * @param string               $decisionId The decision's id.
	 * @param string               $from       The status it was in.
	 * @param string               $stored     The status it is stored under now.
	 * @param array<string, mixed> $metadata   Who moved it, how, and the evidence.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function logMove(string $decisionId, string $from, string $stored, array $metadata): void {
		$this->moves->logTransition($decisionId, $from, $stored, $metadata);
	}//end logMove()

	/**
	 * The status the core names for a move the declared lifecycle allows.
	 *
	 * @param string               $decisionId The decision's id.
	 * @param array<string, mixed> $decision   The stored decision.
	 * @param string               $to         The generic status to move to.
	 * @param string               $actor      The acting user.
	 *
	 * @return string The status to store.
	 *
	 * @throws RuntimeException invalid_transition when the declared lifecycle does not allow the move.
	 * @throws RefusedException When the core refuses the move or the kind could not be read.
	 */
	private function guardedStatus(string $decisionId, array $decision, string $to, string $actor): string {
		if ($this->moves->allowsMove(decisionId: $decisionId, nextStatus: $to) === false) {
			throw new InvalidTransitionException(allowedNext: $this->moves->allowedNext(decisionId: $decisionId));
		}

		$changes = $this->lifecycle->transition(
			to: $to,
			move: new DecisionDocumentMove(
				definition: $this->kinds->definitionFor(decision: $decision),
				document: $decision,
				actor: $actor,
				moment: new DateTimeImmutable(),
			),
		);

		return (string)$changes['currentStatus'];
	}//end guardedStatus()

	/**
	 * Log the send in the state-machine log.
	 *
	 * @param DecisionDocumentSendRun $run The send, stored as sent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function logSent(DecisionDocumentSendRun $run): void {
		$this->moves->logTransition(
			$run->decisionId,
			$run->current,
			$run->sentStatus,
			['actor' => $run->actor, 'actorType' => 'employee', 'trigger' => 'manual'],
		);
	}//end logSent()
}//end class
