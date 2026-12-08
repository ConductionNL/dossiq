<?php

/**
 * The steps of a stored decision on the decision-document lifecycle: approval with its grant record, and sending.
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
			definition: $this->kinds->definitionFor(decision: $decision),
			document: $decision + ['remedyClause' => ($decision['legalRemediesClause'] ?? null)],
			to: 'approved',
			actor: $approvedBy,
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
		if ($this->moves->allowsMove(decisionId: $run->decisionId, nextStatus: 'sent') === false) {
			throw new RuntimeException('invalid_transition');
		}

		$changes = $this->lifecycle->transition(
			definition: $this->kinds->definitionFor(decision: $run->decision),
			document: $run->decision,
			to: 'sent',
			actor: $run->actor,
		);
		$run->sentStatus = (string)$changes['currentStatus'];
	}//end prepareSend()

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
