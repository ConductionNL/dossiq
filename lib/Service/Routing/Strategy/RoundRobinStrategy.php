<?php

/**
 * Dossiq Round-Robin Routing Strategy
 *
 * Rotates across the participants of `roleType` for the case's caseType. The
 * cursor is persisted in IAppConfig under
 * `routing.rr.<caseType>.<roleType>[.<team>]` (hashed when that passes
 * IAppConfig's 64-character key limit) so rotation is stable across
 * worker processes and PHP-FPM restarts.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Routing\Strategy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Routing\Strategy;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Routing\PoolMembership;
use OCA\Dossiq\Service\Routing\RoutingStrategyInterface;
use OCP\IAppConfig;
use Override;

/**
 * Round-robin strategy.
 *
 * @spec openspec/changes/archive/2026-05-11-role-based-step-routing/tasks.md#T03
 */
class RoundRobinStrategy implements RoutingStrategyInterface {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Persists the per-(caseType, roleType) cursor
	 * @param PoolMembership $pool Reads the pool, its weights and its teams
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly PoolMembership $pool,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The strategy name.
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md
	 */
	#[Override]
	public function name(): string {
		return 'round-robin';
	}//end name()

	/**
	 * Pick the next participant in rotation; advance and persist the cursor.
	 *
	 * Returns a single-element array. When no participants match the rule's
	 * `roleType` for the case, returns an empty array.
	 *
	 * @param array<string, mixed> $rule The routing rule
	 * @param array<string, mixed> $case The case object
	 * @param array<int, array<string, mixed>> $roles Roles bound to the case
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md
	 */
	#[Override]
	public function resolve(array $rule, array $case, array $roles): array {
		$participants = $this->rotationFor(rule: $rule, roles: $roles);
		if (count($participants) === 0) {
			return [];
		}

		return [$this->nextInRotation(key: self::cursorKey(rule: $rule, case: $case), participants: $participants)];
	}//end resolve()

	/**
	 * The rotation of the pool the rule targets, empty when it targets no role type.
	 *
	 * @param array<string, mixed> $rule  The routing rule: `roleType`, and `team` to narrow the pool.
	 * @param array<int, mixed>    $roles The case's role rows.
	 *
	 * @return array<int, string> The participants in rotation order.
	 */
	private function rotationFor(array $rule, array $roles): array {
		$target = (string)($rule['roleType'] ?? '');
		if ($target === '') {
			return [];
		}

		// A rule may narrow the pool to one team, which is how the senior
		// handler OF TEAM ZUID is named without an organisation-wide role for
		// every senior of every team (REQ-RTP-02).
		$team = trim((string)($rule['team'] ?? ''));
		$members = $this->pool->membersOf(roles: $roles, roleType: $target, team: $team);

		// The rotation is the pool expanded by weight, and it is the
		// participants UNCHANGED when nobody declared one. That identity is
		// what makes an existing pool route exactly as it did yesterday
		// (REQ-RTP-01).
		return $this->pool->rotation(members: $members);
	}//end rotationFor()

	/**
	 * The longest key IAppConfig stores; a longer one throws.
	 *
	 * @var int
	 */
	private const MAX_KEY_LENGTH = 64;

	/**
	 * The config key of the rotation cursor for one rule on one case type.
	 *
	 * The cursor is keyed by the TEAM as well, because two rules over one
	 * roleType in two teams are two rotations; one cursor between them
	 * would make each rule skip the other's turn.
	 *
	 * A key that would pass IAppConfig's 64-character limit is hashed. A
	 * case type uuid and a roleType uuid alone make 83 characters, and since
	 * `role.roleType` became a uuid reference every round-robin rule wrote
	 * such a key, so routing answered 500 ("Value for key is too long") on
	 * every case. A key that fits keeps its readable form, so the cursors of
	 * existing rules carry on where they were.
	 *
	 * @param array<string, mixed> $rule The routing rule.
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The key, never longer than 64 characters.
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md
	 */
	private static function cursorKey(array $rule, array $case): string {
		$team = trim((string)($rule['team'] ?? ''));
		$suffix = '';
		if ($team !== '') {
			$suffix = ('.' . $team);
		}

		$pair = sprintf('%s.%s%s', (string)($case['caseType'] ?? ''), (string)($rule['roleType'] ?? ''), $suffix);
		$key = ('routing.rr.' . $pair);
		if (strlen($key) <= self::MAX_KEY_LENGTH) {
			return $key;
		}

		return ('routing.rr.' . sha1($pair));
	}//end cursorKey()

	/**
	 * The participant whose turn it is, moving the cursor on by one.
	 *
	 * @param string             $key          The cursor's config key.
	 * @param array<int, string> $participants The rotation; never empty.
	 *
	 * @return string The participant.
	 */
	private function nextInRotation(string $key, array $participants): string {
		$count = count($participants);
		$cursor = (int)$this->appConfig->getValueInt(
			AppIdentity::APP_ID,
			$key,
			0,
		);

		$pick = $participants[$cursor % $count];
		$this->appConfig->setValueInt(
			AppIdentity::APP_ID,
			$key,
			(($cursor + 1) % max($count, 1)),
		);

		return $pick;
	}//end nextInRotation()
}//end class
