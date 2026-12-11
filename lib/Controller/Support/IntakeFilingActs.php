<?php

/**
 * Dossiq IntakeFilingActs
 *
 * Files a message by hand: a release from quarantine, a junk correction, or onto a case a handler picks.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\ManualFiling;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Service\Email\Filters\FilterOutcome;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The acts that put an intake log entry's message somewhere by hand, each recorded on the entry.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeFilingActs {

	/**
	 * Constructor.
	 *
	 * @param IntakeEntries              $entries The log entries, the caller and the message of an entry.
	 * @param InboundMailIntakeInterface $intake  The intake path, for a released, corrected or filed message.
	 * @param ITimeFactory               $time    Clock.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeEntries $entries,
		private readonly InboundMailIntakeInterface $intake,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Release a quarantined message onto its case; anything else is a 400.
	 *
	 * @param string               $entryId The log entry.
	 * @param array<string, mixed> $entry   The entry.
	 *
	 * @return JSONResponse `{released, outcome}`, or 400 when the message is not in quarantine.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function release(string $entryId, array $entry): JSONResponse {
		if ((string)($entry['outcome'] ?? '') !== IntakeLogInterface::OUTCOME_QUARANTINED) {
			return new JSONResponse(['message' => 'not_quarantined'], Http::STATUS_BAD_REQUEST);
		}

		$outcome = $this->fileReleased(entry: $entry);
		$this->markReleased(entryId: $entryId);

		return new JSONResponse(['released' => true, 'outcome' => $outcome]);
	}//end release()

	/**
	 * File a quarantined message on its case, accepted by hand.
	 *
	 * @param array<string, mixed> $entry The quarantined intake log entry.
	 *
	 * @return string The outcome the intake answered.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function fileReleased(array $entry): string {
		return $this->intake->fileOnCase(
			message: $this->entries->messageOf(entry: $entry),
			verdict: new FilterVerdict(
				outcome: FilterOutcome::ACCEPT,
				filterName: 'release',
				reason: 'Released by hand after a failing sender-authentication verdict.'
			),
			results: $this->entries->resultsOf(entry: $entry),
			caseId: (string)($entry['case'] ?? '')
		);
	}//end fileReleased()

	/**
	 * Record on the intake log entry that it was released, by whom and when.
	 *
	 * @param string $entryId The intake log entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function markReleased(string $entryId): void {
		$this->entries->amend(
			entryId: $entryId,
			changes: [
				'outcome' => IntakeLogInterface::OUTCOME_RELEASED,
				'releasedBy' => $this->entries->callerId(),
				'releasedAt' => $this->time->getDateTime()->format(DATE_ATOM),
			]
		);
	}//end markReleased()

	/**
	 * Correct a message to junk: it goes to quarantine, with who corrected it.
	 *
	 * @param string $entryId The log entry.
	 *
	 * @return JSONResponse `{junk: true}`.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function markJunk(string $entryId): JSONResponse {
		$this->entries->amend(
			entryId: $entryId,
			changes: [
				'outcome' => IntakeLogInterface::OUTCOME_QUARANTINED,
				'junkRule' => 'corrected-by-' . $this->entries->callerId(),
				'reason' => 'Marked as junk by hand.',
			]
		);

		return new JSONResponse(['junk' => true]);
	}//end markJunk()

	/**
	 * Correct a message to not junk: it goes back through the pipeline.
	 *
	 * @param string               $entryId The log entry.
	 * @param array<string, mixed> $entry   The entry.
	 *
	 * @return JSONResponse `{junk: false, outcome}`.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function markNotJunk(string $entryId, array $entry): JSONResponse {
		$outcome = $this->intake->process(message: $this->entries->messageOf(entry: $entry));
		$this->entries->amend(
			entryId: $entryId,
			changes: [
				'junkRule' => '',
				'reason' => 'Marked as not junk by ' . $this->entries->callerId() . ' and sent back through the pipeline.',
			]
		);

		return new JSONResponse(['junk' => false, 'outcome' => $outcome]);
	}//end markNotJunk()

	/**
	 * Refuse a filing by hand the caller may not make, or that says too little.
	 *
	 * The intake role first; then a case and a reason; then whether THIS
	 * caller may see THIS case.
	 *
	 * @param string $caseId The case the handler picked.
	 * @param string $reason Why they overrode the match.
	 *
	 * @return JSONResponse|null A refusal, or null when the filing may go ahead.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireFiling(string $caseId, string $reason): ?JSONResponse {
		$refusal = $this->entries->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		if (trim($caseId) === '') {
			return new JSONResponse(['message' => 'case_required'], Http::STATUS_BAD_REQUEST);
		}

		if (trim($reason) === '') {
			// The reason is REQUIRED, and that is a policy rather than
			// validation theatre. This act overrides a decision the matcher
			// made, and an override nobody accounted for is an audit finding
			// waiting to happen.
			return new JSONResponse(['message' => 'reason_required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->entries->requireCaseReader(caseId: trim($caseId));
	}//end requireFiling()

	/**
	 * File the message on the picked case and record who, why and where it was before.
	 *
	 * @param ManualFiling $filing The message being filed by hand.
	 *
	 * @return JSONResponse What happened.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function fileByHand(ManualFiling $filing): JSONResponse {
		$previous = trim((string)($filing->entry['case'] ?? ''));

		$outcome = $this->intake->fileOnCase(
			message: $this->entries->messageOf(entry: $filing->entry),
			verdict: new FilterVerdict(
				outcome: FilterOutcome::ACCEPT,
				filterName: 'file-on-case',
				reason: $filing->reason
			),
			results: $this->entries->resultsOf(entry: $filing->entry),
			caseId: $filing->caseId
		);

		$this->recordFiledByHand(filing: $filing, previous: $previous);

		return new JSONResponse(
			[
				'filed' => true,
				'case' => $filing->caseId,
				'previousCase' => $previous,
				'outcome' => $outcome,
			]
		);
	}//end fileByHand()

	/**
	 * Record on the log entry who filed it by hand, when, why, and where it was before.
	 *
	 * @param ManualFiling $filing   The message filed by hand.
	 * @param string       $previous The case it was on before, or ''.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function recordFiledByHand(ManualFiling $filing, string $previous): void {
		$this->entries->amend(
			entryId: $filing->entryId,
			changes: [
				'outcome' => IntakeLogInterface::OUTCOME_CASE,
				'case' => $filing->caseId,
				'reason' => $filing->reason,
				'filedBy' => $this->entries->callerId(),
				'filedAt' => $this->time->getDateTime()->format(DATE_ATOM),
				'previousCase' => $previous,
			]
		);
	}//end recordFiledByHand()
}//end class
