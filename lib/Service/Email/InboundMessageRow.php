<?php

/**
 * Dossiq Inbound Message Row
 *
 * Builds the intake's message from the row a mail gateway hands over: the row's
 * own account and folder win over the ones the caller knows, `messageId` wins
 * over `mailMessageId`, and header names are lower-cased so a filter never
 * misses `Auto-Submitted` because a gateway spelled it differently.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

/**
 * Reads a gateway row into an {@see InboundMessage}. Holds no state.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
final class InboundMessageRow {

	/**
	 * Build a message from the row a gateway hands over.
	 *
	 * @param array<string, mixed> $row       The normalised row.
	 * @param integer              $accountId The account, when the row omits it.
	 * @param string               $mailbox   The folder, when the row omits it.
	 *
	 * @return InboundMessage The message.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function message(array $row, int $accountId = 0, string $mailbox = ''): InboundMessage {
		return new InboundMessage(
			accountId: (int)($row['accountId'] ?? $accountId),
			mailbox: (string)($row['mailbox'] ?? $mailbox),
			uid: (int)($row['uid'] ?? 0),
			fields: $this->fields(row: $row),
		);
	}//end message()

	/**
	 * The message fields the row carries, each empty when the row omits it.
	 *
	 * @param array<string, mixed> $row The normalised row.
	 *
	 * @return array<string, mixed> The fields the message constructor takes.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function fields(array $row): array {
		return [
			'messageId' => (string)($row['messageId'] ?? ($row['mailMessageId'] ?? '')),
			'subject' => (string)($row['subject'] ?? ''),
			'from' => (string)($row['from'] ?? ''),
			'to' => (string)($row['to'] ?? ''),
			'sentAt' => (string)($row['sentAt'] ?? ''),
			'headers' => $this->headers(row: $row),
			'source' => (string)($row['source'] ?? ''),
		];
	}//end fields()

	/**
	 * The row's headers, keyed by lower-case name; none when the row carries no list.
	 *
	 * @param array<string, mixed> $row The normalised row.
	 *
	 * @return array<string, string> The headers.
	 */
	private function headers(array $row): array {
		$headers = [];
		$raw = ($row['headers'] ?? []);
		if (is_array($raw) === true) {
			foreach ($raw as $name => $value) {
				$headers[strtolower((string)$name)] = (string)$value;
			}
		}

		return $headers;
	}//end headers()
}//end class
