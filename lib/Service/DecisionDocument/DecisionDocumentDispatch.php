<?php

/**
 * Dossiq DecisionDocumentDispatch.
 *
 * Handing a beschikking to a transport, and what the outcome puts on the
 * case timeline: the public line for one a transport took, the internal line
 * and the refusal for one no transport took.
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
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDelivery;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRecorder;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\Timeline\CaseTimeline;

/**
 * Hands a beschikking to the transport and records the outcome on the case.
 *
 * Part of sending a beschikking, see {@see DecisionDocumentSending} (method-decomposition slice 8fp).
 *
 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DecisionDocumentDispatch {

	/**
	 * The recorder of a send's outcome on the case timeline.
	 *
	 * @var DecisionDocumentSendRecorder
	 */
	private readonly DecisionDocumentSendRecorder $recorder;

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentDelivery $delivery Sends the decision notice through a real transport.
	 * @param CaseTimeline        $timeline The one seam that writes a timeline entry.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DecisionDocumentDelivery $delivery,
		CaseTimeline $timeline,
	) {
		$this->recorder = new DecisionDocumentSendRecorder(timeline: $timeline);
	}//end __construct()

	/**
	 * Hand the beschikking to the transport; refuse when no transport took it.
	 *
	 * @param DecisionDocumentSendRun $run The send, its beschikking read.
	 *
	 * @return void
	 *
	 * @throws RefusedException When no transport took the beschikking.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function dispatch(DecisionDocumentSendRun $run): void {
		$run->dispatch = $this->delivery->deliver(decision: $run->decision, decisionId: $run->decisionId);
		if (($run->dispatch['status'] ?? '') !== RequesterNoticeSender::STATUS_SENT) {
			throw $this->recorder->notSent(run: $run);
		}
	}//end dispatch()

	/**
	 * Put the delivered beschikking on the case timeline, for both readers.
	 *
	 * @param DecisionDocumentSendRun   $run   The send.
	 * @param array<string, mixed> $saved The saved beschikking.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-records-the-day-its-decision-was-sent-req-cap-001
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function delivered(DecisionDocumentSendRun $run, array $saved): void {
		$this->recorder->delivered(run: $run, saved: $saved);
	}//end delivered()
}//end class
