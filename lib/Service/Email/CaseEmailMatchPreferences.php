<?php

/**
 * A user's own email-to-case matching settings, cursor and last-run status.
 *
 * Kept in Nextcloud's per-user preferences, not in app config keyed by
 * `<prefix>.<uid>` as pipelinq keeps them. App-config keys are capped at 64
 * characters and a user id may be 64 characters on its own, so that shape
 * throws for exactly the long LDAP and SSO ids a municipality uses. User
 * preferences have no such limit, are removed with the user, and let the job
 * ask for opted-in users directly instead of walking every account.
 *
 * The store holds counts and codes, never message content (design, privacy).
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

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseEmailMatchPreferencesInterface;
use OCP\Config\IUserConfig;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Per-user matching preferences.
 *
 * @spec openspec/specs/email-case-matching/spec.md
 */
class CaseEmailMatchPreferences implements CaseEmailMatchPreferencesInterface {

	/**
	 * Whether this user's mail is matched.
	 *
	 * @var string
	 */
	public const PREF_ENABLED = 'case_matching_enabled';

	/**
	 * The Mail account id whose messages are matched.
	 *
	 * @var string
	 */
	public const PREF_ACCOUNT = 'case_matching_account';

	/**
	 * The last Mail message id processed.
	 *
	 * @var string
	 */
	public const PREF_CURSOR = 'case_matching_cursor';

	/**
	 * JSON status of the last run.
	 *
	 * @var string
	 */
	public const PREF_STATUS = 'case_matching_status';

	/**
	 * The cursor value that means "never started".
	 *
	 * Distinct from 0, which is a real starting point: an account that held no
	 * mail when matching was switched on.
	 *
	 * @var int
	 */
	public const CURSOR_UNSET = -1;

	/**
	 * Constructor.
	 *
	 * @param IUserConfig       $userConfig Per-user preferences.
	 * @param MailMessageSource $messages   Account ownership and the high-water mark.
	 * @param LoggerInterface   $logger     Logger.
	 */
	public function __construct(
		private readonly IUserConfig $userConfig,
		private readonly MailMessageSource $messages,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The users who have switched matching on for themselves.
	 *
	 * @return iterable<string> Their user ids.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function optedInUsers(): iterable {
		return $this->userConfig->searchUsersByValueBool(AppIdentity::APP_ID, self::PREF_ENABLED, true);
	}//end optedInUsers()

	/**
	 * A user's matching settings.
	 *
	 * An unreadable preference reads as off: there is no failure that should
	 * start scanning somebody's mailbox.
	 *
	 * @param string $userId The user.
	 *
	 * @return array{enabled: bool, account: int} The settings.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function getUserSettings(string $userId): array {
		try {
			return [
				'enabled' => $this->userConfig->getValueBool($userId, AppIdentity::APP_ID, self::PREF_ENABLED, false),
				'account' => $this->userConfig->getValueInt($userId, AppIdentity::APP_ID, self::PREF_ACCOUNT, 0),
			];
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: reading email case matching settings failed: ' . $e->getMessage());
			return ['enabled' => false, 'account' => 0];
		}
	}//end getUserSettings()

	/**
	 * Save a user's matching settings.
	 *
	 * The account must be the user's own. Switching matching on, or pointing it
	 * at another account, restarts the cursor at that account's current newest
	 * message, so nothing already in the mailbox is linked retroactively.
	 *
	 * @param string $userId  The user.
	 * @param bool   $enabled Whether to match this user's mail.
	 * @param int    $account The Mail account to match, 0 for none.
	 *
	 * @return array{enabled: bool, account: int} The settings now stored.
	 *
	 * @throws InvalidArgumentException When the account is not the user's.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function saveUserSettings(string $userId, bool $enabled, int $account): array {
		if ($account > 0 && $this->messages->ownsAccount(accountId: $account, userId: $userId) === false) {
			throw new InvalidArgumentException('That Mail account is not yours.');
		}

		return $this->storeSettings(userId: $userId, settings: ['enabled' => $enabled, 'account' => max(0, $account)]);
	}//end saveUserSettings()

	/**
	 * Store the user's settings; switching matching on, or to another account, starts from the newest message.
	 *
	 * @param string                             $userId   The user.
	 * @param array{enabled: bool, account: int} $settings Whether matching is on, and the Mail account (0 for none).
	 *
	 * @return array{enabled: bool, account: int} The stored settings.
	 */
	private function storeSettings(string $userId, array $settings): array {
		$enabled = $settings['enabled'];
		$account = $settings['account'];
		$before = $this->getUserSettings(userId: $userId);
		$restart = ($enabled === true
			&& $account > 0
			&& ($before['enabled'] === false || $before['account'] !== $account));

		$this->userConfig->setValueBool($userId, AppIdentity::APP_ID, self::PREF_ENABLED, $enabled);
		$this->userConfig->setValueInt($userId, AppIdentity::APP_ID, self::PREF_ACCOUNT, $account);
		if ($restart === true) {
			$this->writeCursor(userId: $userId, cursor: $this->messages->maxMessageId(accountId: $account));
		}

		return $settings;
	}//end storeSettings()

	/**
	 * The user's cursor, or CURSOR_UNSET when it was never started.
	 *
	 * @param string $userId The user.
	 *
	 * @return int The cursor.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function readCursor(string $userId): int {
		try {
			return $this->userConfig->getValueInt($userId, AppIdentity::APP_ID, self::PREF_CURSOR, self::CURSOR_UNSET);
		} catch (Throwable $e) {
			return self::CURSOR_UNSET;
		}
	}//end readCursor()

	/**
	 * Store the user's cursor.
	 *
	 * @param string $userId The user.
	 * @param int    $cursor The last processed message id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	public function writeCursor(string $userId, int $cursor): void {
		$this->userConfig->setValueInt($userId, AppIdentity::APP_ID, self::PREF_CURSOR, max(0, $cursor));
	}//end writeCursor()

	/**
	 * The status of a user's last run.
	 *
	 * @param string $userId The user.
	 *
	 * @return array{lastRunAt: ?string, linked: int, scanned: int, error: ?string} The status.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function getStatus(string $userId): array {
		$empty = ['lastRunAt' => null, 'linked' => 0, 'scanned' => 0, 'error' => null];
		try {
			$json = $this->userConfig->getValueString($userId, AppIdentity::APP_ID, self::PREF_STATUS, '');
		} catch (Throwable $e) {
			return $empty;
		}

		$decoded = json_decode($json, true);
		if (is_array($decoded) === false) {
			return $empty;
		}

		return self::statusOf(decoded: $decoded);
	}//end getStatus()

	/**
	 * The stored status with every field typed; an absent time or error reads null.
	 *
	 * @param array<array-key, mixed> $decoded The decoded status preference.
	 *
	 * @return array{lastRunAt: ?string, linked: int, scanned: int, error: ?string} The status.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private static function statusOf(array $decoded): array {
		return [
			'lastRunAt' => self::stringOrNull(decoded: $decoded, key: 'lastRunAt'),
			'linked' => (int)($decoded['linked'] ?? 0),
			'scanned' => (int)($decoded['scanned'] ?? 0),
			'error' => self::stringOrNull(decoded: $decoded, key: 'error'),
		];
	}//end statusOf()

	/**
	 * One stored field as a string, or null when it is absent.
	 *
	 * @param array<array-key, mixed> $decoded The decoded status preference.
	 * @param string                  $key     The field.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	private static function stringOrNull(array $decoded, string $key): ?string {
		if (isset($decoded[$key]) === true) {
			return (string)$decoded[$key];
		}

		return null;
	}//end stringOrNull()

	/**
	 * Record the outcome of a user's run.
	 *
	 * The error is a short code the settings screen translates, never message
	 * content: the matcher stores nothing about a mail but counts.
	 *
	 * @param string      $userId  The user.
	 * @param int         $linked  New links the run made.
	 * @param int         $scanned Messages the run read.
	 * @param string|null $error   Why the run refused, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-case-matching/spec.md
	 */
	#[Override]
	public function writeStatus(string $userId, int $linked, int $scanned, ?string $error): void {
		$payload = json_encode(
			[
				'lastRunAt' => gmdate('c'),
				'linked' => $linked,
				'scanned' => $scanned,
				'error' => $error,
			]
		);

		try {
			$this->userConfig->setValueString($userId, AppIdentity::APP_ID, self::PREF_STATUS, (string)$payload);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: recording the email case matching status failed: ' . $e->getMessage());
		}
	}//end writeStatus()
}//end class
