<?php

/**
 * Dossiq DecisionDocumentSending.
 *
 * Sending one beschikking: read it, refuse a send its status does not allow,
 * hand it to a transport, and only when a transport took it store it as sent,
 * start its objection term and put it on the case timeline.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun;
use OCA\Dossiq\Service\DecisionMoves;
use RuntimeException;

/**
 * Sends a beschikking and, only when a transport took it, marks it sent.
 *
 * Moved unchanged out of BeschikkingService (method-decomposition slice 8fp),
 * which delegates `verzend()` here.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DecisionDocumentSending {

	/**
	 * Constructor.
	 *
	 * @param DecisionMoves      $stateMachine  The state-machine guard.
	 * @param DecisionDocumentRepository    $repository    Beschikking persistence.
	 * @param DecisionDocumentDispatch      $dispatch      The transport, and what its outcome puts on the case timeline.
	 * @param DecisionObjectionTerm $objectionTerm The declared days, the term and the clock a send starts.
	 * @param DecisionDocumentSteps $steps The decision-document core's answer to the move (T08).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DecisionMoves $stateMachine,
		private readonly DecisionDocumentRepository $repository,
		private readonly DecisionDocumentDispatch $dispatch,
		private readonly DecisionObjectionTerm $objectionTerm,
		private readonly DecisionDocumentSteps $steps,
	) {
	}//end __construct()

	/**
	 * Send the beschikking to the requester and, only when a transport took it, transition to sent. [T09]
	 *
	 * Creates a BezwaarTrigger with the objection term (Awb 6:7) once the
	 * letter went out. A beschikking no transport took stays where it was: no
	 * status change, no clock, no public line. An internal line says why, and
	 * the refusal carries the transport's sentence (decision 148).
	 *
	 * @param string $decisionId The beschikking UUID.
	 * @param string $actor      The dispatching user's UID.
	 *
	 * @return array<string, mixed> The updated beschikking.
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 * @throws RefusedException When no transport took the beschikking, or the decision-document core refused the move.
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-records-the-day-its-decision-was-sent-req-cap-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function send(string $decisionId, string $actor): array {
		$run = new DecisionDocumentSendRun(decisionId: $decisionId, actor: $actor);
		$this->prepareSending(run: $run);
		$this->dispatch->dispatch(run: $run);

		$this->objectionTerm->compute(run: $run);
		$saved = $this->repository->save(decision: $this->sentDecision(run: $run));
		$this->objectionTerm->start(run: $run);

		$this->stateMachine->logTransition(
			$decisionId,
			$run->current,
			$run->sentStatus,
			['actor' => $actor, 'actorType' => 'employee', 'trigger' => 'manual'],
		);

		$this->dispatch->delivered(run: $run, saved: $saved);

		return $saved;
	}//end send()

	/**
	 * Read the beschikking, refuse a send its status does not allow, ask the core for the sent status, and read the declared term.
	 *
	 * @param DecisionDocumentSendRun $run The send.
	 *
	 * @return void
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 * @throws RefusedException When the decision-document core refuses the move; nothing has gone out then.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	private function prepareSending(DecisionDocumentSendRun $run): void {
		$run->decision = $this->repository->requireBeschikking(decisionId: $run->decisionId);
		$run->current = (string)($run->decision['currentStatus'] ?? '');

		if ($this->stateMachine->allowsMove(decisionId: $run->decisionId, nextStatus: 'sent') === false) {
			throw new RuntimeException('invalid_transition');
		}

		$run->sentStatus = $this->steps->sentStatus(decision: $run->decision, actor: $run->actor);
		$this->objectionTerm->readDeclaredDays(run: $run);
	}//end prepareSending()

	/**
	 * The beschikking as sent: what the transport answered, the day and the term.
	 *
	 * @param DecisionDocumentSendRun $run The send, its term computed.
	 *
	 * @return array<string, mixed> The beschikking to save.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function sentDecision(DecisionDocumentSendRun $run): array {
		$decision = $run->decision;

		// What the transport answered, not a channel we picked: the channel
		// that took it and the message id it gave back.
		$decision['dispatch'] = [
			'notificationChannel' => (string)($run->dispatch['channel'] ?? ''),
			'messageId' => (string)($run->dispatch['messageId'] ?? ''),
			'sentAt' => (string)($run->dispatch['sentAt'] ?? ''),
		];
		$decision['announcementDate'] = $run->announcedOn;
		$decision['objectionTermEndDate'] = $run->term['endDate'];
		$decision['reminderDate'] = $run->term['herinnering'];
		$decision['currentStatus'] = $run->sentStatus;

		return $decision;
	}//end sentDecision()
}//end class
