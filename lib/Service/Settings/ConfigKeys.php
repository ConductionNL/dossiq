<?php

/**
 * Dossiq appconfig key allowlist.
 *
 * The keys `SettingsService` reads on `getSettings()` and accepts on
 * `updateSettings()`. Data, not behaviour, so it lives beside
 * {@see SchemaSlugMap} rather than inside the service.
 *
 * It was extracted because `SettingsService` sat exactly on the phpmd
 * ExcessiveClassLength ceiling with 200 array entries inside it, so adding a
 * key for a new subsystem reddened the whole tree and the key was left out
 * instead. A list that is expensive to append to stops being appended to.
 *
 * A key here is visible on the admin settings surface. A schema id also needs
 * an entry in {@see SchemaSlugMap} for the reconciler to write it; the two
 * lists answer different questions and neither implies the other.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Settings;

/**
 * The appconfig keys dossiq owns.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class ConfigKeys {
	/**
	 * The tables file, next to this class. `all` holds the keys in groups, each with the
	 * note that says what the keys are for; a group with `keysFrom` stands for another list.
	 *
	 * @var string
	 */
	private const TABLES_FILE = __DIR__.'/config-keys.json';

	/**
	 * The decoded lists, read once per request.
	 *
	 * @var array{all: list<string>, notificationTextKeys: list<string>}|null
	 */
	private static ?array $lists = null;

	/**
	 * Every appconfig key `SettingsService` reads and writes.
	 *
	 * @return list<string> The keys, in the order of the tables file.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public static function all(): array {
		return self::lists()['all'];
	}//end all()

	/**
	 * One key per notification kind whose text an administrator may set
	 * (REQ-CRS-13): `notification_text_` and the Notifier subject. Empty keeps
	 * the shipped, translated wording.
	 *
	 * @return list<string> The keys.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-notification-req-crs-13
	 */
	public static function notificationTextKeys(): array {
		return self::lists()['notificationTextKeys'];
	}//end notificationTextKeys()

	/**
	 * Read the tables file once and flatten the key groups.
	 *
	 * @return array{all: list<string>, notificationTextKeys: list<string>} The lists.
	 */
	private static function lists(): array {
		if (self::$lists === null) {
			$decoded     = json_decode((string) file_get_contents(self::TABLES_FILE), true, 512, JSON_THROW_ON_ERROR);
			self::$lists = [
				'all'                  => self::flatten(groups: $decoded['all'], named: $decoded),
				'notificationTextKeys' => $decoded['notificationTextKeys'],
			];
		}

		return self::$lists;
	}//end lists()

	/**
	 * The keys of every group in order; a group with `keysFrom` contributes that named list.
	 *
	 * @param list<array{keys?: list<string>, keysFrom?: string}> $groups The key groups.
	 * @param array<string, mixed>                                 $named  The whole tables file, for `keysFrom`.
	 *
	 * @return list<string> The keys.
	 */
	private static function flatten(array $groups, array $named): array {
		$keys = [];
		foreach ($groups as $group) {
			$keys[] = ($group['keys'] ?? $named[$group['keysFrom'] ?? ''] ?? []);
		}

		return array_merge(...$keys);
	}//end flatten()
}//end class
