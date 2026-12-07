<?php

/**
 * The facts the municipal role set card reads beside the roles themselves.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Starter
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
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Starter;

use OCA\Dossiq\Service\Support\TranslatedText;
use OCP\IUserManager;

/**
 * How many grants each shipped role holds, which roles are in use, and who
 * took the set into use by name (board DqAdminAdvanced, 'Rolset van de
 * gemeente': columns Rol and Toekenningen, 'In gebruik genomen door ...').
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
class RoleSetOfferFacts {

	/**
	 * The app config key naming the role schema, whose rows are the grants.
	 */
	private const ROLES = 'role_schema';

	/**
	 * Constructor.
	 *
	 * @param IUserManager|null $users  Names who adopted the set; without it the card shows the user id.
	 * @param TranslatedText    $reader Reads a role type name in the reader's language.
	 */
	public function __construct(
		private readonly ?IUserManager $users = null,
		private readonly TranslatedText $reader = new TranslatedText(),
	) {
	}//end __construct()

	/**
	 * How many grants each shipped role holds, in the order the roles came.
	 *
	 * Null for a role means "could not look", which the card shows as unknown
	 * and the offer counts as in use: reporting no grants because the role
	 * schema is unconfigured would let an undo strip access nobody checked for.
	 *
	 * @param StarterStore                     $store The starter store.
	 * @param array<int, array<string, mixed>> $roles The shipped role types.
	 *
	 * @return array<int, int|null> The grant count per role, null when unreadable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function grantsPerRole(StarterStore $store, array $roles): array {
		$counts = [];
		foreach (array_values($roles) as $role) {
			$counts[] = $this->grantsOf(store: $store, roleTypeId: $store->idOf(row: $role));
		}

		return $counts;
	}//end grantsPerRole()

	/**
	 * How many grants one role type holds.
	 *
	 * @param StarterStore $store      The starter store.
	 * @param string       $roleTypeId The role type's id.
	 *
	 * @return integer|null The count, null when the grants could not be read.
	 */
	private function grantsOf(StarterStore $store, string $roleTypeId): ?int {
		if ($roleTypeId === '') {
			return 0;
		}

		$grants = $store->rows(configKey: self::ROLES, filters: ['roleType' => $roleTypeId]);
		if ($grants === null) {
			return null;
		}

		return count($grants);
	}//end grantsOf()

	/**
	 * The names of the roles that hold a grant, or whose grants could not be read.
	 *
	 * @param array<int, array<string, mixed>> $roles  The shipped role types.
	 * @param array<int, int|null>             $grants The grant count per role, as grantsPerRole() answers.
	 *
	 * @return array<int, string> The role names, in the order they were shipped.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function namesInUse(array $roles, array $grants): array {
		$inUse = [];
		foreach (array_values($roles) as $index => $role) {
			$count = ($grants[$index] ?? null);
			if ($count === null || $count > 0) {
				$inUse[] = $this->reader->forReader(value: ($role['name'] ?? ''));
			}
		}

		return $inUse;
	}//end namesInUse()

	/**
	 * The display name of the administrator who adopted the set.
	 *
	 * An unknown or removed user falls back to the id, so the record still
	 * says who it was.
	 *
	 * @param string $uid The user id on the adoption record.
	 *
	 * @return string The display name, the id when there is none, '' when no id.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function displayNameOf(string $uid): string {
		if ($uid === '' || $this->users === null) {
			return $uid;
		}

		$name = (string)($this->users->getDisplayName($uid) ?? '');
		if ($name === '') {
			return $uid;
		}

		return $name;
	}//end displayNameOf()
}//end class
