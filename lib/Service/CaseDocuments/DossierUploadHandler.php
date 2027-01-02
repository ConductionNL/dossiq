<?php

/**
 * Dossiq DossierUploadHandler.
 *
 * Upload collaborator for the ZGW DRC case dossier. Split out of
 * CaseDocumentsController so that controller keeps only endpoint shape: decoding
 * the shared metadata body, normalising PHP's two uploaded-file shapes into one
 * flat list, rejecting executable uploads, and storing a single file all live
 * here (ADR-022).
 *
 * The executable check is a security control, not a convenience: it screens
 * both the extension and the leading magic bytes, so renaming an .exe does not
 * get it past the gate.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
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
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\Contracts\DossierUploadHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Service\OrganisationQuotaLimits;
use OCA\Dossiq\Service\QuotaGate;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentsServiceInterface;
use OCP\IUser;
use RuntimeException;
use Override;

/**
 * Decodes, screens and stores dossier document uploads.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */
class DossierUploadHandler implements DossierUploadHandlerInterface {
	/**
	 * File extensions rejected outright as executable content.
	 *
	 * @var array<int, string>
	 */
	private const BLOCKED_EXTENSIONS = ['exe', 'bat', 'cmd', 'com', 'msi', 'scr', 'sh', 'php', 'phar', 'dll'];

	/**
	 * The tenant quota an upload consumes.
	 */
	private const STORAGE_QUOTA = 'storage_mb';

	/**
	 * Constructor.
	 *
	 * @param CaseDocumentsServiceInterface $fileService The dossier orchestrator.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 * @param QuotaGate $quotaGate Refuses an upload past the tenant's storage quota and counts the stored ones.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CaseDocumentsServiceInterface $fileService,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly QuotaGate $quotaGate,
	) {
	}//end __construct()

	/**
	 * Whether the given user may add documents to the given case.
	 *
	 * The case-side authorization for uploads lives here rather than in
	 * `CaseDocumentsController` because this class is the collaborator that
	 * performs the write, and because the controller's document-side guard
	 * (`InformatieobjectReader::guardReadable()`) has no document to check on
	 * an upload — the missing half was always the CASE.
	 *
	 * Called once per request, not once per file: the answer cannot differ
	 * between files of the same upload.
	 *
	 * @param IUser $user The authenticated user.
	 * @param string $caseId The case (zaak) UUID.
	 *
	 * @return bool True when the user handles the case.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	#[Override]
	public function hasCaseUploadAccess(IUser $user, string $caseId): bool {
		return $this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user);
	}//end hasCaseUploadAccess()

	/**
	 * Upload a single multipart file into a case dossier.
	 *
	 * A file that would take the tenant past a blocking storage limit is
	 * refused before it is stored; a stored file adds its size, rounded up to
	 * whole megabytes, to the tenant's storage count.
	 *
	 * @param string $caseId The case (zaak) UUID.
	 * @param array<string, mixed> $file One normalised uploaded-file entry.
	 * @param array<string, mixed> $metadata The shared document metadata.
	 *
	 * @return array<string, mixed> The per-file result entry.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-the-quota-card-and-the-refusal-read-the-same-limits-req-tq-enf-02
	 */
	#[Override]
	public function uploadOne(string $caseId, array $file, array $metadata): array {
		$name = (string)($file['name'] ?? '');
		try {
			return $this->uploadFile(caseId: $caseId, file: $file, metadata: $metadata);
		} catch (\Throwable $e) {
			return ['name' => $name, 'success' => false, 'error' => $e->getMessage()];
		}//end try
	}//end uploadOne()

	/**
	 * Refuse an executable, then store the file's bytes as a document of the case.
	 *
	 * @param string               $caseId   The case (zaak) UUID.
	 * @param array<string, mixed> $file     One normalised uploaded-file entry.
	 * @param array<string, mixed> $metadata The shared document metadata.
	 *
	 * @return array<string, mixed> The per-file result entry.
	 *
	 * @throws \Throwable When the file is executable or cannot be stored.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private function uploadFile(string $caseId, array $file, array $metadata): array {
		$name = (string)($file['name'] ?? '');
		$tmpName = (string)($file['tmp_name'] ?? '');
		if ($this->isExecutable(name: $name, tmpName: $tmpName) === true) {
			throw new RuntimeException('Executable files are not permitted: ' . $name);
		}

		$content = $this->uploadedContent(tmpName: $tmpName);
		$megabytes = $this->megabytesOf(content: $content);
		$this->assertWithinQuota(megabytes: $megabytes);
		$meta = $this->uploadMetadata(file: $file, metadata: $metadata);

		$created = $this->fileService->uploadDocument(caseId: $caseId, fileName: $name, content: $content, metadata: $meta);

		$this->quotaGate->record(quotaType: self::STORAGE_QUOTA, amount: $megabytes);

		return ['name' => $name, 'success' => true, 'informatieobject' => $created];
	}//end uploadFile()

	/**
	 * Refuse an upload the storage quota has no room for.
	 *
	 * @param integer $megabytes The size of the upload.
	 *
	 * @return void
	 *
	 * @throws RuntimeException With the quota's own message when it refuses.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private function assertWithinQuota(int $megabytes): void {
		$refusal = $this->quotaGate->refusal(quotaType: self::STORAGE_QUOTA, amount: $megabytes);
		if ($refusal !== null) {
			throw new RuntimeException($refusal['message']);
		}
	}//end assertWithinQuota()

	/**
	 * The size of an upload in whole megabytes, rounded up.
	 *
	 * @param string $content The file content.
	 *
	 * @return int Megabytes; 0 for an empty file.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-the-quota-card-and-the-refusal-read-the-same-limits-req-tq-enf-02
	 */
	private function megabytesOf(string $content): int {
		return (int)ceil(strlen($content) / OrganisationQuotaLimits::BYTES_PER_MB);
	}//end megabytesOf()

	/**
	 * The uploaded bytes, '' when there is no temporary file.
	 *
	 * @param string $tmpName The temporary file path.
	 *
	 * @return string
	 */
	private function uploadedContent(string $tmpName): string {
		$content = '';
		if ($tmpName !== '') {
			$content = (string)file_get_contents($tmpName);
		}

		return $content;
	}//end uploadedContent()

	/**
	 * The shared metadata, with the file's MIME type as its format when the upload gave one.
	 *
	 * @param array<string, mixed> $file     One normalised uploaded-file entry.
	 * @param array<string, mixed> $metadata The shared document metadata.
	 *
	 * @return array<string, mixed>
	 */
	private function uploadMetadata(array $file, array $metadata): array {
		$meta = $metadata;
		if (isset($file['type']) === true && $file['type'] !== '') {
			$meta['format'] = $file['type'];
		}

		return $meta;
	}//end uploadMetadata()

	/**
	 * Decode the shared metadata JSON body into an array.
	 *
	 * @param mixed $raw The raw metadata param (JSON string or array).
	 *
	 * @return array<string, mixed> The decoded metadata.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	#[Override]
	public function decodeMetadata(mixed $raw): array {
		if (is_array($raw) === true) {
			return $raw;
		}

		if (is_string($raw) === true && $raw !== '') {
			$decoded = json_decode($raw, true);
			if (is_array($decoded) === true) {
				return $decoded;
			}
		}

		return [];
	}//end decodeMetadata()

	/**
	 * Normalise the PHP uploaded-file structure into a flat list of files.
	 *
	 * @param mixed $uploaded The value returned by IRequest::getUploadedFile().
	 *
	 * @return array<int, array<string, mixed>> A list of single-file arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	#[Override]
	public function normaliseUploadedFiles(mixed $uploaded): array {
		if (is_array($uploaded) === false || isset($uploaded['name']) === false) {
			return [];
		}

		// Single-file shape: ['name' => 'x', 'tmp_name' => '/tmp/...'].
		if (is_array($uploaded['name']) === false) {
			return [$uploaded];
		}

		return self::multiFileRows(uploaded: $uploaded);
	}//end normaliseUploadedFiles()

	/**
	 * The multi-file shape (['name' => [...], 'tmp_name' => [...], ...]) as one array per file.
	 *
	 * @param array<string, mixed> $uploaded The upload, its fields keyed by file index.
	 *
	 * @return array<int, array<string, mixed>> A list of single-file arrays.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private static function multiFileRows(array $uploaded): array {
		$files = [];
		foreach (array_keys($uploaded['name']) as $index) {
			$files[] = [
				'name' => ($uploaded['name'][$index] ?? ''),
				'type' => ($uploaded['type'][$index] ?? ''),
				'tmp_name' => ($uploaded['tmp_name'][$index] ?? ''),
				'size' => ($uploaded['size'][$index] ?? 0),
			];
		}

		return $files;
	}//end multiFileRows()

	/**
	 * Detect executable uploads via extension and magic bytes.
	 *
	 * @param string $name The original filename.
	 * @param string $tmpName The temp path of the uploaded content.
	 *
	 * @return bool True when the file appears to be an executable.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 * @spec openspec/specs/document-redaction/spec.md#requirement-an-officer-can-upload-a-redacted-version-instead-req-drd-004
	 */
	#[Override]
	public function isExecutable(string $name, string $tmpName): bool {
		$extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
		if (in_array($extension, self::BLOCKED_EXTENSIONS, true) === true) {
			return true;
		}

		// MZ (PE/DOS), ELF (\x7fELF) and shell shebang.
		return $this->hasExecutableMagic(magic: self::leadingBytes(tmpName: $tmpName));
	}//end isExecutable()

	/**
	 * The first four bytes of the uploaded content, or '' when it cannot be read.
	 *
	 * @param string $tmpName The temp path of the uploaded content.
	 *
	 * @return string The bytes.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private static function leadingBytes(string $tmpName): string {
		if ($tmpName === '' || is_readable($tmpName) === false) {
			return '';
		}

		$handle = fopen($tmpName, 'rb');
		if ($handle === false) {
			return '';
		}

		$magic = (string)fread($handle, 4);
		fclose($handle);

		return $magic;
	}//end leadingBytes()

	/**
	 * Whether the leading bytes identify an executable format.
	 *
	 * @param string $magic The first four bytes of the uploaded file.
	 *
	 * @return bool True for a PE/DOS, ELF or shebang header.
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private function hasExecutableMagic(string $magic): bool {
		if (str_starts_with($magic, 'MZ') === true) {
			return true;
		}

		if (str_starts_with($magic, "\x7f" . 'ELF') === true) {
			return true;
		}

		return str_starts_with($magic, '#!');
	}//end hasExecutableMagic()
}//end class
