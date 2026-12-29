<?php

/**
 * Read-only access to the Nextcloud Mail tables the case matcher scans.
 *
 * The matcher reads messages, not content it keeps: it needs a message's id,
 * IMAP uid, subject and the preview Mail caches beside it, and nothing else
 * leaves this class. The queries are the shape pipelinq's `EmailMatchService`
 * proved in production (`mail_messages` joined to `mail_mailboxes` on the
 * account, above a cursor, ascending, capped), split out so the service that
 * decides what to link can be tested without a query builder.
 *
 * 🔴 AN ACCOUNT ID IS NOT PROOF OF OWNERSHIP. A per-user setting names a Mail
 * account by its numeric id, and nothing in that id says whose it is. Every
 * caller that acts for a user asks {@see self::ownsAccount()} first, because
 * the email leaf's `linkEmail()` does not: it links whatever account it is
 * handed. pipelinq's matcher never asked, so a user who typed a colleague's
 * account id into its settings would have had the colleague's mailbox scanned
 * under their own name.
 *
 * Mail is an optional runtime dependency. Every read fails soft to an empty
 * answer when its tables are absent, and an empty answer is always the
 * refusing one: no account is owned, no message is listed.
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
 * @spec openspec/specs/email-case-matching/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Email;

use OCA\Dossiq\Kernel\Contracts\MailMessageSourceInterface;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reads Mail accounts and messages for the case matcher.
 *
 * @spec openspec/specs/email-case-matching/spec.md
 */
class MailMessageSource implements MailMessageSourceInterface {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection (Mail tables).
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The Mail accounts a user owns.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<int, array{id: int, name: string, email: string}> The accounts, by name.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function accountsOf(string $userId): array {
		if ($userId === '') {
			return [];
		}

		try {
			$accounts = $this->accountRows(qb: $this->accountsQuery(userId: $userId));
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: listing Mail accounts failed: ' . $e->getMessage());
			return [];
		}//end try

		return $accounts;
	}//end accountsOf()

	/**
	 * The query for one user's Mail accounts, by name.
	 *
	 * @param string $userId The user.
	 *
	 * @return IQueryBuilder The query, not yet run.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private function accountsQuery(string $userId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'name', 'email')
			->from('mail_accounts')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('name', 'ASC');

		return $qb;
	}//end accountsQuery()

	/**
	 * Every Mail account on the instance.
	 *
	 * Intake runs on a cron with no session, so the per-user listing above
	 * answers nothing there. An administrator picks the tenant's declared intake
	 * account from this list, which is why it is not scoped to the caller: the
	 * functional mailbox is normally owned by a service account nobody logs in
	 * as. The endpoint that serves it is admin-only for exactly that reason.
	 *
	 * @return array<int, array{id: int, name: string, email: string}> The accounts, by name.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function allAccounts(): array {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'name', 'email')
				->from('mail_accounts')
				->orderBy('name', 'ASC');

			$accounts = $this->accountRows(qb: $qb);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: listing every Mail account failed: ' . $e->getMessage());
			return [];
		}//end try

		return $accounts;
	}//end allAccounts()

	/**
	 * Whether a Mail account belongs to a user.
	 *
	 * A lookup that fails answers no. There is no reading of an unreadable
	 * table that makes an account somebody's.
	 *
	 * @param int    $accountId The Mail account id.
	 * @param string $userId    The user.
	 *
	 * @return bool True only when the account row names this user.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function ownsAccount(int $accountId, string $userId): bool {
		if ($accountId <= 0 || $userId === '') {
			return false;
		}

		try {
			$row = $this->ownerRow(accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: Mail account ownership lookup failed: ' . $e->getMessage());
			return false;
		}

		return (is_array($row) === true && (string)($row['user_id'] ?? '') === $userId);
	}//end ownsAccount()

	/**
	 * The highest message id an account currently holds.
	 *
	 * This is where a newly enabled cursor starts, so that switching matching
	 * on does not retro-link a whole mailbox history.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return int The highest message id, or 0 when the account holds none.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function maxMessageId(int $accountId): int {
		try {
			$max = $this->highestMessageId(accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: reading the Mail high-water mark failed: ' . $e->getMessage());
			return 0;
		}

		return (int)$max;
	}//end maxMessageId()

	/**
	 * Read the highest message id in the account's mailboxes straight from Mail's tables.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return mixed The database's answer: the id, or false/null when there are none.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private function highestMessageId(int $accountId): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('m.id'))
			->from('mail_messages', 'm')
			->join('m', 'mail_mailboxes', 'mb', $qb->expr()->eq('mb.id', 'm.mailbox_id'))
			->where($qb->expr()->eq('mb.account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();

		return $max;
	}//end highestMessageId()

	/**
	 * The messages an account received after a cursor, oldest first.
	 *
	 * Ordered by id ascending so the cursor advances monotonically, and capped
	 * so a large backlog cannot hold the database for one whole run.
	 *
	 * @param int $accountId The Mail account id.
	 * @param int $sinceId   The last processed message id.
	 * @param int $limit     The most messages to return.
	 *
	 * @return array<int, array{id: int, uid: string, subject: string, preview: string}> The messages.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function listMessagesSince(int $accountId, int $sinceId, int $limit): array {
		try {
			$result = $this->messagesSinceQuery(accountId: $accountId, page: ['sinceId' => $sinceId, 'limit' => $limit])->executeQuery();
			$messages = $this->messageRows(result: $result);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: listing Mail messages failed: ' . $e->getMessage());
			return [];
		}//end try

		return $messages;
	}//end listMessagesSince()

	/**
	 * The query for an account's messages after a cursor, oldest first, capped.
	 *
	 * @param int $accountId The Mail account id.
	 * @param array{sinceId: int, limit: int} $page The last processed message id and the most messages to return.
	 *
	 * @return IQueryBuilder The query.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private function messagesSinceQuery(int $accountId, array $page): IQueryBuilder {
		['sinceId' => $sinceId, 'limit' => $limit] = $page;
		$qb = $this->db->getQueryBuilder();
		$qb->select('m.id', 'm.uid', 'm.subject', 'm.preview_text')
			->from('mail_messages', 'm')
			->join('m', 'mail_mailboxes', 'mb', $qb->expr()->eq('mb.id', 'm.mailbox_id'))
			->where($qb->expr()->eq('mb.account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('m.id', $qb->createNamedParameter($sinceId, IQueryBuilder::PARAM_INT)))
			->orderBy('m.id', 'ASC')
			->setMaxResults($limit);

		return $qb;
	}//end messagesSinceQuery()

	/**
	 * The messages of a query result, closing its cursor.
	 *
	 * @param IResult $result The query result.
	 *
	 * @return array<int, array{id: int, uid: string, subject: string, preview: string}> The messages.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private function messageRows(IResult $result): array {
		$messages = [];
		while (($row = $result->fetch()) !== false) {
			$messages[] = [
				'id' => (int)($row['id'] ?? 0),
				'uid' => (string)($row['uid'] ?? ''),
				'subject' => (string)($row['subject'] ?? ''),
				'preview' => (string)($row['preview_text'] ?? ''),
			];
		}

		$result->closeCursor();

		return $messages;
	}//end messageRows()

	/**
	 * The user a Mail account belongs to.
	 *
	 * Intake runs on a cron with no session, and Nextcloud Mail scopes its
	 * trusted-sender list per user, so the only identity intake can name is the
	 * one that owns the mailbox it is reading.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return string The user id, or '' when the account cannot be read.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function ownerOf(int $accountId): string {
		if ($accountId <= 0) {
			return '';
		}

		try {
			$row = $this->ownerRow(accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: reading the Mail account owner failed: ' . $e->getMessage());
			return '';
		}

		if (is_array($row) === false) {
			return '';
		}

		return (string) ($row['user_id'] ?? '');
	}//end ownerOf()

	/**
	 * The id, name and email of every account a prepared account query answers, in its order.
	 *
	 * @param IQueryBuilder $qb The query, with its select, filter and order set.
	 *
	 * @return array<int, array{id: int, name: string, email: string}> The accounts.
	 */
	private function accountRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$accounts = [];
		while (($row = $result->fetch()) !== false) {
			$accounts[] = [
				'id' => (int)($row['id'] ?? 0),
				'name' => (string)($row['name'] ?? ''),
				'email' => (string)($row['email'] ?? ''),
			];
		}

		$result->closeCursor();

		return $accounts;
	}//end accountRows()

	/**
	 * The stored row holding the owner of one Mail account, or false when there is none.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return mixed The row with `user_id`, or false.
	 */
	private function ownerRow(int $accountId): mixed {
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id')
			->from('mail_accounts')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return $row;
	}//end ownerRow()

	/**
	 * The folders one account holds.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return array<int, string> The folder names.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function mailboxesOf(int $accountId): array {
		if ($accountId <= 0) {
			return [];
		}

		try {
			$names = $this->mailboxNames(accountId: $accountId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: listing Mail folders failed: ' . $e->getMessage());
			return [];
		}

		return array_values(array_filter($names));
	}//end mailboxesOf()

	/**
	 * The names of the account's Mail folders, in name order.
	 *
	 * @param int $accountId The Mail account id.
	 *
	 * @return list<string> The names, '' for a folder without one.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function mailboxNames(int $accountId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('name')
			->from('mail_mailboxes')
			->where($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->orderBy('name', 'ASC');

		$result = $qb->executeQuery();
		$names = [];
		while (($row = $result->fetch()) !== false) {
			$names[] = (string) ($row['name'] ?? '');
		}

		$result->closeCursor();

		return $names;
	}//end mailboxNames()

	/**
	 * The messages waiting in one folder of one account, oldest first.
	 *
	 * Only the fields intake cannot get from the raw source: its database id,
	 * the IMAP uid the raw source is fetched BY, and the folder name. Sender,
	 * subject and every threading header are read off the source itself, so this
	 * query never touches the recipients table and cannot drift with its shape.
	 *
	 * @param int    $accountId The Mail account id.
	 * @param string $mailbox   The folder name.
	 * @param int    $sinceId   The last processed message id.
	 * @param int    $limit     The most messages to return.
	 *
	 * @return array<int, array{id: int, uid: int, mailbox: string, messageId: string, subject: string, sentAt: string}>
	 *         The messages.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	public function listMailboxMessagesSince(int $accountId, string $mailbox, int $sinceId, int $limit): array {
		if ($accountId <= 0 || $mailbox === '' || $limit <= 0) {
			return [];
		}

		return $this->intakeMessages(folder: ['accountId' => $accountId, 'mailbox' => $mailbox], page: ['sinceId' => $sinceId, 'limit' => $limit]);
	}//end listMailboxMessagesSince()

	/**
	 * The messages of one page of an intake folder; a failed read is logged and answers none.
	 *
	 * @param array{accountId: int, mailbox: string} $folder The Mail account and the mailbox.
	 * @param array{sinceId: int, limit: int}        $page   The last id already read, and the page size.
	 *
	 * @return array<int, array<string, mixed>> The messages.
	 */
	private function intakeMessages(array $folder, array $page): array {
		try {
			$qb = $this->intakeFolderQuery(folder: $folder, page: $page);

			$result = $qb->executeQuery();
			$messages = $this->messagesOf(result: $result, mailbox: $folder['mailbox']);

			$result->closeCursor();
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: listing the intake folder failed: ' . $e->getMessage());
			return [];
		}//end try

		return $messages;
	}//end intakeMessages()

	/**
	 * The query for the messages after an id in one folder of one account, oldest first.
	 *
	 * @param array{accountId: int, mailbox: string} $folder The Mail account id and the folder name.
	 * @param array{sinceId: int, limit: int}        $page   The last processed message id and the most messages to return.
	 *
	 * @return IQueryBuilder The query.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function intakeFolderQuery(array $folder, array $page): IQueryBuilder {
		['accountId' => $accountId, 'mailbox' => $mailbox] = $folder;
		['sinceId' => $sinceId, 'limit' => $limit] = $page;
		$qb = $this->db->getQueryBuilder();
		$qb->select('m.id', 'm.uid', 'm.message_id', 'm.subject', 'm.sent_at', 'mb.name')
			->from('mail_messages', 'm')
			->join('m', 'mail_mailboxes', 'mb', $qb->expr()->eq('mb.id', 'm.mailbox_id'))
			->where($qb->expr()->eq('mb.account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('mb.name', $qb->createNamedParameter($mailbox)))
			->andWhere($qb->expr()->gt('m.id', $qb->createNamedParameter($sinceId, IQueryBuilder::PARAM_INT)))
			->orderBy('m.id', 'ASC')
			->setMaxResults($limit);

		return $qb;
	}//end intakeFolderQuery()

	/**
	 * The fetched rows as intake messages.
	 *
	 * @param IResult $result  The executed query.
	 * @param string  $mailbox The folder name, for a row without one.
	 *
	 * @return array<int, array{id: int, uid: int, mailbox: string, messageId: string, subject: string, sentAt: string}>
	 *         The messages.
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 */
	private function messagesOf(IResult $result, string $mailbox): array {
		$messages = [];
		while (($row = $result->fetch()) !== false) {
			$messages[] = [
				'id' => (int) ($row['id'] ?? 0),
				'uid' => (int) ($row['uid'] ?? 0),
				'mailbox' => (string) ($row['name'] ?? $mailbox),
				'messageId' => (string) ($row['message_id'] ?? ''),
				'subject' => (string) ($row['subject'] ?? ''),
				'sentAt' => (string) ($row['sent_at'] ?? ''),
			];
		}

		return $messages;
	}//end messagesOf()
}//end class
