<?php

/**
 * Dossiq Mail Gateway Contract
 *
 * The mail-shaped things intake needs, named in dossiq's own vocabulary so that
 * nothing outside {@see \OCA\Dossiq\Service\Email\NextcloudMailGateway} has to
 * know which app provides them.
 *
 * Nextcloud Mail publishes no `OCP` interface, so every symbol dossiq reaches
 * for there is another app's internal API and a Mail release can move it
 * (design D-1). This interface is the seam that keeps the blast radius at one
 * file: the pipeline, the verdicts and the actions depend on this contract, the
 * gateway depends on Mail, and a test supplies a fake.
 *
 * Every method fails soft. An instance without the Mail app answers "nothing"
 * rather than throwing, because intake runs on a cron and a throw there is an
 * outage nobody sees.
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
 * What dossiq asks a mail app for.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 */
interface MailGatewayInterface {

	/**
	 * Whether a mail app is installed and answering.
	 *
	 * @return boolean True when intake can read messages.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function isAvailable(): bool;

	/**
	 * The mail accounts an administrator can choose between.
	 *
	 * @return array<int, array{id: int, name: string, email: string}> The accounts.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function accounts(): array;

	/**
	 * The folders of one account.
	 *
	 * @param integer $accountId The account.
	 *
	 * @return array<int, string> The folder names.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function mailboxes(int $accountId): array;

	/**
	 * The unprocessed messages waiting in one folder.
	 *
	 * @param integer $accountId The account.
	 * @param string  $mailbox   The folder.
	 * @param integer $limit     How many at most.
	 *
	 * @return array<int, array<string, mixed>> Normalised message rows.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function messages(int $accountId, string $mailbox, int $limit): array;

	/**
	 * The raw source of a message, headers included.
	 *
	 * @param integer $accountId The account.
	 * @param string  $mailbox   The folder.
	 * @param integer $uid       The message uid.
	 *
	 * @return string The source, or '' when it cannot be read.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function source(int $accountId, string $mailbox, int $uid): string;

	/**
	 * Whether this account holds a message with that id.
	 *
	 * The threading check rests on this and nothing else: only the account that
	 * sent a message knows it sent it.
	 *
	 * @param integer $accountId The account.
	 * @param string  $messageId The RFC 5322 message id, angle brackets optional.
	 *
	 * @return boolean True only when the account really holds it.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function holdsMessageId(int $accountId, string $messageId): bool;

	/**
	 * File a message in another folder of the same account.
	 *
	 * @param integer $accountId The account.
	 * @param string  $mailbox   The folder it is in.
	 * @param integer $uid       The message uid.
	 * @param string  $target    The folder it goes to.
	 *
	 * @return boolean True when the mail server confirmed the move.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function moveMessage(int $accountId, string $mailbox, int $uid, string $target): bool;

	/**
	 * The DKIM verdict the mail app reaches for a raw message.
	 *
	 * @param string $source The raw message source.
	 *
	 * @return string One of the {@see AuthenticationResult} values.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function dkimResult(string $source): string;

	/**
	 * Whether the mail app's trusted-sender list carries this address.
	 *
	 * The allow half of the administered list is read here rather than copied
	 * into dossiq (design D-9).
	 *
	 * @param string $email The sender address.
	 *
	 * @return boolean True when the address is trusted.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function isTrustedSender(string $email): bool;

	/**
	 * The attachments of a message.
	 *
	 * @param integer $accountId The account.
	 * @param string  $mailbox   The folder.
	 * @param integer $uid       The message uid.
	 *
	 * @return array<int, array{name: string, mimeType: string, size: int}> The attachments.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function attachments(int $accountId, string $mailbox, int $uid): array;

	/**
	 * Unpack a mail-app synchronisation event into normalised message rows.
	 *
	 * The event class is the mail app's, so only the gateway may name it.
	 *
	 * @param object $event The dispatched event.
	 *
	 * @return array{accountId: int, mailbox: string, messages: array<int, array<string, mixed>>}|null
	 *         The unpacked event, or null when it is not one intake reads.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function unpackSynchronisation(object $event): ?array;

	/**
	 * Send one message through a mail account, on that account's own authentication.
	 *
	 * The mail app holds the credential, opens the connection and files the
	 * sent copy in the account's sent folder. A message it took but could not
	 * send stays in its outbox and is retried there, so it is never dropped.
	 *
	 * Message keys: `to` (list of addresses), `subject`, `html`, `plain`, and
	 * optionally `attachments` (paths in the sending user's own files).
	 *
	 * @param integer              $accountId The account the message leaves from.
	 * @param array<string, mixed> $message   What to send.
	 *
	 * @return array{state: string, outboxId: int|null}
	 *         `state` is one of the OutboundState constants.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md#requirement-outbound-mail-leaves-through-the-same-account-with-no-dossiq-credential-req-imf-11
	 */
	public function sendMessage(int $accountId, array $message): array;
	/**
	 * One message a person connected to a case, read as that person.
	 *
	 * Null when the account is not theirs, the message is not in that
	 * account's folders, or the mail app is absent: a request naming
	 * somebody else's mail reads nothing. A lookup the mail app refuses or
	 * cannot run throws.
	 *
	 * @param string  $userId    The person who connected it.
	 * @param integer $accountId The mail account.
	 * @param integer $messageId The mail app's own message id.
	 *
	 * @return array<string, mixed>|null `subject`, `from`, `to`, `sentAt`, `messageId`, `source`, and
	 *         `attachments` (each `name`, `mimeType`, `content`); null when not theirs.
	 *
	 * @throws \Throwable When the mail app cannot find or read the message.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function connectedMessage(string $userId, int $accountId, int $messageId): ?array;

	/**
	 * Put one draft in a person's own mail account, in its Drafts folder.
	 *
	 * The person opens and sends it in the mail app. Message keys: `to`
	 * (list of addresses), `subject`, `html`, `plain`, `account` (the
	 * address to prefer among the person's accounts, may be ''), and
	 * `attachments` (each `name`, `mimeType`, `content`).
	 *
	 * @param string               $userId  The person drafting.
	 * @param array<string, mixed> $message The draft.
	 *
	 * @return array{state: string, accountId: int|null, draftsMailboxId: int|null}
	 *         `state` is one of the MailDraftHandoff STATE_ constants.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
	 */
	public function saveDraft(string $userId, array $message): array;
}//end interface
