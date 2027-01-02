<?php

/**
 * Dossiq ExecutableContentCheck.
 *
 * The one test for executable content in a case dossier. It screens both the
 * file extension and the leading magic bytes, so renaming an .exe does not get
 * it past the gate. The upload route (DossierUploadHandler) and the folder
 * projection (DocumentProjectionService) both ask it, so a file is refused the
 * same way whichever way it arrives (REQ-ZAK-005c).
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
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCP\Files\File;
use Throwable;

/**
 * Tells whether a file's name or first bytes mark it as an executable.
 *
 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
 */
final class ExecutableContentCheck {
	/**
	 * File extensions rejected outright as executable content.
	 *
	 * @var string[]
	 */
	private const BLOCKED_EXTENSIONS = ['exe', 'bat', 'cmd', 'com', 'msi', 'scr', 'sh', 'php', 'phar', 'dll'];

	/**
	 * How many leading bytes the magic test reads.
	 */
	private const MAGIC_LENGTH = 4;

	/**
	 * Whether a file with this name and these leading bytes is an executable.
	 *
	 * @param string $name The file name.
	 * @param string $leadingBytes The first bytes of its content ('' when unknown).
	 *
	 * @return bool True for a blocked extension or a PE/DOS, ELF or shebang header.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 */
	public function isExecutable(string $name, string $leadingBytes): bool {
		if ($this->hasBlockedExtension(name: $name) === true) {
			return true;
		}

		// MZ (PE/DOS), ELF (\x7fELF) and shell shebang.
		if (str_starts_with($leadingBytes, 'MZ') === true) {
			return true;
		}

		if (str_starts_with($leadingBytes, "\x7f" . 'ELF') === true) {
			return true;
		}

		return str_starts_with($leadingBytes, '#!');
	}//end isExecutable()

	/**
	 * Whether a file name carries a blocked executable extension.
	 *
	 * @param string $name The file name.
	 *
	 * @return bool True for a blocked extension.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 */
	public function hasBlockedExtension(string $name): bool {
		$extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));

		return in_array($extension, self::BLOCKED_EXTENSIONS, true);
	}//end hasBlockedExtension()

	/**
	 * Whether the uploaded file at a temp path is an executable.
	 *
	 * @param string $name The original file name.
	 * @param string $path The temp path of the uploaded content.
	 *
	 * @return bool True when the file appears to be an executable.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 */
	public function isExecutableUpload(string $name, string $path): bool {
		return $this->isExecutable(name: $name, leadingBytes: self::leadingBytesOfPath(path: $path));
	}//end isExecutableUpload()

	/**
	 * Whether a stored Nextcloud file is an executable.
	 *
	 * @param File $file The file node.
	 *
	 * @return bool True when the file appears to be an executable.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md#requirement-req-zak-005-upload-must-present-a-metadata-dialog-and-require-informatieobjecttype-and-vertrouwelijkheidaanduiding
	 */
	public function isExecutableFile(File $file): bool {
		// A text file is no binary: plain text may start with "MZ" or "#!" and be a document, so only its extension counts.
		if (str_starts_with(strtolower($file->getMimeType()), 'text/') === true) {
			return $this->hasBlockedExtension(name: $file->getName());
		}

		return $this->isExecutable(name: $file->getName(), leadingBytes: self::leadingBytesOfFile(file: $file));
	}//end isExecutableFile()

	/**
	 * The first bytes at a local path, or '' when it cannot be read.
	 *
	 * @param string $path The local path.
	 *
	 * @return string The bytes.
	 */
	private static function leadingBytesOfPath(string $path): string {
		if ($path === '' || is_readable($path) === false) {
			return '';
		}

		$handle = fopen($path, 'rb');
		if ($handle === false) {
			return '';
		}

		$magic = (string)fread($handle, self::MAGIC_LENGTH);
		fclose($handle);

		return $magic;
	}//end leadingBytesOfPath()

	/**
	 * The first bytes of a file node, or '' when it cannot be read.
	 *
	 * @param File $file The file node.
	 *
	 * @return string The bytes.
	 */
	private static function leadingBytesOfFile(File $file): string {
		try {
			$handle = $file->fopen('rb');
		} catch (Throwable) {
			return '';
		}

		if (is_resource($handle) === false) {
			return '';
		}

		$magic = (string)fread($handle, self::MAGIC_LENGTH);
		fclose($handle);

		return $magic;
	}//end leadingBytesOfFile()
}//end class
