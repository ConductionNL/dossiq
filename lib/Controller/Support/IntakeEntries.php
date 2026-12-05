<?php

/**
 * Dossiq IntakeEntries
 *
 * One intake log entry for an intake worker: found, gated on the intake role, and read as a message.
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

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Service\Email\InboundMessage;
use OCA\Dossiq\Service\Email\InboundMessageRow;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use Throwable;

/**
 * Reads and amends intake log entries for the caller the intake role admits, and
 * refuses a case that caller may not read.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeEntries {

	/**
	 * Constructor.
	 *
	 * @param IntakeLogInterface       $log             The intake log.
	 * @param IntakeRoleGate           $roleGate        Who may run intake, and who the caller is.
	 * @param IUserSession             $userSession     The caller.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization, for the case a handler picks.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeLogInterface $log,
		private readonly IntakeRoleGate $roleGate,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
	) {
	}//end __construct()

	/**
	 * The refusal for a caller who may not run intake, or null.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function refusal(): ?JSONResponse {
		return $this->roleGate->refusal();
	}//end refusal()

	/**
	 * The caller's user id, as the log records who acted.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function callerId(): string {
		return $this->roleGate->callerId();
	}//end callerId()

	/**
	 * Record changes on a log entry.
	 *
	 * @param string               $entryId The entry.
	 * @param array<string, mixed> $changes The changes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function amend(string $entryId, array $changes): void {
		$this->log->amend(entryId: $entryId, changes: $changes);
	}//end amend()

	/**
	 * The entry an intake act works on, or the refusal: the intake role first, then the entry.
	 *
	 * @param string $entryId The entry.
	 *
	 * @return array<string, mixed>|JSONResponse The entry, or the 401, 403 or 404.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireWorkable(string $entryId): array|JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$entry = $this->entryOrNull(entryId: $entryId);
		if ($entry === null) {
			return new JSONResponse(['message' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return $entry;
	}//end requireWorkable()

	/**
	 * One log entry, or null when there is none and when the log cannot answer.
	 *
	 * 🔴 THE TRY/CATCH IS HERE SO EVERY ENDPOINT INHERITS IT. `IntakeLog::find()`
	 * already answers null rather than throwing, but it reaches an object store
	 * this app does not own, and a store that starts throwing must turn into a
	 * readable 404 on the log surface rather than a 500 with a stack trace in it.
	 * One place to catch it is also one place to change when that stops being the
	 * right answer.
	 *
	 * @param string $entryId The entry.
	 *
	 * @return array<string, mixed>|null The entry, or null.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function entryOrNull(string $entryId): ?array {
		try {
			return $this->log->find(entryId: $entryId);
		} catch (Throwable $e) {
			return null;
		}
	}//end entryOrNull()

	/**
	 * Rebuild the message one log entry recorded.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return InboundMessage The message.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function messageOf(array $entry): InboundMessage {
		$message = (new InboundMessageRow())->message(
			row: [
				'accountId' => (int)($entry['accountId'] ?? 0),
				'mailbox' => (string)($entry['mailbox'] ?? ''),
				'uid' => (int)($entry['uid'] ?? 0),
				'messageId' => (string)($entry['mailMessageId'] ?? ''),
				'subject' => (string)($entry['subject'] ?? ''),
				'from' => (string)($entry['sender'] ?? ''),
				'to' => (string)($entry['recipient'] ?? ''),
				'sentAt' => (string)($entry['sentAt'] ?? ''),
			]
		);

		$original = (string)($entry['original'] ?? '');
		if ($original === '') {
			return $message;
		}

		return $message->withSource(source: $original);
	}//end messageOf()

	/**
	 * The four authentication results one log entry recorded.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return array<string, string> The results.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function resultsOf(array $entry): array {
		return [
			'spf' => (string)($entry['spfResult'] ?? ''),
			'dkim' => (string)($entry['dkimResult'] ?? ''),
			'dmarc' => (string)($entry['dmarcResult'] ?? ''),
			'threading' => (string)($entry['threadingResult'] ?? ''),
		];
	}//end resultsOf()

	/**
	 * Refuse a caller who may not read the case.
	 *
	 * @param string $caseId The case, trimmed.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may read it.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function requireCaseReader(string $caseId): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'unauthenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(
				['message' => 'Not authorized', 'case' => $caseId],
				Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end requireCaseReader()
}//end class
