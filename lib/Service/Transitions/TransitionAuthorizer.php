<?php

/**
 * Dossiq Transition Authorizer.
 *
 * The OR-RBAC group gate for `case.status` transitions. Split out of
 * the former `StatusTransitionService` so that service keeps only the transition
 * mechanics: the question "may THIS user perform THIS transition?" — and the
 * single trusted IGroupManager membership check that answers it — lives here
 * and nowhere else.
 *
 * Consumes the `authorization` array frozen onto a transition at publish time
 * (literal NC group ids resolved from `roleType.ncGroupId`). Semantics mirror
 * OpenRegister's `PermissionHandler::isTransitionAuthorized`:
 *   - an absent or empty list authorises everyone (open transition);
 *   - an anonymous caller can never satisfy a group gate;
 *   - admins bypass;
 *   - otherwise the caller MUST belong to at least one listed group.
 *
 * A failing membership lookup is logged and treated as "not a member" — the
 * gate is fail-closed, never fail-open.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Enforces a transition's OR-RBAC group authorization list.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class TransitionAuthorizer {

	/**
	 * Group ID used to gate admin-only free-form transitions. Matches the
	 * naming used elsewhere in Dossiq for the admin role.
	 */
	// FROZEN at `procest-admin`. This is a NEXTCLOUD GROUP ID, and OpenRegister
	// provisions declared groups create-only. Renaming it would not rename the
	// existing group — it would create a new, EMPTY `dossiq-admin` and orphan
	// the populated `procest-admin`. Every administrator who had the role would
	// start failing this check: silent 403s for exactly the people who were
	// granted access. Moving it needs a group migration, not a rename.
	public const ADMIN_GROUP_ID = 'procest-admin';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager Group manager (admin + membership gate).
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check if the given user is in the procest admin group.
	 *
	 * @param string $userId UID.
	 *
	 * @return bool True when the user is a procest or instance admin.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function isAdmin(string $userId): bool {
		if ($userId === '') {
			return false;
		}

		try {
			// Accept membership in either the dedicated procest admin group OR the global admin group.
			if ($this->groupManager->isInGroup($userId, self::ADMIN_GROUP_ID) === true) {
				return true;
			}

			return $this->groupManager->isInGroup($userId, 'admin');
		} catch (\Throwable $e) {
			$this->logger->error('StatusTransitionService: admin check failed', ['exception' => $e->getMessage()]);
			return false;
		}
	}//end isAdmin()

	/**
	 * Enforce a transition's OR-RBAC group authorization list.
	 *
	 * @param array<string, mixed> $transition The transition spec.
	 * @param string $userId The acting user UID.
	 *
	 * @return bool True when the caller may perform the transition.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function isTransitionGroupAuthorized(array $transition, string $userId): bool {
		$authorization = ($transition['authorization'] ?? []);
		if (is_array($authorization) === false || $authorization === []) {
			return true;
		}

		if ($userId === '') {
			return false;
		}

		if ($this->isAdmin(userId: $userId) === true) {
			return true;
		}

		return $this->inAnyGroup(userId: $userId, authorization: $authorization);
	}//end isTransitionGroupAuthorized()

	/**
	 * Whether the user is in one of the authorised groups.
	 *
	 * @param string            $userId        The acting user UID.
	 * @param array<int, mixed> $authorization The authorised group ids.
	 *
	 * @return bool True when the user is in one of them.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function inAnyGroup(string $userId, array $authorization): bool {
		foreach ($authorization as $groupId) {
			$groupId = (string)$groupId;
			if ($groupId === '') {
				continue;
			}

			if ($this->inGroup(userId: $userId, groupId: $groupId) === true) {
				return true;
			}
		}

		return false;
	}//end inAnyGroup()

	/**
	 * Whether the user is in the group; a failed check is logged and reads as no.
	 *
	 * @param string $userId  The acting user UID.
	 * @param string $groupId The group.
	 *
	 * @return bool True when the user is in the group.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function inGroup(string $userId, string $groupId): bool {
		try {
			return $this->groupManager->isInGroup($userId, $groupId) === true;
		} catch (\Throwable $e) {
			$this->logger->error(
				'StatusTransitionService: group membership check failed',
				['exception' => $e->getMessage(), 'groupId' => $groupId],
			);
			return false;
		}
	}//end inGroup()
}//end class
