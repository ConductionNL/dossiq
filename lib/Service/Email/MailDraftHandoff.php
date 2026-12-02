<?php

/**
 * Dossiq MailDraftHandoff.
 *
 * Puts one draft in a person's own Nextcloud Mail account for
 * NextcloudMailGateway: the documents as Mail attachments, the draft saved
 * and moved into the account's Drafts folder, where the person opens and
 * sends it. It names no `OCA\Mail` symbol: the gateway hands it Mail's
 * services and the draft row (design D-1, one file names Mail).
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
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One draft into a person's Mail account, built by NextcloudMailGateway only.
 *
 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md
 */
final class MailDraftHandoff {

	/**
	 * The draft is in the account's Drafts folder.
	 */
	public const STATE_DRAFTED = 'drafted';

	/**
	 * The draft is saved in Mail but could not be put in the Drafts folder yet.
	 */
	public const STATE_SAVED = 'saved';

	/**
	 * The person has no Mail account to draft in.
	 */
	public const STATE_NO_ACCOUNT = 'no-account';

	/**
	 * Mail is absent or moved a service this needs.
	 */
	public const STATE_UNAVAILABLE = 'unavailable';

	/**
	 * Constructor.
	 *
	 * @param Closure         $draftRow Builds Mail's unsaved draft row: fn (int $accountId, array $message): object.
	 * @param LoggerInterface $logger   Logger.
	 */
	public function __construct(
		private readonly Closure $draftRow,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save the draft in the person's account and move it to the Drafts folder.
	 *
	 * @param string               $userId   The person drafting.
	 * @param array<string, mixed> $message  `to`, `subject`, `html`, `plain`, `account` (preferred address, may be ''),
	 *                                       `attachments` (each `name`, `mimeType`, `content`).
	 * @param array<int, object>   $services Mail's account, drafts and attachment services, in that order.
	 *
	 * @return array{state: string, accountId: int|null, draftsMailboxId: int|null}
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	public function save(string $userId, array $message, array $services): array {
		[$accounts, $drafts, $attachments] = $services;

		$account = $this->accountOf(userId: $userId, accounts: $accounts, preferred: (string)($message['account'] ?? ''));
		if ($account === null) {
			return ['state' => self::STATE_NO_ACCOUNT, 'accountId' => null, 'draftsMailboxId' => null];
		}

		$accountId = (int)$account->getId();
		$draft     = ($this->draftRow)($accountId, $message);
		$drafts->saveMessage(
			$account,
			$draft,
			self::recipientsOf(message: $message),
			[],
			[],
			$this->attachmentsOf(userId: $userId, attachments: $attachments, message: $message)
		);

		return [
			'state' => $this->moveToDraftsFolder(drafts: $drafts, draft: $draft, account: $account),
			'accountId' => $accountId,
			'draftsMailboxId' => self::draftsMailboxOf(account: $account),
		];
	}//end save()

	/**
	 * The recipients as Mail's drafts service takes them.
	 *
	 * @param array<string, mixed> $message The message.
	 *
	 * @return array<int, array{label: string, email: string}>
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/case-email-integration/spec.md#requirement-a-handler-attaches-case-documents-to-a-mail-from-the-case-req-crs-33
	 */
	public static function recipientsOf(array $message): array {
		$recipients = [];
		foreach ((array)($message['to'] ?? []) as $address) {
			$address = trim((string)$address);
			if ($address !== '') {
				$recipients[] = ['label' => $address, 'email' => $address];
			}
		}

		return $recipients;
	}//end recipientsOf()

	/**
	 * The person's account: the one with the preferred address, else their first.
	 *
	 * @param string $userId    The person.
	 * @param object $accounts  Mail's account service.
	 * @param string $preferred The address the case mail leaves from, or ''.
	 *
	 * @return object|null The account, or null when they hold none.
	 *
	 * @throws Throwable When Mail cannot read the person's accounts.
	 */
	private function accountOf(string $userId, object $accounts, string $preferred): ?object {
		// A failing read of the accounts is Mail's error and travels up; only "none" is an answer here.
		$held = array_values(array_filter((array)$accounts->findByUserId($userId), 'is_object'));
		foreach ($held as $account) {
			if ($preferred !== '' && method_exists($account, 'getEmail') === true
				&& strcasecmp((string)$account->getEmail(), $preferred) === 0
			) {
				return $account;
			}
		}

		return ($held[0] ?? null);
	}//end accountOf()

	/**
	 * The documents as Mail attachments of the person, referenced the way a draft takes them.
	 *
	 * @param string               $userId      The person.
	 * @param object               $attachments Mail's attachment service.
	 * @param array<string, mixed> $message     The message.
	 *
	 * @return array<int, array{type: string, id: int}>
	 */
	private function attachmentsOf(string $userId, object $attachments, array $message): array {
		$references = [];
		foreach ((array)($message['attachments'] ?? []) as $document) {
			$stored = $attachments->addFileFromString(
				$userId,
				(string)$document['name'],
				(string)$document['mimeType'],
				(string)$document['content'],
				null,
				'attachment'
			);
			$references[] = ['type' => 'local', 'id' => (int)$stored->getId()];
		}

		return $references;
	}//end attachmentsOf()

	/**
	 * Move the saved draft into the account's Drafts folder now, rather than after Mail's own job.
	 *
	 * @param object $drafts  Mail's drafts service.
	 * @param object $draft   The saved draft row.
	 * @param object $account The account.
	 *
	 * @return string STATE_DRAFTED, or STATE_SAVED when the folder could not take it now.
	 */
	private function moveToDraftsFolder(object $drafts, object $draft, object $account): string {
		try {
			$drafts->sendMessage($draft, $account);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the case mail draft is saved in Mail but not in the Drafts folder yet', ['error' => $e->getMessage()]);
			return self::STATE_SAVED;
		}

		return self::STATE_DRAFTED;
	}//end moveToDraftsFolder()

	/**
	 * The account's Drafts folder, or null when Mail has not set one.
	 *
	 * @param object $account The account.
	 *
	 * @return integer|null The folder's id.
	 */
	private static function draftsMailboxOf(object $account): ?int {
		if (method_exists($account, 'getMailAccount') === false) {
			return null;
		}

		$mailAccount = $account->getMailAccount();
		// Mail's entities answer their getters through __call, so method_exists() is false for them.
		if (is_object($mailAccount) === false || is_callable([$mailAccount, 'getDraftsMailboxId']) === false) {
			return null;
		}

		$id = $mailAccount->getDraftsMailboxId();
		if ($id === null) {
			return null;
		}

		return (int)$id;
	}//end draftsMailboxOf()
}//end class
