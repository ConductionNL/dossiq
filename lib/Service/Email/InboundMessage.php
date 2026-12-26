<?php

/**
 * Dossiq Inbound Message
 *
 * One message as intake sees it: where it sits in the mailbox, the handful of
 * headers every filter reads, and its raw source when something needs to read a
 * header nobody normalised.
 *
 * Held as a value object rather than the loose array the old poller passed
 * around, because a filter that reads `$message['subject']` on a row that spells
 * it `Subject` fails silently and answers `pass`. A filter that cannot see a
 * header it needs must say so, and a typed accessor is what makes that possible.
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
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

/**
 * A message on its way through the intake pipeline.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class InboundMessage {

	/**
	 * The message id.
	 *
	 * @var string
	 */
	public readonly string $messageId;

	/**
	 * The subject.
	 *
	 * @var string
	 */
	public readonly string $subject;

	/**
	 * The sender address.
	 *
	 * @var string
	 */
	public readonly string $from;

	/**
	 * The recipient address.
	 *
	 * @var string
	 */
	public readonly string $to;

	/**
	 * When the sender says they sent it.
	 *
	 * @var string
	 */
	public readonly string $sentAt;

	/**
	 * Header name (lowercased) to value.
	 *
	 * @var array<string, string>
	 */
	public readonly array $headers;

	/**
	 * The raw source, or '' when unread.
	 *
	 * @var string
	 */
	public readonly string $source;

	/**
	 * Constructor.
	 *
	 * @param integer             $accountId The mail account it arrived on.
	 * @param string              $mailbox   The folder it sits in.
	 * @param integer             $uid       Its uid in that folder.
	 * @param array<string,mixed> $fields    Optional fields by name: messageId, subject, from, to, sentAt (strings),
	 *                                       headers (name to value) and source (the raw source).
	 */
	public function __construct(
		public readonly int $accountId,
		public readonly string $mailbox,
		public readonly int $uid,
		array $fields = [],
	) {
		$this->messageId = (string)($fields['messageId'] ?? '');
		$this->subject = (string)($fields['subject'] ?? '');
		$this->from = (string)($fields['from'] ?? '');
		$this->to = (string)($fields['to'] ?? '');
		$this->sentAt = (string)($fields['sentAt'] ?? '');
		$this->headers = (array)($fields['headers'] ?? []);
		$this->source = (string)($fields['source'] ?? '');
	}//end __construct()

	/**
	 * The same message with its raw source read in.
	 *
	 * Headers parsed from the source are merged UNDER the ones already present,
	 * so a gateway that normalised a header keeps the last word on it.
	 *
	 * @param string $source The raw message source.
	 *
	 * @return self A new message carrying the source.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function withSource(string $source): self {
		return new self(
			accountId: $this->accountId,
			mailbox: $this->mailbox,
			uid: $this->uid,
			fields: $this->fieldsWithSource(source: $source),
		);
	}//end withSource()

	/**
	 * This message's fields with the source and the headers parsed from it.
	 *
	 * @param string $source The raw message source.
	 *
	 * @return array<string, mixed> The fields the constructor takes.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function fieldsWithSource(string $source): array {
		$headers = array_merge(self::parseHeaders(source: $source), $this->headers);

		return [
			'messageId' => $this->messageId,
			'subject' => $this->subject,
			'from' => self::firstFilled(value: $this->from, fallback: ($headers['from'] ?? '')),
			'to' => self::firstFilled(value: $this->to, fallback: ($headers['to'] ?? '')),
			'sentAt' => $this->sentAt,
			'headers' => $headers,
			'source' => $source,
		];
	}//end fieldsWithSource()

	/**
	 * The value, or the fallback when the value is empty.
	 *
	 * Mail 5's message table carries no sender or recipient, so a row from it
	 * leaves both empty and the source's From and To headers name them.
	 *
	 * @param string $value    The value the row carried.
	 * @param string $fallback The header value.
	 *
	 * @return string The value to keep.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private static function firstFilled(string $value, string $fallback): string {
		if (trim($value) !== '') {
			return $value;
		}

		return trim($fallback);
	}//end firstFilled()

	/**
	 * One header, case-insensitively.
	 *
	 * @param string $name The header name.
	 *
	 * @return string The value, or '' when the message does not carry it.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function header(string $name): string {
		return ($this->headers[strtolower($name)] ?? '');
	}//end header()

	/**
	 * Whether the message carries a header at all.
	 *
	 * Distinct from an empty value on purpose: `Auto-Submitted:` present and
	 * empty is a malformed message, not an absent claim.
	 *
	 * @param string $name The header name.
	 *
	 * @return boolean True when the header is present.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function hasHeader(string $name): bool {
		return array_key_exists(strtolower($name), $this->headers);
	}//end hasHeader()

	/**
	 * The bare sender address, without a display name or angle brackets.
	 *
	 * @return string The address, lowercased, or '' when there is none.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function senderAddress(): string {
		return (new MailAddress())->bare(value: $this->from);
	}//end senderAddress()

	/**
	 * The message ids this message claims to be a reply to.
	 *
	 * `In-Reply-To` first, then every id in `References`, de-duplicated and
	 * stripped of angle brackets.
	 *
	 * @return array<int, string> The referenced ids, possibly empty.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function referencedMessageIds(): array {
		$raw = trim($this->header(name: 'in-reply-to') . ' ' . $this->header(name: 'references'));
		if ($raw === '') {
			return [];
		}

		if (preg_match_all('/<([^<>\s]+)>/', $raw, $matches) === 0) {
			// A sender that omitted the angle brackets still made a claim.
			$bare = preg_split('/\s+/', $raw);
			if ($bare === false) {
				return [];
			}

			return array_values(array_unique(array_filter($bare)));
		}

		return array_values(array_unique($matches[1]));
	}//end referencedMessageIds()

	/**
	 * The row the intake log stores for this message.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function toArray(): array {
		return [
			'accountId' => $this->accountId,
			'mailbox' => $this->mailbox,
			'uid' => $this->uid,
			'messageId' => $this->messageId,
			'mailMessageId' => $this->messageId,
			'subject' => $this->subject,
			'from' => $this->from,
			'to' => $this->to,
			'sentAt' => $this->sentAt,
		];
	}//end toArray()

	/**
	 * Parse the header block off a raw message source.
	 *
	 * Folded continuation lines are joined, and a header repeated more than
	 * once keeps every value joined by a newline, because
	 * `Authentication-Results` legitimately repeats per checking host and
	 * keeping only the last one would read one relay's verdict as the whole
	 * chain's.
	 *
	 * @param string $source The raw source.
	 *
	 * @return array<string, string> Lowercased header name to value.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private static function parseHeaders(string $source): array {
		$normalised = str_replace(["\r\n", "\r"], "\n", $source);
		$split = explode("\n\n", $normalised, 2);
		$block = $split[0];

		// Unfold: a line starting with whitespace continues the one above it.
		$unfolded = preg_replace('/\n[ \t]+/', ' ', $block);
		if (is_string($unfolded) === false) {
			return [];
		}

		return self::headersOf(unfolded: $unfolded);
	}//end parseHeaders()

	/**
	 * The headers of an unfolded header block, a repeated one keeping every value.
	 *
	 * @param string $unfolded The header block, one header per line.
	 *
	 * @return array<string, string> Lowercased header name to value.
	 */
	private static function headersOf(string $unfolded): array {
		$headers = [];
		foreach (explode("\n", $unfolded) as $line) {
			$header = self::headerOf(line: $line);
			if ($header === null) {
				continue;
			}

			$headers = self::withHeader(headers: $headers, header: $header);
		}

		return $headers;
	}//end headersOf()

	/**
	 * The headers with one more; a repeated header keeps every value, one per line.
	 *
	 * @param array<string, string> $headers The headers read so far.
	 * @param array{string, string} $header  The lowercased name and the value.
	 *
	 * @return array<string, string> The headers.
	 */
	private static function withHeader(array $headers, array $header): array {
		[$name, $value] = $header;
		if (array_key_exists($name, $headers) === true) {
			$headers[$name] .= "\n" . $value;
			return $headers;
		}

		$headers[$name] = $value;
		return $headers;
	}//end withHeader()

	/**
	 * One header line split into its lowercased name and its value.
	 *
	 * @param string $line The header line.
	 *
	 * @return array{0: string, 1: string}|null The name and value, or null when the line names no header.
	 */
	private static function headerOf(string $line): array|null {
		$position = strpos($line, ':');
		if ($position === false || $position === 0) {
			return null;
		}

		$name = strtolower(trim(substr($line, 0, $position)));
		$value = trim(substr($line, ($position + 1)));

		return [$name, $value];
	}//end headerOf()
}//end class
