<?php

/**
 * Dossiq ConnectedMailFiling.
 *
 * Files a mail a person connected to a case from Nextcloud Mail: the message
 * itself (`.eml`) and each of its attachments become incoming documents of the
 * case, through the same writer as an upload on the case's Documents tab (a
 * file in the case's folder, a document record and its join to the case), with
 * the sender as correspondent when a party of the case holds that address.
 *
 * The person is the one who connected it: the message is read as them, so a
 * mail reference naming somebody else's account or message files nothing.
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

use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentsServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A connected mail, filed on its case with its attachments.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class ConnectedMailFiling {

	/**
	 * The document type of the message itself, by name: the catalogue row of that name, or the name.
	 *
	 * @var string
	 */
	public const MESSAGE_TYPE = 'E-mail';

	/**
	 * The document type of an attachment, by name.
	 *
	 * @var string
	 */
	public const ATTACHMENT_TYPE = 'Bijlage';

	/**
	 * Constructor.
	 *
	 * @param MailGatewayInterface $mail           Reads the message as the person who connected it.
	 * @param CaseDocumentsServiceInterface $documents      Writes a document onto a case, as an upload does.
	 * @param CorrespondentWriter  $correspondents The party of the case that holds the sender's address.
	 * @param DocumentTypeResolver $types          The catalogue row of a document type name.
	 * @param LoggerInterface      $logger         Logger.
	 */
	public function __construct(
		private readonly MailGatewayInterface $mail,
		private readonly CaseDocumentsServiceInterface $documents,
		private readonly CorrespondentWriter $correspondents,
		private readonly DocumentTypeResolver $types,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The account id and Mail's message id a link reference names, or null for anything else.
	 *
	 * The Mail panel connects a mail as `<accountId>/<messageId>`.
	 *
	 * @param string $reference The linked mail id.
	 *
	 * @return array{0: int, 1: int}|null
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public static function parseReference(string $reference): ?array {
		if (preg_match('#^(\d+)/(\d+)$#', trim($reference), $match) !== 1) {
			return null;
		}

		return [(int)$match[1], (int)$match[2]];
	}//end parseReference()

	/**
	 * File one connected mail on a case.
	 *
	 * @param string $caseId    The case uuid.
	 * @param string $reference The linked mail id, `<accountId>/<messageId>`.
	 * @param string $userId    The person who connected it.
	 *
	 * @return array{filed: bool, files: int, reason: string}
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function fileOnCase(string $caseId, string $reference, string $userId): array {
		$ids = self::parseReference(reference: $reference);
		if ($ids === null || $caseId === '' || $userId === '') {
			return ['filed' => false, 'files' => 0, 'reason' => 'not a mail reference'];
		}

		$message = $this->readMessage(mail: ['caseId' => $caseId, 'reference' => $reference, 'userId' => $userId], ids: $ids);
		if (is_string($message) === true) {
			return ['filed' => false, 'files' => 0, 'reason' => $message];
		}

		return ['filed' => true, 'files' => $this->storeFiles(caseId: $caseId, message: $message), 'reason' => ''];
	}//end fileOnCase()

	/**
	 * Read the connected mail as the person who connected it, or say why it cannot be filed.
	 *
	 * @param array{caseId: string, reference: string, userId: string} $mail The case uuid (for the log line), the linked mail id and who connected it.
	 * @param int[]                                                    $ids  The account id and message id the reference names.
	 *
	 * @return array<string, mixed>|string The message, or the reason it is not filed.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function readMessage(array $mail, array $ids): array|string {
		['caseId' => $caseId, 'reference' => $reference, 'userId' => $userId] = $mail;
		[$accountId, $messageId] = $ids;
		try {
			$message = $this->mail->connectedMessage(userId: $userId, accountId: $accountId, messageId: $messageId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a connected mail could not be read from Mail, so it is not filed',
				['case' => $caseId, 'mail' => $reference, 'error' => $e->getMessage()]
			);
			return 'Mail could not read the message';
		}

		return $message ?? 'the message is not readable as the person who connected it';
	}//end readMessage()

	/**
	 * Write the message and its attachments as incoming documents of the case.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $message The message the gateway read.
	 *
	 * @return integer How many documents were written.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function storeFiles(string $caseId, array $message): int {
		$common = $this->commonMetadata(caseId: $caseId, message: $message);
		$stored = 0;
		foreach ($this->filesOf(message: $message) as [$name, $content, $metadata]) {
			if ($this->storeOne(caseId: $caseId, file: [$name, $content, array_merge($common, $metadata)]) === true) {
				$stored++;
			}
		}

		return $stored;
	}//end storeFiles()

	/**
	 * The metadata every file of the message carries: incoming e-mail, its day, and the sending party when the case has one.
	 *
	 * @param string               $caseId  The case uuid.
	 * @param array<string, mixed> $message The message the gateway read.
	 *
	 * @return array<string, mixed> The shared metadata.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function commonMetadata(string $caseId, array $message): array {
		$common = [
			'direction' => 'incoming',
			'keywords' => ['email'],
			'creatiedatum' => self::day(sentAt: $message['sentAt']),
		];
		$sender = $this->correspondents->partyHolding(caseId: $caseId, address: self::address(header: $message['from']));
		if ($sender !== '') {
			$common['sender'] = $sender;
		}

		return $common;
	}//end commonMetadata()

	/**
	 * The files of the message: its source when it has one, then each attachment.
	 *
	 * @param array<string, mixed> $message The message the gateway read.
	 *
	 * @return array<int, array{0: string, 1: string, 2: array<string, mixed>}> Name, content and own metadata per file.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function filesOf(array $message): array {
		$files = [];
		if ($message['source'] !== '') {
			$files[] = $this->messageFile(message: $message);
		}

		foreach ($message['attachments'] as $index => $attachment) {
			$files[] = $this->attachmentFile(attachment: $attachment, index: $index, subject: $message['subject']);
		}

		return $files;
	}//end filesOf()

	/**
	 * File one document on the case; a failure is logged and answers false.
	 *
	 * @param string                                          $caseId The case uuid.
	 * @param array{0: string, 1: string, 2: array<string, mixed>} $file   Name, content and metadata.
	 *
	 * @return bool Whether the file was stored.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function storeOne(string $caseId, array $file): bool {
		[$name, $content, $metadata] = $file;
		try {
			$this->documents->uploadDocument(caseId: $caseId, fileName: $name, content: $content, metadata: $metadata);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: a file of a connected mail could not be filed on its case',
				['case' => $caseId, 'file' => $name, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end storeOne()

	/**
	 * The message itself as a document: its name, bytes and metadata.
	 *
	 * @param array<string, mixed> $message The message the gateway read.
	 *
	 * @return array{0: string, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function messageFile(array $message): array {
		$name = self::fileName(name: $message['subject'], fallback: 'mail', extension: 'eml');

		return [
			$name,
			$message['source'],
			[
				'title' => self::orElse(value: $message['subject'], fallback: $name),
				'format' => 'message/rfc822',
				'description' => $message['from'],
				'informatieobjecttype' => $this->type(name: self::MESSAGE_TYPE),
			],
		];
	}//end messageFile()

	/**
	 * One attachment as a document: its name, bytes and metadata.
	 *
	 * @param array<string, string> $attachment The attachment: name, mimeType, content.
	 * @param integer               $index      Its position, for a name when it has none.
	 * @param string                $subject    The message's subject, as the description.
	 *
	 * @return array{0: string, 1: string, 2: array<string, mixed>}
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function attachmentFile(array $attachment, int $index, string $subject): array {
		$name = self::fileName(name: $attachment['name'], fallback: 'attachment-' . ($index + 1), extension: '');

		return [
			$name,
			$attachment['content'],
			[
				'title' => $name,
				'format' => self::orElse(value: $attachment['mimeType'], fallback: 'application/octet-stream'),
				'description' => $subject,
				'informatieobjecttype' => $this->type(name: self::ATTACHMENT_TYPE),
			],
		];
	}//end attachmentFile()

	/**
	 * The value, or the fallback when the value is empty.
	 *
	 * @param string $value    The value.
	 * @param string $fallback What an empty value reads as.
	 *
	 * @return string The value or the fallback.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private static function orElse(string $value, string $fallback): string {
		if ($value === '') {
			return $fallback;
		}

		return $value;
	}//end orElse()

	/**
	 * The catalogue row of a document type name, or the name when the catalogue has none.
	 *
	 * @param string $name The type name.
	 *
	 * @return string The type reference.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function type(string $name): string {
		$type = $this->types->resolve(name: $name);
		if ($type === '') {
			return $name;
		}

		return $type;
	}//end type()

	/**
	 * The day a message was sent, today when it carries no date.
	 *
	 * @param string $sentAt The sent time, ISO 8601, or ''.
	 *
	 * @return string The day, `Y-m-d`.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private static function day(string $sentAt): string {
		return (new MailDocumentNames())->day(sentAt: $sentAt);
	}//end day()

	/**
	 * The bare address in a From header, or the header itself when it holds none.
	 *
	 * @param string $header The header value, such as `Jan <jan@example.nl>`.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public static function address(string $header): string {
		if (preg_match('/<([^<>@\s]+@[^<>\s]+)>/', $header, $match) === 1) {
			return $match[1];
		}

		return trim($header);
	}//end address()

	/**
	 * A file name safe for a folder: no path separators or control characters, never empty.
	 *
	 * @param string $name      The name the mail gives.
	 * @param string $fallback  The name when it gives none.
	 * @param string $extension An extension to add, '' to keep the name's own.
	 *
	 * @return string The file name.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public static function fileName(string $name, string $fallback, string $extension): string {
		return (new MailDocumentNames())->fileName(name: $name, fallback: $fallback, extension: $extension);
	}//end fileName()
}//end class
