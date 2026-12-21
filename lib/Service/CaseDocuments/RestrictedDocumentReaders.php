<?php

/**
 * Dossiq restricted document readers: the derived fields OpenRegister's own read rule tests
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\RestrictedDocumentReadersInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use Throwable;
use Override;

/**
 * Keeps `restricted`, `accessUsers`, `accessGroups` and `accessHandlers` in step with a document's exception, and writes them, with
 * the exception itself, as the background service account: no staff group may write those fields.
 *
 * `accessUsers` holds the exception's people plus the handler (`assignee`) of every case the document is on, so the
 * handler OpenRegister admits is the same one dossiq's own rule admits; a handler change refreshes it.
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
 */
class RestrictedDocumentReaders implements RestrictedDocumentReadersInterface {

	/**
	 * Constructor.
	 *
	 * @param DocumentCaseIds          $caseIds        The cases of a document and the documents of a case.
	 * @param DocumentRecordStore      $store          Reads cases and records, saves records.
	 * @param BackgroundServiceAccount $serviceAccount The only account that writes the protected fields.
	 * @param FileRestrictionMirror    $files          Restricts a copy's file in OpenRegister.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentCaseIds $caseIds,
		private readonly DocumentRecordStore $store,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly FileRestrictionMirror $files,
	) {
	}//end __construct()

	/**
	 * The record with its derived reader fields for the exception it carries.
	 *
	 * @param array<string, mixed> $record The record, with `id` and maybe `accessException`.
	 *
	 * @return array<string, mixed> The record with `restricted`, `accessUsers`, `accessGroups` and `accessHandlers`.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
	 */
	public function withReaders(array $record): array {
		$exception = (new AccessExceptionValue())->exceptionOf(record: $record);
		if ($exception === null) {
			return [...$record, 'restricted' => false, 'accessUsers' => [], 'accessGroups' => [], 'accessHandlers' => []];
		}

		$handlers = $this->handlersOf(documentId: (string)($record['id'] ?? ''));

		return [
			...$record,
			'restricted' => true,
			'accessUsers' => self::withMissing(values: $exception['users'], more: $handlers),
			'accessGroups' => $exception['groups'],
			'accessHandlers' => $handlers,
		];
	}//end withReaders()

	/**
	 * The values, followed by each of the others that is not among them yet.
	 *
	 * @param list<string> $values The values.
	 * @param list<string> $more   The values to add.
	 *
	 * @return list<string> The union, in order.
	 */
	private static function withMissing(array $values, array $more): array {
		foreach ($more as $value) {
			if (in_array($value, $values, true) === false) {
				$values[] = $value;
			}
		}

		return $values;
	}//end withMissing()

	/**
	 * Save a record as the background service account, with its reader fields derived.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return string The record id.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
	 */
	public function save(array $record): string {
		$record = $this->withReaders(record: $record);

		return (string)$this->serviceAccount->runAs(operation: fn (): string => $this->store->saveRecord(record: $record));
	}//end save()

	/**
	 * Refresh the readers of every restricted document of a case, after its handler changed.
	 *
	 * @param string $caseId The case.
	 *
	 * @return int How many documents changed.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
	 */
	#[Override]
	public function refreshCase(string $caseId): int {
		return (int)$this->serviceAccount->runAs(
			operation: function () use ($caseId): int {
				$changed = 0;
				foreach ($this->caseIds->documentIdsOf(caseId: $caseId) as $documentId) {
					if ($this->refreshDocument(documentId: $documentId) === true) {
						$changed++;
					}
				}

				return $changed;
			}
		);
	}//end refreshCase()

	/**
	 * Re-derive one restricted document's readers and save it when they changed.
	 *
	 * @param string $documentId The document.
	 *
	 * @return bool Whether the document changed.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-openregisters-own-api-applies-the-same-rule-to-the-record
	 */
	private function refreshDocument(string $documentId): bool {
		$record = $this->store->findRecord(recordId: $documentId);
		if ($record === null || ($record['restricted'] ?? false) !== true) {
			return false;
		}

		$refreshed = $this->withReaders(record: $record);
		if (($refreshed['accessUsers'] ?? []) === ($record['accessUsers'] ?? [])
			&& ($refreshed['accessHandlers'] ?? []) === ($record['accessHandlers'] ?? [])
		) {
			return false;
		}

		$this->store->saveRecord(record: $refreshed);
		return true;
	}//end refreshDocument()

	/**
	 * Give a copy of a document (a redacted copy, a signed version) the exception of its original.
	 *
	 * The copy's file is restricted in OpenRegister to the same people and groups, and the copy's record, when it
	 * has one, carries the same exception with a history entry naming the original.
	 *
	 * @param array<string, mixed> $original The original's record.
	 * @param int                  $fileId   The copy's file.
	 * @param string               $madeBy   Who made the copy.
	 *
	 * @return bool True when the original carried an exception and the copy got it.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-copy-of-a-document-carries-its-exception
	 */
	public function inherit(array $original, int $fileId, string $madeBy = ''): bool {
		$exception = (new AccessExceptionValue())->exceptionOf(record: $original);
		if ($exception === null || $fileId <= 0) {
			return false;
		}

		$this->files->restrict(fileId: $fileId, users: $exception['users'], groups: $exception['groups'], reason: $exception['reason']);

		$copy = $this->serviceAccount->runAs(operation: fn (): ?array => $this->store->findRecord(fileId: $fileId));
		if (is_array($copy) === false || (string)($copy['id'] ?? '') === (string)($original['id'] ?? '')) {
			return true;
		}

		$history = $this->copyHistory(copy: $copy, inherited: ['original' => $original, 'exception' => $exception, 'madeBy' => $madeBy]);
		$this->saveCopy(copy: $copy, restriction: ['exception' => $exception, 'history' => $history]);

		return true;
	}//end inherit()

	/**
	 * The copy's exception history with the entry naming the original appended.
	 *
	 * @param array<string, mixed> $copy      The copy's record.
	 * @param array<string, mixed> $inherited The original's record (`original`), its exception (`exception`)
	 *                                        and who made the copy (`madeBy`).
	 *
	 * @return array<int|string, mixed> The history.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-copy-of-a-document-carries-its-exception
	 */
	private function copyHistory(array $copy, array $inherited): array {
		$exception = $inherited['exception'];
		$before = (new AccessExceptionValue())->exceptionOf(record: $copy);
		$history = (array)($copy[AccessExceptionValue::HISTORY] ?? []);
		$history[] = [
			'action' => $this->historyAction(before: $before),
			'by' => $inherited['madeBy'],
			'at' => gmdate(DATE_ATOM),
			'old' => $before,
			'new' => $exception,
			'reason' => 'Copied from ' . (string)($inherited['original']['id'] ?? '') . ': ' . $exception['reason'],
		];

		return $history;
	}//end copyHistory()

	/**
	 * The history action: `set` when the copy had no exception, `change` when it had one.
	 *
	 * @param array<string, mixed>|null $before The copy's exception before.
	 *
	 * @return string The action.
	 */
	private function historyAction(?array $before): string {
		$action = 'change';
		if ($before === null) {
			$action = 'set';
		}

		return $action;
	}//end historyAction()

	/**
	 * Store the exception and its history on the copy's record.
	 *
	 * @param array<string, mixed> $copy        The copy's record.
	 * @param array<string, mixed> $restriction The original's exception (`exception`), and the history with
	 *                                          the copy entry (`history`).
	 *
	 * @return void
	 */
	private function saveCopy(array $copy, array $restriction): void {
		$copy[AccessExceptionValue::PROPERTY] = $restriction['exception'];
		$copy[AccessExceptionValue::HISTORY] = array_values($restriction['history']);
		$this->save(record: $copy);
	}//end saveCopy()

	/**
	 * Give a copy the exception of its original, named by id.
	 *
	 * @param string $originalId The original's record id.
	 * @param int    $fileId     The copy's file.
	 * @param string $madeBy     Who made the copy.
	 *
	 * @return bool True when the original carried an exception and the copy got it.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-a-copy-of-a-document-carries-its-exception
	 */
	public function inheritFromId(string $originalId, int $fileId, string $madeBy = ''): bool {
		$original = $this->serviceAccount->runAs(operation: fn (): ?array => $this->store->findRecord(recordId: $originalId));
		if (is_array($original) === false) {
			return false;
		}

		return $this->inherit(original: $original, fileId: $fileId, madeBy: $madeBy);
	}//end inheritFromId()

	/**
	 * The handlers of the cases a document is on.
	 *
	 * @param string $documentId The document.
	 *
	 * @return list<string> Their uids.
	 */
	private function handlersOf(string $documentId): array {
		if ($documentId === '') {
			return [];
		}

		// A handler that cannot be read is left out: a reader too few is visible, a stale one is a leak.
		try {
			$handlers = $this->assigneesOf(joined: $this->caseIds->caseIdsOf(recordId: $documentId));
		} catch (Throwable $e) {
			$handlers = [];
		}

		return $handlers;
	}//end handlersOf()

	/**
	 * The assignees of the cases, each once, in order.
	 *
	 * @param list<string> $joined The cases the document is joined to.
	 *
	 * @return list<string> Their uids.
	 */
	private function assigneesOf(array $joined): array {
		$handlers = [];
		foreach ($joined as $caseId) {
			$assignee = trim((string)($this->store->findCase(caseId: $caseId)['assignee'] ?? ''));
			if ($assignee !== '' && in_array($assignee, $handlers, true) === false) {
				$handlers[] = $assignee;
			}
		}

		return $handlers;
	}//end assigneesOf()
}//end class
