<?php

/**
 * Dossiq setup status initial state listener.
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
 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Preloads `setup_status: {forbidden: true}` on dossiq's own page for a user
 * who is not an administrator.
 *
 * First-time setup is admin-only (`GET /api/setup/status` answers 403 to
 * everyone else). nextcloud-vue's `useSetupStatus` reads this preload before
 * it fetches and settles on `{forbidden: true}`, so a user's page load
 * carries no failed request. An administrator gets no preload and keeps
 * reading the live status.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
 */
class SetupStatusInitialStateListener implements IEventListener {

	use ProvidesOnOwnPage;

	/**
	 * The initial state key nextcloud-vue's useSetupStatus reads.
	 *
	 * @var string
	 */
	public const STATE_KEY = 'setup_status';

	/**
	 * Constructor.
	 *
	 * @param IInitialState $initialState The initial state.
	 * @param IUserSession  $userSession  The session, for the signed-in user.
	 * @param IGroupManager $groupManager The group manager, to tell an admin from a user.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Preload the forbidden status on dossiq's own page for a user who is not an admin.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	public function handle(Event $event): void {
		$this->provideOnOwnPage(event: $event, provide: fn () => $this->preloadUnlessAdmin());
	}//end handle()

	/**
	 * Preload the forbidden status, unless the signed-in user is an admin.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function preloadUnlessAdmin(): void {
		if ($this->currentUserIsAdmin() === true) {
			return;
		}

		$this->initialState->provideInitialState(self::STATE_KEY, ['forbidden' => true]);
	}//end preloadUnlessAdmin()

	/**
	 * Whether the signed-in user administers the instance.
	 *
	 * @return bool False without a user, so an unknown caller never reads setup.
	 *
	 * @spec openspec/changes/setup-status-non-admin-preload/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function currentUserIsAdmin(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin(userId: $user->getUID());
	}//end currentUserIsAdmin()
}//end class
