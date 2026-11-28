<?php

/**
 * Dossiq QuarantineActs
 *
 * Releases a quarantined message and corrects a junk verdict, each recorded on the log entry.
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

use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Service\Email\Filters\FilterVerdict;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The release and junk corrections of one intake log entry.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) — a release is an accept verdict named
 *  `release`, built through `FilterVerdict::accept()` so the verdict is never
 *  half-built.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class QuarantineActs {

	/**
	 * Constructor.
	 *
	 * @param IntakeEntries              $entries The log entries, the caller and the message of an entry.
	 * @param InboundMailIntakeInterface $intake  The intake path, for a released or corrected message.
	 * @param ITimeFactory               $time    Clock.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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
			verdict: FilterVerdict::accept(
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
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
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
}//end class
