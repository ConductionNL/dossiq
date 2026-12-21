<?php

/**
 * Dossiq Role Guard evaluator.
 *
 * Guard config shape: `{type: 'roleGuard', allowedRoles: ['Behandelaar', 'Afdelingshoofd']}`.
 * Verifies the current user has at least one of the allowed roles on the
 * case. Failure is reported with `details.silent: true` so the UI can hide
 * the transition entirely (REQ-STE-2-003).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Guard: verifies the current user has at least one allowed role on the case.
 *
 * Role lookup strategy (in order):
 *  1. `case.roles[]` entries with `{userId, role}`.
 *  2. Membership in a Nextcloud group named after the role (lowercase).
 *
 * @spec openspec/changes/archive/2026-05-11-status-transition-engine/tasks.md#T05
 */
class RoleGuard implements GuardEvaluatorInterface {
	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager Nextcloud group manager
	 * @param IUserManager $userManager Nextcloud user manager
	 * @param LoggerInterface $logger Logger
	 * @param IL10N $l10n Translates the refusals.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Evaluate the role guard.
	 *
	 * @param array<string, mixed> $guardConfig Guard configuration
	 * @param array<string, mixed> $case Case object
	 * @param string $userId Current user UID (from IUserSession by the caller)
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function evaluate(array $guardConfig, array $case, string $userId): GuardResult {
		$allowed = $guardConfig['allowedRoles'] ?? [];
		if (is_array($allowed) === false || count($allowed) === 0) {
			// No restriction means everyone passes.
			return new GuardResult(passed: true);
		}

		if ($userId === '') {
			return new GuardResult(passed: false, failureMessage: $this->l10n->t('Not logged in'), details: ['silent' => true]);
		}

		return $this->roleResult(case: $case, actor: ['userId' => $userId, 'allowed' => $allowed]);
	}//end evaluate()

	/**
	 * Pass when the user holds an allowed role on the case or through a group.
	 *
	 * @param array<string, mixed>                          $case  Case object
	 * @param array{userId: string, allowed: array<mixed>} $actor The current user UID and the allowed role identifiers
	 *
	 * @return GuardResult
	 */
	private function roleResult(array $case, array $actor): GuardResult {
		$userId = $actor['userId'];
		$allowed = $actor['allowed'];

		// 1. Direct role assignment on case.roles[].
		$directRole = $this->matchCaseRole(case: $case, actor: $actor);
		if ($directRole !== null) {
			return new GuardResult(passed: true, details: ['matchedRole' => $directRole]);
		}

		// 2. Fallback: Nextcloud group membership.
		$groupRole = $this->matchGroupRole(userId: $userId, allowed: $allowed);
		if ($groupRole !== null) {
			return new GuardResult(passed: true, details: ['matchedRole' => $groupRole, 'via' => 'group']);
		}

		return $this->silentRefusal(allowed: $allowed);
	}//end roleResult()

	/**
	 * A role mismatch, silent so the UI hides the transition entirely.
	 *
	 * @param array<mixed> $allowed The roles the transition allows.
	 *
	 * @return GuardResult
	 */
	private function silentRefusal(array $allowed): GuardResult {
		return new GuardResult(
			passed: false,
			failureMessage: $this->l10n->t('Insufficient permissions'),
			details: ['silent' => true, 'allowedRoles' => array_values($allowed)],
		);
	}//end silentRefusal()

	/**
	 * Find an allowed role assigned to the user directly on the case.
	 *
	 * @param array<string, mixed>                          $case  Case object
	 * @param array{userId: string, allowed: array<mixed>} $actor The current user UID and the allowed role identifiers
	 *
	 * @return string|null The matched role, or null when no entry matches
	 */
	private function matchCaseRole(array $case, array $actor): ?string {
		$userId = $actor['userId'];
		$allowed = $actor['allowed'];
		$caseRoles = $case['roles'] ?? ($case['participants'] ?? []);
		if (is_array($caseRoles) === false) {
			return null;
		}

		foreach ($caseRoles as $entry) {
			$entryRole = self::allowedRoleOf(entry: $entry, userId: $userId, allowed: $allowed);
			if ($entryRole !== null) {
				return $entryRole;
			}
		}

		return null;
	}//end matchCaseRole()

	/**
	 * The role a case role entry gives the user, when it is one of the allowed roles.
	 *
	 * @param mixed        $entry   One entry of case.roles[].
	 * @param string       $userId  Current user UID.
	 * @param array<mixed> $allowed Allowed role identifiers.
	 *
	 * @return string|null
	 */
	private static function allowedRoleOf(mixed $entry, string $userId, array $allowed): ?string {
		if (is_array($entry) === false) {
			return null;
		}

		$entryUser = (string)($entry['userId'] ?? ($entry['user'] ?? ''));
		if ($entryUser !== $userId) {
			return null;
		}

		$entryRole = (string)($entry['role'] ?? ($entry['roleType'] ?? ''));
		if (in_array($entryRole, $allowed, true) === true) {
			return $entryRole;
		}

		return null;
	}//end allowedRoleOf()

	/**
	 * Find an allowed role the user holds through Nextcloud group membership.
	 *
	 * A lookup failure is logged and treated as "no match" so the guard stays
	 * closed rather than throwing out of the transition.
	 *
	 * @param string $userId Current user UID
	 * @param array<int, mixed> $allowed Allowed role identifiers
	 *
	 * @return string|null The matched role, or null when no group matches
	 */
	private function matchGroupRole(string $userId, array $allowed): ?string {
		try {
			$user = $this->userManager->get($userId);
			if ($user === null) {
				return null;
			}

			return $this->firstGroupRole(userId: $userId, allowed: $allowed);
		} catch (\Throwable $e) {
			$this->logger->error('RoleGuard: group lookup failed', ['exception' => $e->getMessage()]);
		}//end try

		return null;
	}//end matchGroupRole()

	/**
	 * The first allowed role whose Nextcloud group the user is in.
	 *
	 * @param string            $userId  Current user UID.
	 * @param array<int, mixed> $allowed Allowed role identifiers.
	 *
	 * @return string|null
	 */
	private function firstGroupRole(string $userId, array $allowed): ?string {
		foreach ($allowed as $role) {
			$groupId = strtolower((string)$role);
			if ($groupId === '') {
				continue;
			}

			if ($this->groupManager->isInGroup($userId, $groupId) === true) {
				return (string)$role;
			}
		}

		return null;
	}//end firstGroupRole()
}//end class
