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
 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\ProvidesOnOwnPage;
use OCA\Dossiq\Settings\AdminSettings;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;

/**
 * Preloads `setup_status: {forbidden: true}` on dossiq's own page for a user
 * who may not read the setup status.
 *
 * First-time setup is for administrators and for the groups Nextcloud
 * delegated dossiq's admin settings to (`GET /api/setup/status` is
 * #[AuthorizedAdminSetting(AdminSettings::class)] and answers 403 to everyone
 * else). nextcloud-vue's `useSetupStatus` reads this preload before it
 * fetches and settles on `{forbidden: true}`, so a user's page load carries
 * no failed request. An administrator or delegated administrator gets no
 * preload and keeps reading the live status.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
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
	 * @param IDBConnection $db           The database, for the groups delegated dossiq's admin settings.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Preload the forbidden status on dossiq's own page for a user who may not read setup.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->provideOnOwnPage(event: $event, provide: fn () => $this->preloadUnlessAdmin());
	}//end handle()

	/**
	 * Preload the forbidden status, unless the signed-in user may read setup.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function preloadUnlessAdmin(): void {
		if ($this->currentUserMayReadSetup() === true) {
			return;
		}

		$this->initialState->provideInitialState(self::STATE_KEY, ['forbidden' => true]);
	}//end preloadUnlessAdmin()

	/**
	 * Whether the signed-in user administers the instance or is in a group
	 * delegated dossiq's admin settings: the users the status endpoint admits.
	 *
	 * @return bool False without a user, so an unknown caller never reads setup.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function currentUserMayReadSetup(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$uid = $user->getUID();
		if ($this->groupManager->isAdmin(userId: $uid) === true) {
			return true;
		}

		return $this->isInDelegatedGroup(uid: $uid);
	}//end currentUserMayReadSetup()

	/**
	 * Whether the user is in a group delegated dossiq's admin settings.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool True when one of the delegated groups holds the user.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function isInDelegatedGroup(string $uid): bool {
		foreach ($this->delegatedGroups() as $groupId) {
			if ($this->groupManager->isInGroup(userId: $uid, group: $groupId) === true) {
				return true;
			}
		}

		return false;
	}//end isInDelegatedGroup()

	/**
	 * The groups Nextcloud delegated dossiq's admin settings to: the rows
	 * core's own #[AuthorizedAdminSetting] check reads.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-a-users-page-does-not-ask-for-the-admin-only-setup-status
	 */
	private function delegatedGroups(): array {
		$query = $this->db->getQueryBuilder();
		$query->select('group_id')
			->from('authorized_groups')
			->where($query->expr()->eq('class', $query->createNamedParameter(AdminSettings::class)));

		$result = $query->executeQuery();
		$groups = [];
		while (($row = $result->fetch()) !== false) {
			if (is_string($row['group_id'] ?? null) === true && $row['group_id'] !== '') {
				$groups[] = $row['group_id'];
			}
		}

		$result->closeCursor();

		return array_values(array_unique($groups));
	}//end delegatedGroups()
}//end class
