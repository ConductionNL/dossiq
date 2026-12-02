<?php

/**
 * Dossiq Mail Document Names
 *
 * The file name and the day a mail filed on a case is stored under, shared by
 * every road that files a mail as a case document.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

/**
 * How a filed mail and its attachments are named and dated.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class MailDocumentNames {

	/**
	 * Longest file name kept, before the extension.
	 */
	public const NAME_LENGTH = 120;

	/**
	 * A file name safe for a folder: no path separators or control characters, never empty.
	 *
	 * @param string $name      The name the mail gives.
	 * @param string $fallback  The name when it gives none.
	 * @param string $extension An extension to add, '' to keep the name's own.
	 *
	 * @return string The file name.
	 *
	 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function fileName(string $name, string $fallback, string $extension): string {
		$clean = trim((string)preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $name), " .\t");
		$clean = trim((string)preg_replace('/\s+/u', ' ', $clean));
		if ($clean === '') {
			$clean = $fallback;
		}

		$clean = mb_substr($clean, 0, self::NAME_LENGTH);
		if ($extension === '') {
			return $clean;
		}

		return $clean . '.' . $extension;
	}//end fileName()

	/**
	 * The day a message was sent, today when it carries no date.
	 *
	 * @param string $sentAt The sent time, or ''.
	 *
	 * @return string The day, `Y-m-d`.
	 *
	 * @spec openspec/changes/file-a-mail-on-an-existing-case/specs/case-email-integration/spec.md
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function day(string $sentAt): string {
		$time = strtotime($sentAt);
		if ($sentAt === '' || $time === false) {
			return date('Y-m-d');
		}

		return gmdate('Y-m-d', $time);
	}//end day()
}//end class
