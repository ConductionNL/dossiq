<?php

/**
 * Dossiq Zip Manifest Builder
 *
 * Builds a ZIP export of a case dossier: documents are organised into
 * per-informatieobjecttype sub-folders and accompanied by a `manifest.csv`
 * describing every included document. Documents above the caller's clearance
 * are excluded. Entries are added one at a time (each file's content is read,
 * written and released before the next), so a large dossier never loads all
 * file contents into memory simultaneously — mirroring the streaming intent of
 * OpenRegister's `FilePublishingHandler::createObjectFilesZip()` while reusing
 * the app's established `\ZipArchive` convention.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T04
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Builds a manifest-bearing, type-foldered ZIP export of a dossier.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T04
 */
class ZipManifestBuilder {
	/**
	 * Manifest.csv column order.
	 */
	public const MANIFEST_COLUMNS = [
		'fileName',
		'title',
		'informatieobjecttype',
		'status',
		'vertrouwelijkheidaanduiding',
		'creatiedatum',
		'auteur',
	];

	/**
	 * Archive layout: one sub-folder per informatieobjecttype.
	 */
	public const LAYOUT_PER_TYPE = 'per-type';

	/**
	 * Archive layout: every document at the archive root.
	 */
	public const LAYOUT_FLAT = 'flat';

	/**
	 * Constructor.
	 *
	 * @param ZgwDocumentService $documentService Binary file storage service.
	 * @param InformatieobjectAccessGuard $accessGuard Confidentiality guard.
	 * @param LoggerInterface $logger Logger.
	 * @param IRootFolder|null               $rootFolder Reads a case document's file by id.
	 * @param IUserMountCache|null           $mountCache Names the owner of a file the root cannot see yet.
	 */
	public function __construct(
		private readonly ZgwDocumentService $documentService,
		private readonly InformatieobjectAccessGuard $accessGuard,
		private readonly LoggerInterface $logger,
		private readonly ?IRootFolder $rootFolder = null,
		private readonly ?IUserMountCache $mountCache = null,
	) {
	}//end __construct()

	/**
	 * Build a CSV manifest string for a list of informatieobjecten.
	 *
	 * @param array<int, array<string, mixed>> $documents The documents to describe.
	 *
	 * @return string The manifest.csv content.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T04
	 */
	public function buildManifest(array $documents): string {
		$handle = fopen('php://temp', 'r+');
		if ($handle === false) {
			return '';
		}

		fputcsv($handle, self::MANIFEST_COLUMNS);
		foreach ($documents as $doc) {
			$row = [];
			foreach (self::MANIFEST_COLUMNS as $column) {
				$row[] = (string)($doc[$column] ?? '');
			}

			fputcsv($handle, $row);
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return $csv;
	}//end buildManifest()

	/**
	 * Filter a document list to those the user is cleared to read.
	 *
	 * @param IUser|null $user The caller, or null (treated as no extra filtering).
	 * @param array<int, array<string, mixed>> $documents Candidate documents.
	 *
	 * @return array<int, array<string, mixed>> The clearance-filtered list.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T04
	 */
	public function filterByClearance(?IUser $user, array $documents): array {
		if ($user === null) {
			return array_values($documents);
		}

		return array_values($this->accessGuard->filterDossierForUser(user: $user, informatieobjecten: $documents));
	}//end filterByClearance()

	/**
	 * Build a ZIP archive at the given path for the supplied documents.
	 *
	 * Documents above the caller's clearance are excluded before any file is
	 * read. Under self::LAYOUT_PER_TYPE the archive contains one sub-folder per
	 * informatieobjecttype; under self::LAYOUT_FLAT every document sits at the
	 * root. A `manifest.csv` is always written at the root.
	 *
	 * @param string $targetPath Filesystem path to write the ZIP to.
	 * @param IUser|null $user The caller (for clearance filtering).
	 * @param array<int, array<string, mixed>> $documents Candidate documents.
	 * @param string $layout self::LAYOUT_PER_TYPE or self::LAYOUT_FLAT.
	 *
	 * @return array<string, mixed> Result with `path`, `included` count and `excluded` count.
	 *
	 * @throws \RuntimeException When the ZIP archive cannot be created.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T04
	 */
	public function buildZip(string $targetPath, ?IUser $user, array $documents, string $layout = self::LAYOUT_PER_TYPE): array {
		$candidateCount = count($documents);
		$included = $this->filterByClearance(user: $user, documents: $documents);
		$excluded = ($candidateCount - count($included));

		$this->writeArchive(run: new DossierZipRun(zip: self::openArchive(targetPath: $targetPath), layout: $layout), included: $included);

		return [
			'path' => $targetPath,
			'included' => count($included),
			'excluded' => $excluded,
		];
	}//end buildZip()

	/**
	 * Write the manifest and every included document into the archive, and close it.
	 *
	 * @param DossierZipRun                    $run      The archive being written.
	 * @param array<int, array<string, mixed>> $included The documents the user is cleared for.
	 *
	 * @return void
	 */
	private function writeArchive(DossierZipRun $run, array $included): void {
		// Manifest.csv at the archive root.
		$run->zip->addFromString('manifest.csv', $this->buildManifest(documents: $included));
		foreach ($included as $doc) {
			$this->addDocument(run: $run, doc: $doc);
		}

		$run->zip->close();
	}//end writeArchive()

	/**
	 * Create (or overwrite) the archive at a path.
	 *
	 * @param string $targetPath Filesystem path to write the ZIP to.
	 *
	 * @return ZipArchive The open archive.
	 *
	 * @throws \RuntimeException When the ZIP archive cannot be created.
	 */
	private static function openArchive(string $targetPath): ZipArchive {
		$zip = new ZipArchive();
		if ($zip->open($targetPath, (ZipArchive::CREATE | ZipArchive::OVERWRITE)) !== true) {
			throw new RuntimeException('Could not create ZIP archive at ' . $targetPath);
		}

		return $zip;
	}//end openArchive()

	/**
	 * Write one document's file into the archive; a document without an id or file name is left out.
	 *
	 * @param DossierZipRun        $run The archive being written.
	 * @param array<string, mixed> $doc The document.
	 *
	 * @return void
	 */
	private function addDocument(DossierZipRun $run, array $doc): void {
		$infoId = (string)($doc['id'] ?? ($doc['uuid'] ?? ''));
		$fileName = (string)($doc['fileName'] ?? '');
		if ($infoId === '' || $fileName === '') {
			return;
		}

		$entryName = $this->buildEntryName(run: $run, doc: $doc);

		try {
			// Read one file at a time; content is released before the next iteration.
			$content = $this->contentOf(doc: $doc, infoId: $infoId, fileName: $fileName);
			$run->zip->addFromString($entryName, $content);
			unset($content);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq dossier ZIP: skipped unreadable file ' . $fileName . ' (' . $e->getMessage() . ')'
			);
		}
	}//end addDocument()

	/**
	 * The bytes of one document's file.
	 *
	 * A document that lives on the case names its file by `fileId`, in the
	 * case's folder; only a document the ZGW API stored sits in a folder named
	 * after its own record. Looking every file up by the record's folder found
	 * none of the case's documents, and the archive held only its manifest
	 * (live, NC 34, e2e-citation-integrity 2.2). The caller's clearance was
	 * applied before this runs.
	 *
	 * @param array<string, mixed> $doc      The document record.
	 * @param string               $infoId   The record's id.
	 * @param string               $fileName The file name.
	 *
	 * @return string The content.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function contentOf(array $doc, string $infoId, string $fileName): string {
		$node = $this->fileById(fileId: (int)($doc['fileId'] ?? 0));
		if ($node !== null) {
			return $node->getContent();
		}

		return $this->documentService->getContent(uuid: $infoId, fileName: $fileName);
	}//end contentOf()

	/**
	 * The file with this id, or null.
	 *
	 * The root lookup only sees mounts already set up in this request, and it
	 * falls back to the CURRENT user's mounts. A case's files belong to the
	 * OpenRegister user, so the first one asked for in a request came back null
	 * and was left out of the ZIP; the ones after it were found only because
	 * the fallback read had set that mount up by then (live, NC 34: three files
	 * uploaded, two in the archive). So a file the root cannot see is looked up
	 * in the folder of the user who owns its mount.
	 *
	 * @param int $fileId The Nextcloud file id, 0 when the document names none.
	 *
	 * @return File|null The file.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function fileById(int $fileId): ?File {
		if ($fileId <= 0 || $this->rootFolder === null) {
			return null;
		}

		$node = $this->rootFolder->getFirstNodeById($fileId);
		if ($node instanceof File === true) {
			return $node;
		}

		if ($this->mountCache === null) {
			return null;
		}

		foreach ($this->mountCache->getMountsForFileId($fileId) as $mount) {
			$owned = $this->rootFolder->getUserFolder($mount->getUser()->getUID())->getFirstNodeById($fileId);
			if ($owned instanceof File === true) {
				return $owned;
			}
		}

		return null;
	}//end fileById()

	/**
	 * Compute the unique in-archive entry name for a document.
	 *
	 * Records the name in the run's already-used names for de-duplication.
	 *
	 * @param DossierZipRun        $run The archive being written, with its layout (self::LAYOUT_PER_TYPE or self::LAYOUT_FLAT).
	 * @param array<string, mixed> $doc The document record, with its base `fileName`.
	 *
	 * @return string The unique entry name.
	 */
	private function buildEntryName(DossierZipRun $run, array $doc): string {
		$fileName = (string)($doc['fileName'] ?? '');
		$prefix = '';
		if ($run->layout === self::LAYOUT_PER_TYPE) {
			$type = (string)($doc['informatieobjecttype'] ?? 'unknown');
			$prefix = $this->sanitizeFolderName(name: $type) . '/';
		}

		$entry = $prefix . $this->sanitizeFileName(name: $fileName);

		if (isset($run->usedNames[$entry]) === false) {
			$run->usedNames[$entry] = 0;
			return $entry;
		}

		$run->usedNames[$entry]++;

		$base = $fileName;
		$extension = '';
		$dot = strrpos($fileName, '.');
		if ($dot !== false) {
			$base = substr($fileName, 0, $dot);
			$extension = substr($fileName, $dot);
		}

		return $prefix . $this->sanitizeFileName(name: $base) . '_' . $run->usedNames[$entry] . $extension;
	}//end buildEntryName()

	/**
	 * Sanitise a folder segment for safe inclusion in a ZIP entry name.
	 *
	 * A folder segment carries no extension, so dots are flattened before the
	 * shared filename rules are applied — that also collapses `.` and `..`
	 * traversal segments into harmless underscores.
	 *
	 * @param string $name The raw folder name.
	 *
	 * @return string The sanitised folder name.
	 */
	private function sanitizeFolderName(string $name): string {
		return $this->sanitizeFileName(name: str_replace('.', '_', $name));
	}//end sanitizeFolderName()

	/**
	 * Sanitise a filename for safe inclusion in a ZIP entry name.
	 *
	 * Dots are preserved so the extension survives; separators and NUL bytes
	 * are flattened so the entry can never escape the archive root.
	 *
	 * @param string $name The raw filename.
	 *
	 * @return string The sanitised filename.
	 */
	private function sanitizeFileName(string $name): string {
		$clean = trim(str_replace(['/', '\\', "\0"], '_', $name));
		if ($clean === '' || $clean === '.' || $clean === '..') {
			return 'unknown';
		}

		return $clean;
	}//end sanitizeFileName()
}//end class
