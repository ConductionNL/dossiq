<?php

/**
 * Dossiq AI audit service.
 *
 * The oversight surface of the AI feature set: recording what a human did with
 * an AI suggestion (accept / reject / modify), recording a conversational
 * assistant exchange, and reading the Algoritmeregister trail back for the
 * oversight page and the CSV export.
 *
 * Split out of {@see \OCA\Dossiq\Service\AiService} so that model
 * orchestration (deciding whether a feature is on, building a prompt, making
 * the one outbound model call) and oversight (what was suggested, what a human
 * did with it, and who can read that back) are separate responsibilities.
 * Storage itself stays in {@see AiAuditLog}; this class is the surface the
 * controllers and assistant services consume.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Ai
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
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Ai;

use OCA\Dossiq\Kernel\Contracts\AiAuditServiceInterface;
use Override;

/**
 * Records and reads the AI oversight audit trail.
 *
 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
 */
class AiAuditService implements AiAuditServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param AiAuditLog $audit The oversight audit trail storage.
	 * @param AiModelIdentity $modelIdentity The configured model identifier.
	 * @param AiOversightDelegationService $oversight Sends the decision to hermiq.
	 *
	 * @return void
	 */
	public function __construct(
		private AiAuditLog $audit,
		private AiModelIdentity $modelIdentity,
		private AiOversightDelegationService $oversight,
	) {
	}//end __construct()

	/**
	 * Record a user action on an AI suggestion (accept, reject, modify, ignore).
	 *
	 * @param array<string, mixed>  $action  The action: `caseId`, `type` (classification, extraction, ...),
	 *                                       `userAction` (accepted, rejected, modified, ignored), `suggestion`
	 *                                       (the original suggestion), `actualValue` (the value actually applied,
	 *                                       null when none), `reason` (why it was rejected or modified, null when
	 *                                       none) and `userId` (the current user).
	 * @param array<string, string> $context Optional `unusedBecause` (with ignored), `prompt`, `model`,
	 *                                       `suggestionId` and `documentId`.
	 *
	 * @return array
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function recordUserAction(array $action, array $context = []): array {
		$entry = [
			'type' => $action['type'],
			'action' => $action['userAction'],
			'caseId' => $action['caseId'],
			'model' => $this->modelOf(context: $context),
			'suggestion' => $action['suggestion'],
			'userAction' => $action['userAction'],
			'actualValue' => ($action['actualValue'] ?? []),
			'reason' => ($action['reason'] ?? ''),
			'userId' => $action['userId'],
			'timestamp' => date('c'),
		];

		return $this->recorded(entry: $this->withContextKeys(entry: $entry, context: $context), context: $context);
	}//end recordUserAction()

	/**
	 * Record the entry locally and hand it to hermiq's AI oversight.
	 *
	 * @param array<string, mixed>  $entry   The audit entry, with its context keys.
	 * @param array<string, string> $context The caller's context.
	 *
	 * @return array
	 */
	private function recorded(array $entry, array $context): array {
		$this->recordAuditEntry(entry: $entry);

		// Hermiq owns AI oversight (EU AI Act Art. 14); this is the moment the
		// human decided, so it goes there too. The local write above STAYS: on an
		// instance without hermiq it is the only copy, and dropping it would make
		// the presence of an oversight trail depend on which apps are installed.
		// Delegation never throws — the handler has already acted and the case has
		// already moved on, so an audit outage must not become a functional one.
		$delegated = $this->oversight->delegate(entry: $this->withSuggestionRef(entry: $entry, context: $context));

		return ['success' => true, 'delegated' => $delegated];
	}//end recorded()

	/**
	 * The model the caller named, else this instance's own model identifier.
	 *
	 * @param array<string, string> $context The caller's context.
	 *
	 * @return string The model identifier.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function modelOf(array $context): string {
		$model = (string)($context['model'] ?? '');
		if ($model === '') {
			$model = $this->modelIdentity->identifier();
		}

		return $model;
	}//end modelOf()

	/**
	 * The entry with the non-empty `unusedBecause`, `prompt` and `documentId` of the context.
	 *
	 * @param array<string, mixed>  $entry   The audit entry.
	 * @param array<string, string> $context The caller's context.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function withContextKeys(array $entry, array $context): array {
		foreach (['unusedBecause', 'prompt', 'documentId'] as $key) {
			if ((string)($context[$key] ?? '') !== '') {
				$entry[$key] = (string)$context[$key];
			}
		}

		return $entry;
	}//end withContextKeys()

	/**
	 * Add the reference the surface gave the suggestion, for hermiq only.
	 *
	 * It makes the hermiq reference stable, so one decision reported twice is
	 * recognisable as one. It stays out of the local entry, whose schema has
	 * no such property.
	 *
	 * @param array<string, mixed>  $entry   The audit entry.
	 * @param array<string, string> $context The caller's context.
	 *
	 * @return array<string, mixed> The entry to delegate.
	 */
	private function withSuggestionRef(array $entry, array $context): array {
		$suggestionId = (string)($context['suggestionId'] ?? '');
		if ($suggestionId !== '') {
			$entry['suggestionRef'] = (string)$entry['type'] . ':' . (string)$entry['caseId'] . ':' . $suggestionId;
		}

		return $entry;
	}//end withSuggestionRef()

	/**
	 * List recorded AI audit entries from OpenRegister, newest first.
	 *
	 * Reads the same audit sink {@see AiAuditLog::record()} writes to. Degrades
	 * gracefully (empty result, warning logged, no throw) when AI audit storage
	 * is not configured or the OpenRegister lookup fails, so a misconfigured
	 * instance never 500s the oversight surface.
	 *
	 * @param array<string, mixed> $filters Optional filters: 'caseId', 'type'.
	 * @param int $limit Page size (clamped to 1-200, default 50).
	 * @param int $offset Paging offset (clamped to >= 0).
	 *
	 * @return array{entries: array<int, array<string, mixed>>, total: int|null, limit: int, offset: int}
	 *
	 * @spec openspec/changes/archive/2026-07-12-ai-oversight-log/tasks.md#1.1
	 */
	#[Override]
	public function listAuditEntries(array $filters = [], int $limit = 50, int $offset = 0): array {
		return $this->audit->list(filters: $filters, limit: $limit, offset: $offset);
	}//end listAuditEntries()

	/**
	 * Record a pre-built audit entry for the conversational case assistant.
	 *
	 * The case-assistant surface lives in `AssistantController` /
	 * `HermiqAssistantClient` — a separate class per the fleet rule that AI
	 * functionality / LLM calls live in Hermiq, not in `AiService`. Those
	 * callers build their own entry and hand it here, so the existing
	 * Algoritmeregister oversight trail
	 * (`listAuditEntries()`/`AiAuditExportController`) covers the
	 * conversational surface too, with no second audit mechanism. This method
	 * carries no LLM logic; it only forwards an already-built entry to the
	 * existing writer.
	 *
	 * @param array $entry The audit entry data — same shape as the other
	 *                     `recordAuditEntry()` call sites (`type`, `action`,
	 *                     `caseId`, `model`, `prompt`, `suggestion`,
	 *                     `confidence`, `userId`, `timestamp`, `responseTimeMs`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
	 */
	public function recordAssistantAuditEntry(array $entry): void {
		$this->recordAuditEntry(entry: $entry);
	}//end recordAssistantAuditEntry()

	/**
	 * Record an AI audit trail entry in OpenRegister.
	 *
	 * @param array $entry The audit entry data
	 *
	 * @return void
	 */
	private function recordAuditEntry(array $entry): void {
		$this->audit->record(entry: $entry);
	}//end recordAuditEntry()
}//end class
