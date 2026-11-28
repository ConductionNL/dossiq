<?php

/**
 * Dossiq ManualFilingActs
 *
 * Files a message on a case a handler picks, with the reason recorded on the log entry.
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\ManualFiling;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The filing by hand of one intake log entry, and what refuses it.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) — the filing by hand is an accept verdict
 *  named after the dialog, built through `FilterVerdict::accept()` so the verdict
 *  is never half-built.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class ManualFilingActs {

	/**
	 * Constructor.
	 *
	 * @param IntakeEntries              $entries  The log entries, the caller and the message of an entry.
	 * @param InboundMailIntakeInterface $intake   The intake path.
	 * @param ITimeFactory               $time     Clock.
	 * @param CaseReadRefusal            $caseRead Refuses a case the caller may not read.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeEntries $entries,
		private readonly InboundMailIntakeInterface $intake,
		private readonly ITimeFactory $time,
		private readonly CaseReadRefusal $caseRead,
	) {
	}//end __construct()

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
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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

		return $this->caseRead->refusal(caseId: trim($caseId));
	}//end requireFiling()

	/**
	 * File the message on the picked case and record who, why and where it was before.
	 *
	 * @param ManualFiling $filing The message being filed by hand.
	 *
	 * @return JSONResponse What happened.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function fileByHand(ManualFiling $filing): JSONResponse {
		$previous = trim((string)($filing->entry['case'] ?? ''));

		$outcome = $this->intake->fileOnCase(
			message: $this->entries->messageOf(entry: $filing->entry),
			verdict: FilterVerdict::accept(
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
