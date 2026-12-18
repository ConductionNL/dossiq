<?php

/**
 * Dossiq DecisionObjectionTerm.
 *
 * The objection term a sent beschikking starts: the days the case type
 * declares, the end and reminder dates from the day it was sent, and the
 * trigger and the case clock that keep it.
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

use DateTimeImmutable;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;

/**
 * Reads, computes and starts the objection term of a sent beschikking.
 *
 * Part of sending a beschikking, see {@see DecisionDocumentSending} (method-decomposition slice 8fp).
 *
 * @spec openspec/changes/archive/2026-06-13-beschikking-generatie/tasks.md#T09
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DecisionObjectionTerm {

	/**
	 * Constructor.
	 *
	 * @param ObjectionTermDates $termDates The Awb 6:7 bezwaartermijn dates.
	 * @param CaseRemedy         $remedy    The remedy this case's decisions carry, and the clock they start.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectionTermDates $termDates,
		private readonly CaseRemedy $remedy,
	) {
	}//end __construct()

	/**
	 * Read the term the case type declares, before the beschikking is dispatched.
	 *
	 * The term the CASE TYPE declares, when it declares one, read BEFORE
	 * the besluit is dispatched: a read that fails after the letter went
	 * out would leave a sent decision with no stored term. Falling back to
	 * the statutory six weeks keeps every case type that declares nothing
	 * behaving exactly as it did.
	 *
	 * @param DecisionDocumentSendRun $run The send, its beschikking read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function readDeclaredDays(DecisionDocumentSendRun $run): void {
		$run->declaredDays = $this->remedy->termDaysFor(caseId: (string)($run->decision['caseId'] ?? ''));
	}//end readDeclaredDays()

	/**
	 * Set today as the day it was sent, and compute the term that day starts.
	 *
	 * @param DecisionDocumentSendRun $run The send, its beschikking dispatched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function compute(DecisionDocumentSendRun $run): void {
		$run->announcedOn = (new DateTimeImmutable())->format('Y-m-d');
		$run->term = $this->termDates->computeTermijn(
			bekendmaking: $run->announcedOn,
			termDays: $run->declaredDays,
		);
	}//end compute()

	/**
	 * Start the objection term: the clock on the case.
	 *
	 * The remedy term instance is what the CASE answers "is this decision
	 * still open to bezwaar" from, without anybody doing arithmetic against a
	 * date on a document (REQ-DEC-04); its breach archives the decision. The
	 * `bezwaarTrigger` record and its own timer that ran beside it are drained
	 * and removed (one-term-capability task 4.4).
	 *
	 * @param DecisionDocumentSendRun $run The send, its beschikking saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function start(DecisionDocumentSendRun $run): void {
		$caseId = (string)($run->decision['caseId'] ?? '');
		$this->remedy->bindTerm(caseId: $caseId, decisionId: $run->decisionId, sentOn: new DateTimeImmutable($run->announcedOn));
		$this->remedy->recordSent(caseId: $caseId, sentOn: new DateTimeImmutable($run->announcedOn));
	}//end start()
}//end class
