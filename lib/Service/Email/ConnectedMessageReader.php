<?php

/**
 * Dossiq ConnectedMessageReader.
 *
 * Reads one message a person connected to a case from Nextcloud Mail: its
 * headers, its source and its attachments. It names no `OCA\Mail` symbol:
 * NextcloudMailGateway hands it the account and Mail's manager (design D-1, one
 * file names Mail).
 *
 * The message is looked up as the person who connected it. Mail's
 * `getMessage($userId, $id)` only finds a message in that person's own
 * mailboxes, and the account must be theirs and hold the message's folder, so
 * a request naming somebody else's account or message reads nothing.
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

use Closure;
use Throwable;

/**
 * One connected message, read as the person who connected it.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
final class ConnectedMessageReader {

	/**
	 * The message, or null when the person may not read it or Mail cannot answer.
	 *
	 * @param ThreadingLookup $call          The account and Mail's manager.
	 * @param Closure         $clientFactory Resolves Mail's IMAP client factory: fn (): ?object.
	 * @param array{0: string, 1: int, 2: int} $wanted The user id, the account id and Mail's message id.
	 *
	 * @return array<string, mixed>|null Subject, from, to, sentAt, messageId, source and attachments; null when not theirs.
	 *
	 * @throws Throwable When Mail cannot find or read the message, for this user or at all.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function read(ThreadingLookup $call, Closure $clientFactory, array $wanted): ?array {
		[$userId, $accountId, $messageId] = $wanted;
		if ((string)$call->account->getUserId() !== $userId) {
			return null;
		}

		// Mail's own lookup finds only this user's messages; it throws for any other.
		$message = $call->manager->getMessage($userId, $messageId);
		$mailbox = $call->manager->getMailbox($userId, (int)$message->getMailboxId());
		if ((int)$mailbox->getAccountId() !== $accountId) {
			return null;
		}

		$source      = self::sourceOf(call: $call, subject: ['mailbox' => $mailbox, 'message' => $message, 'clientFactory' => $clientFactory]);
		$attachments = $call->manager->getMailAttachments($call->account, $mailbox, $message);

		return array_merge(self::headers(source: $source), ['source' => $source, 'attachments' => self::attachmentFiles(found: $attachments)]);
	}//end read()

	/**
	 * The raw source of a message, '' when Mail answers none.
	 *
	 * @param ThreadingLookup                                                $call    Mail's manager and the account.
	 * @param array{mailbox: object, message: object, clientFactory: Closure} $subject Mail's mailbox, the message in it
	 *                                                                                and what opens an IMAP client for the account.
	 *
	 * @return string The source.
	 */
	private static function sourceOf(ThreadingLookup $call, array $subject): string {
		['mailbox' => $mailbox, 'message' => $message, 'clientFactory' => $clientFactory] = $subject;
		$source = (new MailSourceReader())->read(
			connection: ['manager' => $call->manager, 'clientFactory' => $clientFactory, 'account' => $call->account],
			message: ['mailbox' => (string)$mailbox->getName(), 'uid' => (int)$message->getUid()]
		);

		if (is_string($source) === false) {
			return '';
		}

		return $source;
	}//end sourceOf()

	/**
	 * The subject, addresses, date and Message-ID a raw message carries.
	 *
	 * @param string $source The raw message.
	 *
	 * @return array{subject: string, from: string, to: string, sentAt: string, messageId: string}
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public static function headers(string $source): array {
		$headers = self::headerBlock(source: $source);
		$first   = static fn (string $name): string => self::firstValue(value: ($headers[$name] ?? ''));

		return [
			'subject' => $first('subject'),
			'from' => $first('from'),
			'to' => $first('to'),
			'sentAt' => self::utcTime(date: $first('date')),
			'messageId' => trim($first('message-id'), '<> '),
		];
	}//end headers()

	/**
	 * The decoded header block of a raw message, keyed by lower-case name.
	 *
	 * @param string $source The raw message.
	 *
	 * @return array<string, mixed> The headers.
	 */
	private static function headerBlock(string $source): array {
		$block   = preg_split('/\r?\n\r?\n/', $source, 2)[0] ?? '';
		$decoded = iconv_mime_decode_headers($block, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
		if (is_array($decoded) === false) {
			return [];
		}

		return array_change_key_case($decoded, CASE_LOWER);
	}//end headerBlock()

	/**
	 * A header's value, the first one when the header repeats.
	 *
	 * @param mixed $value The decoded value.
	 *
	 * @return string The value, trimmed.
	 */
	private static function firstValue(mixed $value): string {
		if (is_array($value) === true) {
			$value = (string)($value[0] ?? '');
		}

		return trim((string)$value);
	}//end firstValue()

	/**
	 * A Date header as an ISO 8601 UTC time.
	 *
	 * @param string $date The Date header.
	 *
	 * @return string The time, or '' when the header cannot be read.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private static function utcTime(string $date): string {
		$time = strtotime($date);
		if ($time === false) {
			return '';
		}

		return gmdate('Y-m-d\TH:i:s\Z', $time);
	}//end utcTime()

	/**
	 * Mail's attachment objects as name, type and bytes; ones without bytes are left out.
	 *
	 * @param mixed $found What getMailAttachments() answered.
	 *
	 * @return array<int, array{name: string, mimeType: string, content: string}>
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public static function attachmentFiles(mixed $found): array {
		if (is_array($found) === false) {
			return [];
		}

		$files = [];
		foreach ($found as $attachment) {
			$file = self::fileOf(attachment: $attachment);
			if ($file !== null) {
				$files[] = $file;
			}
		}

		return $files;
	}//end attachmentFiles()

	/**
	 * One attachment as a file with its name, type and content, or null without content.
	 *
	 * @param mixed $attachment What the mail app returned for one attachment.
	 *
	 * @return array{name: string, mimeType: string, content: string}|null The file.
	 */
	private static function fileOf(mixed $attachment): ?array {
		if (is_object($attachment) === false || method_exists($attachment, 'getContent') === false) {
			return null;
		}

		$content = (string)$attachment->getContent();
		if ($content === '') {
			return null;
		}

		return [
			'name'     => self::textOf(attachment: $attachment, method: 'getName'),
			'mimeType' => self::textOf(attachment: $attachment, method: 'getType'),
			'content'  => $content,
		];
	}//end fileOf()

	/**
	 * What an attachment's getter returns as text, or '' when it has no such getter.
	 *
	 * @param object $attachment The attachment.
	 * @param string $method     The getter's name.
	 *
	 * @return string The text.
	 */
	private static function textOf(object $attachment, string $method): string {
		if (method_exists($attachment, $method) === false) {
			return '';
		}

		return (string)$attachment->$method();
	}//end textOf()
}//end class
