<?php

/**
 * Dossiq role permissions
 *
 * Which of dossiq's role permissions the signed-in user holds, from their
 * Nextcloud groups: `privacy` for the privacy officers (data breaches) and
 * `sociaal-domein` for the social-domain staff (indications, case meetings).
 * Admins and beheerders hold both, as they hold
 * the records in OpenRegister. The menu and the routes read these to hide what
 * the user cannot read; OpenRegister's schema authorization is what refuses.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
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
 * @spec openspec/specs/admin-data-access/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCA\Dossiq\Kernel\Contracts\RolePermissionsInterface;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use Override;

/**
 * Maps group membership to the manifest's role permissions.
 *
 * @spec openspec/specs/admin-data-access/spec.md
 */
class RolePermissions implements RolePermissionsInterface {

	/**
	 * The privacy officers' group: reads and handles data breaches.
	 *
	 * @var string
	 */
	public const PRIVACY_GROUP = 'dossiq-privacy';

	/**
	 * The social-domain staff's group: reads and writes indications and case
	 * meetings, and handles the re-integration case type's cases.
	 *
	 * @var string
	 */
	public const SOCIAL_DOMAIN_GROUP = 'dossiq-sociaal-domein';

	/**
	 * The permission of the data protection officer (FG): the processing register page.
	 *
	 * @var string
	 */
	public const FG_PERMISSION = 'fg';

	/**
	 * OpenRegister's setting naming its FG group, and that setting's default.
	 *
	 * The FG role is OpenRegister's, not dossiq's: OpenRegister admits its FG group to the
	 * processing register and the processing log, so dossiq reads the same group instead of
	 * provisioning one of its own that OpenRegister would refuse.
	 *
	 * @var string
	 */
	public const FG_SETTING_KEY = 'processing_log_fg_group';

	/**
	 * The FG group OpenRegister uses when nothing is configured.
	 *
	 * @var string
	 */
	public const FG_GROUP_DEFAULT = 'privacy-officer';

	/**
	 * The groups that hold every role permission besides Nextcloud's admins.
	 *
	 * @var string
	 */
	public const MANAGERS_GROUP = 'beheerders';

	/**
	 * The role permission each role group grants, as the manifest names it.
	 *
	 * @var array<string, string>
	 */
	public const ROLE_PERMISSIONS = [
		self::PRIVACY_GROUP => 'privacy',
		self::SOCIAL_DOMAIN_GROUP => 'sociaal-domein',
	];

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The current session.
	 * @param IGroupManager $groupManager Nextcloud's groups.
	 * @param IAppConfig    $appConfig    App config, for OpenRegister's FG group.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The role permissions the signed-in user holds.
	 *
	 * @return array<int, string> The permissions, in a fixed order; empty when nobody is signed in.
	 *
	 * @spec openspec/specs/admin-data-access/spec.md
	 */
	#[Override]
	public function forCurrentUser(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->heldBy(uid: $user->getUID());
	}//end forCurrentUser()

	/**
	 * The permissions one user holds: all of them for an admin or a manager, else those of the role groups they are in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return list<string>
	 */
	private function heldBy(string $uid): array {
		if ($this->holdsAll(uid: $uid) === true) {
			return [...array_values(self::ROLE_PERMISSIONS), self::FG_PERMISSION];
		}

		$held = [];
		foreach (self::ROLE_PERMISSIONS as $group => $permission) {
			if ($this->groupManager->isInGroup($uid, $group) === true) {
				$held[] = $permission;
			}
		}

		if ($this->groupManager->isInGroup($uid, $this->fgGroup()) === true) {
			$held[] = self::FG_PERMISSION;
		}

		return $held;
	}//end heldBy()

	/**
	 * Whether a user holds every permission: an admin or a member of the managers group.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool
	 */
	private function holdsAll(string $uid): bool {
		return $this->groupManager->isAdmin($uid) === true || $this->groupManager->isInGroup($uid, self::MANAGERS_GROUP) === true;
	}//end holdsAll()

	/**
	 * The group OpenRegister treats as the data protection officers.
	 *
	 * @return string The group id.
	 *
	 * @spec openspec/specs/admin-data-access/spec.md
	 */
	private function fgGroup(): string {
		$group = $this->appConfig->getValueString('openregister', self::FG_SETTING_KEY, self::FG_GROUP_DEFAULT);
		if ($group === '') {
			return self::FG_GROUP_DEFAULT;
		}

		return $group;
	}//end fgGroup()
}//end class
