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
 * @spec openspec/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectAddress;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentsServiceInterface;

/**
 * The message an intake accepted, as a document on its case.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class InboundMessageDocument {

	/**
	 * The document type name of a filed message, as for a mail connected from Mail.
	 */
	public const MESSAGE_TYPE = 'E-mail';

	/**
	 * Constructor.
	 *
	 * @param CaseDocumentsServiceInterface $documents The writer that makes the file, its informatieobject and the case join.
	 * @param DocumentTypeResolver $types The document type catalogue lookup.
	 * @param MailDocumentNames $names How a filed mail is named and dated.
	 * @param InformatieobjectAddress $addresses The address a case document link names.
	 */
	public function __construct(
		private readonly CaseDocumentsServiceInterface $documents,
		private readonly DocumentTypeResolver $types,
		private readonly MailDocumentNames $names,
		private readonly InformatieobjectAddress $addresses,
	) {
	}//end __construct()

	/**
	 * File the message's source on the case as an incoming `E-mail` document.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<string, mixed> $metadata The message: `source`, `subject`, `from`, `sentAt`.
	 * @param string $sender The party the message came from, or ''.
	 *
	 * @return string The informatieobject's address (a URI ending in its id), or '' when the message has no source to file.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function file(string $caseId, array $metadata, string $sender): string {
		$source = (string)($metadata['source'] ?? '');
		if ($caseId === '' || $source === '') {
			return '';
		}

		$subject = trim((string)($metadata['subject'] ?? ''));
		$name = $this->names->fileName(name: $subject, fallback: 'mail', extension: 'eml');
		$title = $subject;
		if ($title === '') {
			$title = $name;
		}

		$document = $this->documentMetadata(metadata: $metadata, names: ['title' => $title, 'sender' => $sender]);
		$summary  = $this->documents->uploadDocument(caseId: $caseId, fileName: $name, content: $source, metadata: $document);

		return $this->addresses->forId(id: (string)($summary['id'] ?? ''));
	}//end file()

	/**
	 * The document metadata of an incoming message: title, format, sender, date and document type.
	 *
	 * @param array<string, mixed> $metadata The message metadata.
	 * @param array{title: string, sender: string} $names The document title and the party the message came from, or ''.
	 *
	 * @return array<string, mixed> The metadata.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function documentMetadata(array $metadata, array $names): array {
		$document = [
			'title' => $names['title'],
			'format' => 'message/rfc822',
			'description' => (string)($metadata['from'] ?? ''),
			'direction' => 'incoming',
			'keywords' => ['email'],
			'creatiedatum' => $this->names->day(sentAt: (string)($metadata['sentAt'] ?? '')),
			'informatieobjecttype' => $this->type(),
		];
		if ($names['sender'] !== '') {
			$document['sender'] = $names['sender'];
		}

		return $document;
	}//end documentMetadata()

	/**
	 * The `E-mail` type's catalogue id, or its name when the catalogue has none.
	 *
	 * @return string The type.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function type(): string {
		$type = $this->types->resolve(name: self::MESSAGE_TYPE);
		if ($type === '') {
			return self::MESSAGE_TYPE;
		}

		return $type;
	}//end type()
}//end class
