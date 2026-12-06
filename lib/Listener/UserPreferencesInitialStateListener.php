<?php

/**
 * Dossiq: the page carries the reader's preferences, so the boot does not ask for them one by one.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use OCP\IUserSession;
use Override;

/**
 * Provides nextcloud-vue's `user_preferences` initial state on dossiq's own page:
 * `{values: {<stored key>: <value>}}`, every preference the reader stored through
 * `PUT /api/preferences/{key}`. nextcloud-vue's readUserPreference answers from it
 * and makes no `GET /api/preferences/{key}` request, so the saved-view menu, the
 * list's column layout and manual order leave every page's boot burst.
 *
 * The library looks a preference up by its key lower-cased with every character
 * outside `[a-z0-9-]` removed; dossiq stores the key as sent (`columns.Cases`).
 * Two stored keys that reduce to the same lookup key cannot both be carried, so
 * then nothing is carried and every read asks the endpoint, as before. Likewise
 * above CARRIED_MAX_BYTES, so the page stays small.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
 */
class UserPreferencesInitialStateListener implements IEventListener {

	use ProvidesOnOwnPage;

	/**
	 * The initial-state key nextcloud-vue reads (USER_PREFERENCES_STATE_KEY).
	 */
	public const STATE_KEY = 'user_preferences';

	/**
	 * The IConfig user-value prefix PreferencesController stores under.
	 */
	private const STORED_PREFIX = 'pref_';

	/**
	 * Above this many bytes of values the page carries nothing.
	 */
	private const CARRIED_MAX_BYTES = 65536;

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state of the page.
	 * @param IConfig       $config       The Nextcloud config (user values).
	 * @param IUserSession  $userSession  The user session.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IConfig $config,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Provide the reader's preferences on dossiq's own logged-in page only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->provideOnOwnPage(
			event: $event,
			provide: function (): void {
				$this->initialState->provideLazyInitialState(
					self::STATE_KEY,
					fn (): ?array => $this->carried()
				);
			}
		);
	}//end handle()

	/**
	 * The reader's stored preferences by lookup key, or null when they cannot all be carried.
	 *
	 * @return array{values: object}|null `values` is an object, so an empty map is `{}` in JSON (a list is not carried).
	 *
	 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
	 */
	public function carried(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$uid    = $user->getUID();
		$values = [];
		$bytes  = 0;
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $storedKey) {
			if (str_starts_with(haystack: $storedKey, needle: self::STORED_PREFIX) === false) {
				continue;
			}

			$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $storedKey, default: '');
			// An empty value reads as never set (`{value: null}`), so it is not carried.
			if ($value === '') {
				continue;
			}

			$lookupKey = self::lookupKey(key: substr(string: $storedKey, offset: strlen(string: self::STORED_PREFIX)));
			if ($lookupKey === '' || array_key_exists(key: $lookupKey, array: $values) === true) {
				return null;
			}

			$bytes += strlen(string: $value);
			if ($bytes > self::CARRIED_MAX_BYTES) {
				return null;
			}

			$values[$lookupKey] = $value;
		}//end foreach

		return ['values' => (object) $values];
	}//end carried()

	/**
	 * The key nextcloud-vue looks a carried preference up by (storedPreferenceKey):
	 * lower-cased, only `[a-z0-9-]`, at most 64 characters.
	 *
	 * @param string $key The preference key as stored.
	 *
	 * @return string The lookup key, empty when nothing is left.
	 *
	 * @spec openspec/changes/carried-user-preferences/specs/user-preferences/spec.md
	 */
	public static function lookupKey(string $key): string {
		$reduced = preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower(string: $key));
		return substr(string: (string) $reduced, offset: 0, length: 64);
	}//end lookupKey()
}//end class
