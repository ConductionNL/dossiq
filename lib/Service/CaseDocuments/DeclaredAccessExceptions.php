<?php

/**
 * Dossiq declared access exceptions: an exception written straight onto a document, applied as the writer applies it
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
 * @spec openspec/specs/document-access-exception/spec.md#requirement-an-exception-written-straight-onto-a-document-is-applied-as-the-writer-applies-it
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\DeclaredAccessExceptionsInterface;
use RuntimeException;
use Override;

/**
 * Brings a document that carries an exception in step with it: a history entry, the derived readers and the file.
 *
 * Only the background service account and system writes (an example set, an import) can store `accessException`
 * (property authorization), so an exception found on a record was written by one of them. Applying it only ever
 * narrows who reads the document and its file; an exception is never lifted here.
 *
 * @spec openspec/specs/document-access-exception/spec.md#requirement-an-exception-written-straight-onto-a-document-is-applied-as-the-writer-applies-it
 */
class DeclaredAccessExceptions implements DeclaredAccessExceptionsInterface {

	/**
	 * Constructor.
	 *
	 * @param RestrictedDocumentReaders $readers Derives the readers and saves the record as the background service account.
	 * @param FileRestrictionMirror     $files   Restricts the file in OpenRegister.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RestrictedDocumentReaders $readers,
		private readonly FileRestrictionMirror $files,
	) {
	}//end __construct()

	/**
	 * Apply the exception a stored document carries, when its history, readers or file are not in step with it.
	 *
	 * @param array<string, mixed>      $record The document as stored, with `id`.
	 * @param array<string, mixed>|null $before The document before this write, null on a create.
	 *
	 * @return bool True when something was applied and the record saved.
	 *
	 * @throws RuntimeException When the file cannot be restricted; nothing is saved then, so the next write tries again.
	 *
	 * @spec openspec/specs/document-access-exception/spec.md#requirement-an-exception-written-straight-onto-a-document-is-applied-as-the-writer-applies-it
	 */
	#[Override]
	public function apply(array $record, array|null $before): bool {
		$exception = $this->declaredOn(record: $record);
		if ($exception === null) {
			return false;
		}

		$recorded = $this->recordedIn(record: $record, exception: $exception);
		$fileNamed = $this->fileToRestrict(fileId: (int)($record['fileId'] ?? 0), recorded: $recorded, before: $before);

		if ($this->quiet(recorded: $recorded, fileNamed: $fileNamed) === true && $this->readersInStep(record: $record) === true) {
			return false;
		}

		$this->persist(record: $record, declared: ['exception' => $exception, 'fileNamed' => $fileNamed]);

		return true;
	}//end apply()

	/**
	 * Restrict the file when the record names one, then write the exception onto the record.
	 *
	 * @param array<string, mixed> $record    The record.
	 * @param array{exception: array<string, mixed>, fileNamed: bool} $declared The exception it declares and whether its file is to be restricted.
	 *
	 * @return void
	 */
	private function persist(array $record, array $declared): void {
		['exception' => $exception, 'fileNamed' => $fileNamed] = $declared;
		if ($fileNamed === true) {
			$this->restrict(record: $record, exception: $exception);
		}

		$this->write(record: $record, exception: $exception);
	}//end persist()

	/**
	 * Whether the record's history already ends in the exception.
	 *
	 * @param array<string, mixed> $record    The document record.
	 * @param array<string, mixed> $exception The declared exception.
	 *
	 * @return bool
	 */
	private function recordedIn(array $record, array $exception): bool {
		$history = $this->historyOf(record: $record);

		return $this->sameException(left: end($history), right: $exception);
	}//end recordedIn()

	/**
	 * The exception a saved record declares; null when it declares none or has no id yet.
	 *
	 * @param array<string, mixed> $record The document record.
	 *
	 * @return array<string, mixed>|null
	 */
	private function declaredOn(array $record): array|null {
		$exception = (new AccessExceptionValue())->exceptionOf(record: $record);
		if ((string)($record['id'] ?? '') === '') {
			return null;
		}

		return $exception;
	}//end declaredOn()

	/**
	 * Whether the write adds nothing to the record: the exception is recorded and no file is to be restricted.
	 *
	 * @param bool $recorded  Whether the history already holds the exception.
	 * @param bool $fileNamed Whether the file is to be restricted.
	 *
	 * @return bool
	 */
	private function quiet(bool $recorded, bool $fileNamed): bool {
		return $recorded === true && $fileNamed === false;
	}//end quiet()

	/**
	 * Restrict the record's file to the exception's readers.
	 *
	 * @param array<string, mixed> $record    The document record.
	 * @param array<string, mixed> $exception The declared exception.
	 *
	 * @return void
	 */
	private function restrict(array $record, array $exception): void {
		$this->files->restrict(
			fileId: (int)($record['fileId'] ?? 0),
			users: $exception['users'],
			groups: $exception['groups'],
			reason: $exception['reason']
		);
	}//end restrict()

	/**
	 * Append the exception to the history when it is new, and save the record.
	 *
	 * @param array<string, mixed> $record    The document record.
	 * @param array<string, mixed> $exception The declared exception.
	 *
	 * @return void
	 */
	private function write(array $record, array $exception): void {
		$last = $this->historyOf(record: $record);
		$last = end($last);
		$entry = null;
		if ($this->sameException(left: $last, right: $exception) === false) {
			$entry = $this->entry(exception: $exception, last: $last);
		}

		$this->readers->save(record: $this->withEntry(record: $record, entry: $entry));
	}//end write()

	/**
	 * The record with a new history entry appended, or unchanged when there is none.
	 *
	 * @param array<string, mixed>      $record The document record.
	 * @param array<string, mixed>|null $entry  The entry to append, null when the exception is already recorded.
	 *
	 * @return array<string, mixed>
	 */
	private function withEntry(array $record, array|null $entry): array {
		if ($entry === null) {
			return $record;
		}

		$history = $this->historyOf(record: $record);
		$history[] = $entry;
		$record[AccessExceptionValue::HISTORY] = $history;

		return $record;
	}//end withEntry()

	/**
	 * Whether this write asks for the file to be restricted: the record names a file, and either the exception is
	 * new to its history or the file is new to the record.
	 *
	 * @param int                       $fileId   The file the record names, 0 when none.
	 * @param bool                      $recorded Whether the history already holds the exception.
	 * @param array<string, mixed>|null $before   The document before this write.
	 *
	 * @return bool
	 */
	private function fileToRestrict(int $fileId, bool $recorded, ?array $before): bool {
		if ($fileId <= 0) {
			return false;
		}

		return $recorded === false || $fileId !== (int)($before['fileId'] ?? 0);
	}//end fileToRestrict()

	/**
	 * Whether the record's derived readers are the ones its exception gives.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return bool
	 */
	private function readersInStep(array $record): bool {
		$withReaders = $this->readers->withReaders(record: $record);
		foreach (['restricted', 'accessUsers', 'accessGroups', 'accessHandlers'] as $field) {
			if (($withReaders[$field] ?? null) !== ($record[$field] ?? null)) {
				return false;
			}
		}

		return true;
	}//end readersInStep()

	/**
	 * The history entry for an exception the history does not hold yet.
	 *
	 * @param array<string, mixed> $exception The exception, as AccessExceptionValue::exceptionOf() reads it.
	 * @param mixed                $last      The newest entry so far, false when none.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function entry(array $exception, mixed $last): array {
		$old = self::previousOf(last: $last);
		$action = 'change';
		if ($old === null) {
			$action = 'set';
		}

		return [
			'action' => $action,
			'by' => $exception['setBy'],
			'at' => self::setAtOf(exception: $exception),
			'old' => $old,
			'new' => $exception,
			'reason' => $exception['reason'],
		];
	}//end entry()

	/**
	 * The exception the newest history entry set, or null when there is none to change.
	 *
	 * @param mixed $last The newest entry so far, false when none.
	 *
	 * @return array<string, mixed>|null The previous exception.
	 */
	private static function previousOf(mixed $last): ?array {
		if (is_array($last) === true && is_array($last['new'] ?? null) === true) {
			return $last['new'];
		}

		return null;
	}//end previousOf()

	/**
	 * When the exception was set, now when it does not say.
	 *
	 * @param array<string, mixed> $exception The exception.
	 *
	 * @return string The moment, as an ATOM date.
	 */
	private static function setAtOf(array $exception): string {
		if ($exception['setAt'] === '') {
			return (new DateTimeImmutable())->format(DATE_ATOM);
		}

		return $exception['setAt'];
	}//end setAtOf()

	/**
	 * The record's history as a list of entries.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return list<array<string, mixed>> The history.
	 */
	private function historyOf(array $record): array {
		$history = ($record[AccessExceptionValue::HISTORY] ?? []);
		if (is_array($history) === false) {
			return [];
		}

		return array_values(array_filter($history, 'is_array'));
	}//end historyOf()

	/**
	 * Whether a history entry holds the exception: the same people, groups and reason in its `new`.
	 *
	 * @param mixed                $left  The history entry, false when there is none.
	 * @param array<string, mixed> $right The exception.
	 *
	 * @return bool
	 */
	private function sameException(mixed $left, array $right): bool {
		if (is_array($left) === false || is_array($left['new'] ?? null) === false) {
			return false;
		}

		$left = $left['new'];

		$value = new AccessExceptionValue();

		return $value->cleanList(values: (array)($left['users'] ?? [])) === $right['users']
			&& $value->cleanList(values: (array)($left['groups'] ?? [])) === $right['groups']
			&& (string)($left['reason'] ?? '') === $right['reason'];
	}//end sameException()
}//end class
