<?php

/**
 * Dossiq BeschikkingSending.
 *
 * Sending one beschikking: read it, refuse a send its status does not allow,
 * hand it to a transport, and only when a transport took it store it as sent,
 * start its objection term and put it on the case timeline.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Beschikking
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Beschikking;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\StateMachineService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use RuntimeException;

/**
 * Sends a beschikking and, only when a transport took it, marks it sent.
 *
 * Moved unchanged out of BeschikkingService (method-decomposition slice 8fp),
 * which delegates `verzend()` here.
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class BeschikkingSending {

	/**
	 * The recorder of a send's outcome, see {@see sendRecorder()}.
	 *
	 * @var BeschikkingSendRecorder|null
	 */
	private ?BeschikkingSendRecorder $sendRecorder = null;

	/**
	 * Constructor.
	 *
	 * @param StateMachineService     $stateMachine     The state-machine guard.
	 * @param BeschikkingRepository   $repository       Beschikking persistence.
	 * @param BeschikkingDelivery     $delivery         Sends the decision notice through a real transport.
	 * @param BezwaarTermijnScheduler $bezwaarScheduler Awb 6:7 bezwaartermijn scheduling.
	 * @param CaseRemedy              $remedy           The remedy this case's decisions carry, and the clock they start.
	 * @param CaseTimeline            $timeline         The one seam that writes a timeline entry.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly StateMachineService $stateMachine,
		private readonly BeschikkingRepository $repository,
		private readonly BeschikkingDelivery $delivery,
		private readonly BezwaarTermijnScheduler $bezwaarScheduler,
		private readonly CaseRemedy $remedy,
		private readonly CaseTimeline $timeline,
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
	 * @throws RefusedException When no transport took the beschikking.
	 *
	 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-records-the-day-its-decision-was-sent-req-cap-001
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function send(string $decisionId, string $actor): array {
		$run = new BeschikkingSendRun(decisionId: $decisionId, actor: $actor);
		$this->prepareSending(run: $run);
		$this->dispatch(run: $run);

		$saved = $this->markSent(run: $run);
		$this->startObjectionTerm(run: $run);

		$this->stateMachine->logTransition(
			$decisionId,
			$run->current,
			'sent',
			['actor' => $actor, 'actorType' => 'employee', 'trigger' => 'manual'],
		);

		$this->sendRecorder()->delivered(run: $run, saved: $saved);

		return $saved;
	}//end send()

	/**
	 * Read the beschikking, refuse a send its status does not allow, and read the declared term.
	 *
	 * @param BeschikkingSendRun $run The send.
	 *
	 * @return void
	 *
	 * @throws RuntimeException On a missing beschikking or invalid transition.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function prepareSending(BeschikkingSendRun $run): void {
		$run->decision = $this->repository->requireBeschikking(decisionId: $run->decisionId);
		$run->current = (string)($run->decision['currentStatus'] ?? '');

		if ($this->stateMachine->validateTransition($run->current, 'sent') === false) {
			throw new RuntimeException('invalid_transition');
		}

		// The term the CASE TYPE declares, when it declares one, read BEFORE
		// the besluit is dispatched: a read that fails after the letter went
		// out would leave a sent decision with no stored term. Falling back to
		// the scheduler's six weeks keeps every case type that declares nothing
		// behaving exactly as it did.
		$run->declaredDays = $this->remedy->termDaysFor(caseId: (string)($run->decision['caseId'] ?? ''));
	}//end prepareSending()

	/**
	 * Hand the beschikking to the transport; refuse when no transport took it.
	 *
	 * @param BeschikkingSendRun $run The send, its beschikking read.
	 *
	 * @return void
	 *
	 * @throws RefusedException When no transport took the beschikking.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function dispatch(BeschikkingSendRun $run): void {
		$run->dispatch = $this->delivery->deliver(decision: $run->decision, decisionId: $run->decisionId);
		if (($run->dispatch['status'] ?? '') !== RequesterNoticeSender::STATUS_SENT) {
			throw $this->sendRecorder()->notSent(run: $run);
		}
	}//end dispatch()

	/**
	 * Store the beschikking as sent today, with the objection term that day starts.
	 *
	 * @param BeschikkingSendRun $run The send, its beschikking dispatched.
	 *
	 * @return array<string, mixed> The saved beschikking.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function markSent(BeschikkingSendRun $run): array {
		$run->announcedOn = (new DateTimeImmutable())->format('Y-m-d');
		$run->term = $this->bezwaarScheduler->computeTermijn(
			bekendmaking: $run->announcedOn,
			termDays: $run->declaredDays,
		);

		return $this->repository->save(decision: $this->sentDecision(run: $run));
	}//end markSent()

	/**
	 * The beschikking as sent: what the transport answered, the day and the term.
	 *
	 * @param BeschikkingSendRun $run The send, its term computed.
	 *
	 * @return array<string, mixed> The beschikking to save.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function sentDecision(BeschikkingSendRun $run): array {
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
		$decision['currentStatus'] = 'sent';

		return $decision;
	}//end sentDecision()

	/**
	 * Start the objection term: the trigger that fires the reminder, and the clock on the case.
	 *
	 * The trigger is the scheduling record that fires a reminder; the term
	 * instance is what the CASE answers "is this decision still open to
	 * bezwaar" from, without anybody doing arithmetic against a date on a
	 * document (REQ-DEC-04).
	 *
	 * @param BeschikkingSendRun $run The send, its beschikking saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function startObjectionTerm(BeschikkingSendRun $run): void {
		$this->bezwaarScheduler->createBezwaarTrigger(
			decisionId: $run->decisionId,
			bekendmaking: $run->announcedOn,
			endDate: $run->term['endDate'],
			herinnering: $run->term['herinnering'],
		);

		$caseId = (string)($run->decision['caseId'] ?? '');
		$this->remedy->bindTerm(caseId: $caseId, decisionId: $run->decisionId, sentOn: new DateTimeImmutable($run->announcedOn));
		$this->remedy->recordSent(caseId: $caseId, sentOn: new DateTimeImmutable($run->announcedOn));
	}//end startObjectionTerm()

	/**
	 * The recorder of a send's outcome on the case timeline, built on first use.
	 *
	 * @return BeschikkingSendRecorder
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function sendRecorder(): BeschikkingSendRecorder {
		$this->sendRecorder ??= new BeschikkingSendRecorder(timeline: $this->timeline);

		return $this->sendRecorder;
	}//end sendRecorder()
}//end class
