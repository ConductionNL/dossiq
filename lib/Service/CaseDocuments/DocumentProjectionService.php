<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\DocumentProjectionServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * Keeps a case's ZGW document records in step with the files in its folder.
 *
 * A document is a normal file in the case's folder first and an
 * `informatieobject` record second: the record is created from the file with
 * derived defaults, refreshed when the file is written again, renamed with
 * it, retired when it is deleted, and moved along when the file moves to
 * another case. The one invariant is "one record per file id": every path in
 * here looks the record up by `fileId` before it writes, which is what makes
 * chunked uploads, a NodeWritten after a NodeCreated and a version restore
 * refresh the record instead of duplicating it.
 *
 * The ZGW API creates records before any case is known; `homeDocument()`
 * moves such a record's file into the case's folder on its first join.
 *
 * @spec openspec/specs/document-projection/spec.md
 */
class DocumentProjectionService implements DocumentProjectionServiceInterface {

	use SearchesObjects;

	/**
	 * The folder OpenRegister keeps every register under, in every user's files.
	 */
	public const REGISTER_ROOT = 'Open Registers';

	/**
	 * How often a locked folder is asked for before the lookup gives up.
	 */
	private const FOLDER_LOCK_ATTEMPTS = 3;

	/**
	 * The first wait after a lock, in microseconds; each next wait is longer by as much.
	 */
	private const FOLDER_LOCK_WAIT_MICROSECONDS = 150000;

	/**
	 * @param DocumentRecordStore $store Cases, records, joins and types in OpenRegister.
	 * @param DocumentDefaults $defaults What a new file's record says, and what a write refreshes.
	 * @param SettingsService $settingsService OpenRegister's file service, for object folders.
	 * @param LoggerInterface $logger Where a move or a skipped step is reported.
	 * @param ExecutableDropRefusal $refusal Removes an executable dropped into a case folder.
	 */
	public function __construct(
		private readonly DocumentRecordStore $store,
		private readonly DocumentDefaults $defaults,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ExecutableDropRefusal $refusal,
	) {
	}//end __construct()

	/**
	 * Run a projection as the system, for a file written with nobody signed in.
	 *
	 * Without OpenRegister the operation runs as it is.
	 *
	 * @param callable $operation The projection.
	 *
	 * @return mixed What the projection returns.
	 *
	 * @spec openspec/changes/archive/2026-11-25-a-file-written-without-a-user-is-projected-as-the-system/specs/document-projection/spec.md#requirement-a-file-written-without-a-signed-in-user-is-projected-as-the-system-req-dpr-006
	 */
	#[Override]
	public function asSystem(callable $operation): mixed {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return $operation();
		}

		return $this->runAsSystemIfAvailable(objectService: $objectService, operation: $operation);
	}//end asSystem()

	/**
	 * Whether a node path lies under the register tree at all.
	 *
	 * The cheap gate every listener call passes first, so the vast majority
	 * of Nextcloud writes cost one string search and no database read.
	 *
	 * @param string $path The node's path as Nextcloud reports it.
	 *
	 * @return bool True under `Open Registers/`.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function isUnderRegisterTree(string $path): bool {
		return str_contains($path, '/' . self::REGISTER_ROOT . '/');
	}//end isUnderRegisterTree()

	/**
	 * Make the record for a file in a case folder, or refresh the one it has.
	 *
	 * @param File $node The file that was created or written.
	 *
	 * @return array<string, mixed>|null The record as stored, or null when the file is not a case's document
	 *                                   or was an executable and is removed.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function projectNode(File $node): ?array {
		$case = $this->resolveCaseForNode(node: $node);
		if ($case === null) {
			return null;
		}

		$caseId = $this->defaults->idOf(row: $case);
		if ($this->refusal->refuses(node: $node, caseId: $caseId) === true) {
			// An executable never enters the dossier (REQ-ZAK-005c): the file is gone, so no record.
			// A document rewritten into an executable had one: retire it with the file.
			$this->retireNode(node: $node);
			return null;
		}

		$record       = $this->recordFor(node: $node, case: $case);
		$record['id'] = $this->store->saveRecord(record: $record);
		$this->store->ensureJoin(caseId: $caseId, recordId: (string)$record['id']);

		return $record;
	}//end projectNode()

	/**
	 * The file's record to save: the stored one refreshed from the file, or a new one with derived defaults.
	 *
	 * @param File $node The file in the case's folder.
	 * @param array<string, mixed> $case The case whose folder holds it.
	 *
	 * @return array<string, mixed> The record, not yet saved.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	private function recordFor(File $node, array $case): array {
		$record = $this->store->findRecord(fileId: $node->getId());
		if ($record === null) {
			return $this->defaults->forNewFile(node: $node, case: $case);
		}

		return $this->defaults->refreshed(record: $record, node: $node);
	}//end recordFor()

	/**
	 * The file is gone: retire its record and every join to it.
	 *
	 * A draft record is deleted with its file; a final one keeps answering on
	 * the DRC API as archived. An archived one is left alone.
	 *
	 * @param File $node The deleted file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function retireNode(File $node): void {
		$record = $this->store->findRecord(fileId: $node->getId());
		if ($record === null) {
			return;
		}

		$this->retireRecord(record: $record);
	}//end retireNode()

	/**
	 * A renamed or moved file: follow it.
	 *
	 * Same folder: the record's file name follows, and its title too when the
	 * title was still the one derived from the old name. Another case's
	 * folder: the join moves with the file. Out of every case folder: the
	 * source case loses the document, and a record with no case left is
	 * retired as a delete would retire it.
	 *
	 * @param File $node The file at its new path.
	 * @param string $sourcePath The path it had before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function rehomeNode(File $node, string $sourcePath): void {
		$record = $this->store->findRecord(fileId: $node->getId());
		if ($record === null) {
			$this->projectNode(node: $node);
			return;
		}

		if (dirname($sourcePath) === dirname($node->getPath())) {
			$this->renameRecord(record: $record, names: ['previous' => basename($sourcePath), 'current' => $node->getName()]);
			return;
		}

		$this->moveBetweenCases(move: ['record' => $record, 'sourceCaseId' => $this->caseIdFromPath(path: $sourcePath)], node: $node);
	}//end rehomeNode()

	/**
	 * Move a record that changed folder: drop the source case's join, then project or retire it.
	 *
	 * The file is projected into the case it now sits in; a record no case joins any more is retired.
	 *
	 * @param array{record: array<string, mixed>, sourceCaseId: string} $move The document record and the case the file
	 *                                                                        was in, or ''.
	 * @param File                                                       $node The moved file.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function moveBetweenCases(array $move, File $node): void {
		$record = $move['record'];
		$recordId = (string)$record['id'];
		$sourceCaseId = $move['sourceCaseId'];
		$targetCase = $this->resolveCaseForNode(node: $node);
		$targetCaseId = '';
		if ($targetCase !== null) {
			$targetCaseId = $this->defaults->idOf(row: $targetCase);
		}

		if ($sourceCaseId !== '' && $sourceCaseId !== $targetCaseId) {
			$this->store->deleteJoins(recordId: $recordId, caseId: $sourceCaseId);
		}

		if ($targetCase !== null) {
			$this->projectNode(node: $node);
			return;
		}

		if ($this->store->joinsFor(recordId: (string)$record['id']) === []) {
			$this->retireRecord(record: $record);
		}
	}//end moveBetweenCases()

	/**
	 * Move an API-first document's file into the case's folder on its first join.
	 *
	 * A record whose file still sits in its own folder is moved; one whose
	 * file is already under a case folder is left where it is, so a second
	 * join never moves anything. The file id is re-read after the move and
	 * written back only when the storage changed it.
	 *
	 * @param string $recordId The informatieobject uuid.
	 * @param string $caseId The case uuid the join names.
	 *
	 * @return bool True when the file moved.
	 *
	 * @throws RuntimeException When the case has no folder.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function homeDocument(string $recordId, string $caseId): bool {
		$move      = new DocumentMove(record: ($this->store->findRecord(recordId: $recordId) ?? []), recordId: $recordId, caseId: $caseId);
		$ownFolder = $this->ownFolderHolding(move: $move);
		if ($ownFolder === null) {
			// Already under a case folder, or never stored: nothing to move.
			return false;
		}

		$this->moveIntoCase(move: $move, ownFolder: $ownFolder);

		return true;
	}//end homeDocument()

	/**
	 * The record's own folder when it still holds the file, null otherwise.
	 *
	 * @param DocumentMove $move The record and the case.
	 *
	 * @return Folder|null The folder.
	 */
	private function ownFolderHolding(DocumentMove $move): ?Folder {
		if ($move->fileName === '') {
			return null;
		}

		$ownFolder = $this->folderOf(objectId: $move->recordId);
		if ($ownFolder === null || $ownFolder->nodeExists($move->fileName) === false) {
			return null;
		}

		return $ownFolder;
	}//end ownFolderHolding()

	/**
	 * Move the file into the case's folder, naming it on the record before and after when its id changes.
	 *
	 * @param DocumentMove $move      The record and the case.
	 * @param Folder       $ownFolder The record's own folder, holding the file.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the case has no folder.
	 */
	private function moveIntoCase(DocumentMove $move, Folder $ownFolder): void {
		$caseFolder = $this->folderOf(objectId: $move->caseId);
		if ($caseFolder === null) {
			throw new RuntimeException('Case ' . $move->caseId . ' has no folder to hold its documents');
		}

		$node       = $ownFolder->get($move->fileName);
		$previousId = $node->getId();
		// The move's file event finds the record by its file; without this it projects a second record.
		$record = $this->withFileId(record: $move->record, fileId: $previousId);
		$moved  = $node->move($caseFolder->getPath() . '/' . $move->fileName);
		$this->logger->info($move->logLine(), DocumentMove::LOG_CONTEXT);
		if ($moved->getId() !== $previousId) {
			$this->saveFileId(record: ($this->store->findRecord(recordId: $move->recordId) ?? $record), fileId: $moved->getId());
		}
	}//end moveIntoCase()

	/**
	 * The record naming this file id, saved when it named another.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param int                  $fileId The file id it should name.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function withFileId(array $record, int $fileId): array {
		if ((int)($record['fileId'] ?? 0) !== $fileId) {
			$record = $this->saveFileId(record: $record, fileId: $fileId);
		}

		return $record;
	}//end withFileId()

	/**
	 * Save the record naming this file id.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param int                  $fileId The file id it names.
	 *
	 * @return array<string, mixed> The record as saved.
	 */
	private function saveFileId(array $record, int $fileId): array {
		$record['fileId'] = $fileId;
		$this->store->saveRecord(record: $record);

		return $record;
	}//end saveFileId()

	/**
	 * Whether a case has a folder to hold documents.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return bool True when OpenRegister answers a folder for it.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	public function caseHasFolder(string $caseId): bool {
		return $this->folderOf(objectId: $caseId) !== null;
	}//end caseHasFolder()

	/**
	 * An object's folder in the register tree, created when missing.
	 *
	 * @param string $objectId The object uuid, a case or a record.
	 *
	 * @return Folder|null The folder, null when OpenRegister is unavailable or answers none.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	#[Override]
	public function folderOf(string $objectId): ?Folder {
		$fileService = $this->settingsService->getFileService();
		if ($fileService === null) {
			return null;
		}

		$folder = $this->folderWhenUnlocked(fileService: $fileService, objectId: $objectId);
		if (($folder instanceof Folder) === false) {
			return null;
		}

		return $folder;
	}//end folderOf()

	/**
	 * Ask for the folder, and ask again while a parallel request is creating it.
	 *
	 * Opening a case's Documents tab sends two requests at once: OpenRegister's
	 * own folder read and dossiq's linked documents. On a case with no folder
	 * yet both create it, and the one that loses the race met a LockedException
	 * that went out as a 500 (13 October, Woo request, thomas.kuiper). The
	 * other request is done in milliseconds, after which the folder simply
	 * exists, so the lookup waits briefly and asks again. A folder that stays
	 * locked is reported as a RuntimeException, which the read endpoints
	 * answer as 503: busy, try again, not broken.
	 *
	 * @param object $fileService OpenRegister's FileService.
	 * @param string $objectId    The object uuid, in the configured register.
	 *
	 * @return mixed What the file service answered.
	 *
	 * @throws RuntimeException When the folder stays locked.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	private function folderWhenUnlocked(object $fileService, string $objectId): mixed {
		$register = $this->settingsService->getConfigValue('register');
		$attempt = 0;
		while (true) {
			$attempt++;
			try {
				return $fileService->getObjectFolder(objectEntity: $objectId, registerId: $register);
			} catch (LockedException $e) {
				if ($attempt >= self::FOLDER_LOCK_ATTEMPTS) {
					$this->logger->warning(
						'Dossiq: the folder of an object stayed locked',
						[...DocumentMove::LOG_CONTEXT, 'objectId' => $objectId, 'attempts' => $attempt]
					);
					throw new RuntimeException(message: 'object_folder_busy', previous: $e);
				}

				usleep(self::FOLDER_LOCK_WAIT_MICROSECONDS * $attempt);
			}
		}
	}//end folderWhenUnlocked()

	/**
	 * The case whose folder holds this node, or null.
	 *
	 * The path under `Open Registers/<register folder>/` starts with the
	 * object's uuid, which is how OpenRegister names object folders; that
	 * uuid is looked up as a case, so a document's own folder, another
	 * schema's object or a stray folder resolves to nothing.
	 *
	 * @param File $node The node.
	 *
	 * @return array<string, mixed>|null The case row.
	 *
	 * @spec openspec/specs/document-projection/spec.md
	 */
	public function resolveCaseForNode(File $node): ?array {
		$caseId = $this->caseIdFromPath(path: $node->getPath());
		if ($caseId === '') {
			return null;
		}

		return $this->store->findCase(caseId: $caseId);
	}//end resolveCaseForNode()

	/**
	 * The uuid segment a register-tree path names, verified as a case.
	 *
	 * @param string $path A node path.
	 *
	 * @return string The case uuid, or '' when the path is not under a case folder.
	 */
	private function caseIdFromPath(string $path): string {
		$marker = '/' . self::REGISTER_ROOT . '/';
		$offset = strpos($path, $marker);
		if ($offset === false) {
			return '';
		}

		$segments = array_values(array_filter(explode('/', substr($path, ($offset + strlen($marker))))));
		// [register folder, object uuid, ...file or sub-folders]
		if (count($segments) < 3) {
			return '';
		}

		$candidate = $segments[1];
		if ($this->store->findCase(caseId: $candidate) === null) {
			return '';
		}

		return $candidate;
	}//end caseIdFromPath()

	/**
	 * Follow a rename: the file name, and the title when it was still derived.
	 *
	 * @param array<string, mixed>                     $record The stored record.
	 * @param array{previous: string, current: string} $names  The file name before and the file's new name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function renameRecord(array $record, array $names): void {
		$this->store->saveRecord(record: $this->defaults->renamed(record: $record, names: $names));
	}//end renameRecord()

	/**
	 * Retire a record whose file is gone or left every case.
	 *
	 * @param array<string, mixed> $record The record row.
	 *
	 * @return void
	 */
	private function retireRecord(array $record): void {
		$recordId = (string)$record['id'];
		$this->store->deleteJoins(recordId: $recordId);

		$status = (string)($record['status'] ?? 'draft');
		if ($status === 'final') {
			$record['status'] = 'archived';
			$this->store->saveRecord(record: $record);
			return;
		}

		if ($status === 'draft') {
			$this->store->deleteRecord(recordId: $recordId);
		}
	}//end retireRecord()
}//end class
