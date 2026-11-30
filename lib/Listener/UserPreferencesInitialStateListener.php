<?php

/**
 * Dossiq hands its page the reader's preferences as initial state.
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
 * @spec openspec/changes/user-preferences-initial-state/specs/user-preferences-initial-state/spec.md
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

/**
 * Provides `user_preferences`: every preference the reader set through
 * PreferencesController, keyed as the GET /api/preferences/{key} route names
 * it. nextcloud-vue answers the page's first read of each key from it, so the
 * boot burst loses one full Nextcloud request per preference.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/user-preferences-initial-state/specs/user-preferences-initial-state/spec.md
 */
class UserPreferencesInitialStateListener implements IEventListener {

	use ProvidesOnOwnPage;

	/**
	 * The prefix PreferencesController stores each preference under.
	 */
	private const PREFIX = 'pref_';

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state of dossiq's page.
	 * @param IConfig       $config       Where the preferences live.
	 * @param IUserSession  $userSession  The reader.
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
	 * Provide the reader's preferences on dossiq's own logged-in page.
	 *
	 * @param Event $event The template event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/user-preferences-initial-state/specs/user-preferences-initial-state/spec.md
	 */
	public function handle(Event $event): void {
		$this->provideOnOwnPage(
			event: $event,
			provide: function (): void {
				$preferences = $this->preferences();
				if ($preferences !== null) {
					// An object even when empty: nextcloud-vue reads `{}` as "nothing set".
					$this->initialState->provideInitialState('user_preferences', (object) $preferences);
				}
			}
		);
	}//end handle()

	/**
	 * The reader's preferences, key without prefix to stored value.
	 *
	 * @return array<string, string>|null The preferences, or null without a reader.
	 *
	 * @spec openspec/changes/user-preferences-initial-state/specs/user-preferences-initial-state/spec.md
	 */
	private function preferences(): ?array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$uid         = $user->getUID();
		$preferences = [];
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $key) {
			if (str_starts_with(haystack: $key, needle: self::PREFIX) === false) {
				continue;
			}

			$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $key, default: '');
			if ($value !== '') {
				$preferences[substr(string: $key, offset: strlen(string: self::PREFIX))] = $value;
			}
		}

		return $preferences;
	}//end preferences()
}//end class
