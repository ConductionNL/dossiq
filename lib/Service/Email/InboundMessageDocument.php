<?php

/**
 * Dossiq Inbound Message Document
 *
 * Files the raw source of a message the intake accepted on its case as an
 * incoming `E-mail` document, the way the Documents tab files an upload.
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

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocumentsService;

/**
 * The message an intake accepted, as a document on its case.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class InboundMessageDocument {

	/**
	 * The document type name of a filed message.
	 */
	public const MESSAGE_TYPE = 'E-mail';

	/**
	 * Longest file name kept from a subject, before the extension.
	 */
	private const NAME_LENGTH = 120;

	/**
	 * Constructor.
	 *
	 * @param CaseDocumentsService $documents The writer that makes the file, its informatieobject and the case join.
	 * @param DocumentTypeResolver $types     The document type catalogue lookup.
	 */
	public function __construct(
		private readonly CaseDocumentsService $documents,
		private readonly DocumentTypeResolver $types,
	) {
	}//end __construct()

	/**
	 * File the message's source on the case as an incoming `E-mail` document.
	 *
	 * @param string               $caseId   The case UUID.
	 * @param array<string, mixed> $metadata The message: `source`, `subject`, `from`, `sentAt`.
	 * @param string               $sender   The party the message came from, or ''.
	 *
	 * @return string The informatieobject id, or '' when the message has no source to file.
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function file(string $caseId, array $metadata, string $sender): string {
		$source = (string)($metadata['source'] ?? '');
		if ($caseId === '' || $source === '') {
			return '';
		}

		$subject = trim((string)($metadata['subject'] ?? ''));
		$name = self::fileName(subject: $subject);
		$title = $subject;
		if ($title === '') {
			$title = $name;
		}

		$document = [
			'title' => $title,
			'format' => 'message/rfc822',
			'description' => (string)($metadata['from'] ?? ''),
			'direction' => 'incoming',
			'keywords' => ['email'],
			'creatiedatum' => self::day(sentAt: (string)($metadata['sentAt'] ?? '')),
			'informatieobjecttype' => $this->type(),
		];
		if ($sender !== '') {
			$document['sender'] = $sender;
		}

		$summary = $this->documents->uploadDocument(caseId: $caseId, fileName: $name, content: $source, metadata: $document);

		return (string)($summary['id'] ?? '');
	}//end file()

	/**
	 * The `E-mail` type's catalogue id, or its name when the catalogue has none.
	 *
	 * @return string The type.
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	private function type(): string {
		$type = $this->types->resolve(name: self::MESSAGE_TYPE);
		if ($type === '') {
			return self::MESSAGE_TYPE;
		}

		return $type;
	}//end type()

	/**
	 * A file name for the message: its subject without characters a file name cannot hold.
	 *
	 * @param string $subject The subject.
	 *
	 * @return string The file name, ending in `.eml`.
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public static function fileName(string $subject): string {
		$clean = (string)preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $subject);
		$clean = trim((string)preg_replace('/\s+/u', ' ', $clean), " .\t");
		if ($clean === '') {
			$clean = 'mail';
		}

		return mb_substr($clean, 0, self::NAME_LENGTH) . '.eml';
	}//end fileName()

	/**
	 * The day the message was sent, else today.
	 *
	 * @param string $sentAt The Date header or timestamp.
	 *
	 * @return string The day as Y-m-d.
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	private static function day(string $sentAt): string {
		$time = strtotime($sentAt);
		if ($sentAt === '' || $time === false) {
			return date('Y-m-d');
		}

		return gmdate('Y-m-d', $time);
	}//end day()
}//end class
