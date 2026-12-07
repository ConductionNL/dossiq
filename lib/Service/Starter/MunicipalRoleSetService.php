<?php

/**
 * The named municipal role set: shipped dormant, adopted in one act.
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

use OCA\Dossiq\Kernel\Contracts\MunicipalRoleSetServiceInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Ships a set of municipal roles nobody has to type, and lets an administrator
 * take it into use or put it back.
 *
 * 🔑 DORMANT, NOT GRANTED. Twenty-one roles appearing on an upgrade in an
 * instance that already has its own is a support call, and undoing it by hand
 * is worse than never shipping the set. So the roles arrive marked dormant,
 * they are offered, and adoption is one act with one undo.
 *
 * 🔑 THE UNDO STOPS THE MOMENT SOMEBODY IS IN A ROLE. A role that holds a grant
 * is load-bearing: removing it takes access away from whoever had it, silently,
 * and the administrator undoing an adoption they made this morning is not
 * asking for that. So the undo refuses and names the role that is in use.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
class MunicipalRoleSetService implements MunicipalRoleSetServiceInterface {

	/**
	 * The app config key naming the role type schema.
	 */
	public const ROLE_TYPES = 'role_type_schema';

	/**
	 * The app config key naming the role schema, whose rows are the grants.
	 */
	public const ROLES = 'role_schema';

	/**
	 * The app config key naming the adoption record's schema.
	 */
	public const ADOPTIONS = 'starter_set_adoption_schema';

	/**
	 * The roles the set ships.
	 *
	 * Six, not twenty-one, and named for what a person does rather than for a
	 * department. D17 was answered for a broad market: `behandelaar` and
	 * `teamleider` read the same in an MKB back office as in a gemeente, and a
	 * set full of `gemeentesecretaris` would be dead weight for half the buyers.
	 *
	 * @var array<int, array{name: string, description: string, genericRole: string}>
	 */
	public const ROLES_SHIPPED = [
		[
			'name' => 'Behandelaar',
			'description' => 'Handles the case and answers for it.',
			'genericRole' => 'handler',
		],
		[
			'name' => 'Coordinator',
			'description' => 'Divides the work and watches the terms.',
			'genericRole' => 'coordinator',
		],
		[
			'name' => 'Teamleider',
			'description' => 'Carries the team and signs off what needs a second name.',
			'genericRole' => 'decision_maker',
		],
		[
			'name' => 'Intake',
			'description' => 'Takes work in and files it on the right case type.',
			'genericRole' => 'contact',
		],
		[
			'name' => 'Archief',
			'description' => 'Keeps and destroys records when their term is up.',
			'genericRole' => 'stakeholder',
		],
		[
			'name' => 'Lezer',
			'description' => 'Reads cases and changes nothing.',
			'genericRole' => 'stakeholder',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param ShippedRoleSources $shippedRoles The starter store, the shipped configuration ledger and the shipped sets.
	 * @param IUserSession                $session Who is acting.
	 * @param LoggerInterface             $logger  Logger.
	 * @param LanguageMapText             $text    Reads a role type name Dutch first, the key it is seeded by.
	 * @param TranslatedText              $reader  Reads a role type name or description in the reader's language.
	 * @param IUserManager|null           $users   Names who adopted the set; without it the card shows the user id.
	 */
	public function __construct(
		private readonly ShippedRoleSources $shippedRoles,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
		private readonly LanguageMapText $text = new LanguageMapText(),
		private readonly TranslatedText $reader = new TranslatedText(),
		private readonly ?IUserManager $users = null,
	) {
	}//end __construct()

	/**
	 * Write the set, dormant, once.
	 *
	 * Idempotent on the role name within the set, so a repair step that runs on
	 * every upgrade does not leave six Behandelaars.
	 *
	 * @return array{seeded: int, skipped: int}|null The tally, or null when the
	 *                                               store is unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	public function seed(): ?array {
		$existing = $this->shippedRoles();
		if ($existing === null) {
			return null;
		}

		$byName = $this->namesOf(roles: $existing);

		return $this->seedMissing(byName: $byName);
	}//end seed()

	/**
	 * Write every shipped role whose name is not taken yet.
	 *
	 * @param array<string, true> $byName The names already shipped, as keys.
	 *
	 * @return array{seeded: int, skipped: int} The tally.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function seedMissing(array $byName): array {
		$tally = ['seeded' => 0, 'skipped' => 0];
		foreach (self::ROLES_SHIPPED as $role) {
			if (isset($byName[$role['name']]) === true) {
				$tally['skipped']++;
				continue;
			}

			if ($this->seedRole(role: $role) === true) {
				$tally['seeded']++;
			}
		}

		return $tally;
	}//end seedMissing()

	/**
	 * The names of the roles already shipped, as keys.
	 *
	 * @param array<int, array<string, mixed>> $roles The shipped roles.
	 *
	 * @return array<string, true> Name => true.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function namesOf(array $roles): array {
		$byName = [];
		foreach ($roles as $role) {
			$byName[$this->text->textOf(value: ($role['name'] ?? ''))] = true;
		}

		return $byName;
	}//end namesOf()

	/**
	 * Write one shipped role, dormant, and stamp it as part of the set.
	 *
	 * @param array<string, mixed> $role The role as shipped.
	 *
	 * @return bool True when it was written.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function seedRole(array $role): bool {
		$payload = ($role + ['shippedSet' => ShippedSets::MUNICIPAL_ROLES, 'dormant' => true]);
		$saved = $this->shippedRoles->store->save(configKey: self::ROLE_TYPES, payload: $payload);
		if ($saved === null) {
			return false;
		}

		$this->shippedRoles->shipped->stamp(
			set: ShippedSets::MUNICIPAL_ROLES,
			targetSchema: 'roleType',
			targetObject: $this->shippedRoles->store->idOf(row: $saved),
			object: $saved,
		);
		return true;
	}//end seedRole()

	/**
	 * What the roles screen should show: the set, whether it is adopted, and
	 * whether anything has been granted against it.
	 *
	 * @return array<string, mixed>|null The offer, or null when unreachable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	#[Override]
	public function offer(): ?array {
		$roles = $this->shippedRoles();
		if ($roles === null) {
			return null;
		}

		$adoption = $this->openAdoption();
		$grants = $this->grantsPerRole(roles: $roles);

		return [
			'set' => ShippedSets::MUNICIPAL_ROLES,
			'setVersion' => $this->shippedRoles->sets->versionOf(set: ShippedSets::MUNICIPAL_ROLES),
			'adopted' => ($adoption !== null),
			'adoptedBy' => (string)(($adoption['adoptedBy'] ?? '')),
			'adoptedAt' => (string)(($adoption['adoptedAt'] ?? '')),
			'adoptedByName' => $this->displayNameOf(uid: (string)(($adoption['adoptedBy'] ?? ''))),
			'rolesInUse' => $this->namesInUse(roles: $roles, grants: $grants),
			'roles' => array_map(
				fn (array $role, ?int $count): array => [
					'id' => $this->shippedRoles->store->idOf(row: $role),
					'name' => $this->reader->forReader(value: ($role['name'] ?? '')),
					'description' => $this->reader->forReader(value: ($role['description'] ?? '')),
					'dormant' => (($role['dormant'] ?? false) === true),
					'grants' => $count,
				],
				$roles,
				$grants
			),
		];
	}//end offer()

	/**
	 * The display name of the administrator who adopted the set.
	 *
	 * The card reads 'In gebruik genomen door Anouk Bakker' (board
	 * DqAdminAdvanced), not a user id; an unknown or removed user falls back
	 * to the id so the record still says who it was.
	 *
	 * @param string $uid The user id on the adoption record.
	 *
	 * @return string The display name, the id when there is none, '' when no id.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function displayNameOf(string $uid): string {
		if ($uid === '' || $this->users === null) {
			return $uid;
		}

		$name = (string)($this->users->getDisplayName($uid) ?? '');

		return ($name === '') ? $uid : $name;
	}//end displayNameOf()

	/**
	 * How many grants each shipped role holds, in the order the roles came.
	 *
	 * The admin card counts them per role (board DqAdminAdvanced, 'Rolset van
	 * de gemeente', column Toekenningen). Null for a role means "could not
	 * look", which the card shows as unknown and the offer counts as in use.
	 *
	 * @param array<int, array<string, mixed>> $roles The shipped role types.
	 *
	 * @return array<int, int|null> The grant count per role, null when unreadable.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function grantsPerRole(array $roles): array {
		$counts = [];
		foreach (array_values($roles) as $role) {
			$roleTypeId = $this->shippedRoles->store->idOf(row: $role);
			if ($roleTypeId === '') {
				$counts[] = 0;
				continue;
			}

			$grants = $this->shippedRoles->store->rows(
				configKey: self::ROLES,
				filters: ['roleType' => $roleTypeId],
			);
			$counts[] = ($grants === null) ? null : count($grants);
		}

		return $counts;
	}//end grantsPerRole()

	/**
	 * The names of the roles that hold a grant, or whose grants could not be read.
	 *
	 * @param array<int, array<string, mixed>> $roles  The shipped role types.
	 * @param array<int, int|null>             $grants The grant count per role.
	 *
	 * @return array<int, string> The role names, in the order they were shipped.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function namesInUse(array $roles, array $grants): array {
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
	 * Take the set into use.
	 *
	 * @return array{ok: bool, reason: string, adopted: int} What happened.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	#[Override]
	public function adopt(): array {
		$roles = $this->shippedRoles();
		$refusal = $this->adoptRefusal(roles: $roles);
		if ($refusal !== null) {
			return $refusal;
		}

		$user = $this->session->getUser();
		$adopted = $this->wakeRoles(roles: ($roles ?? []));
		if ($this->recordAdoption(user: $user) === null) {
			return ['ok' => false, 'reason' => 'write_failed', 'adopted' => $adopted];
		}

		$this->logger->info('Dossiq starter: the municipal role set was adopted', ['roles' => $adopted]);

		return ['ok' => true, 'reason' => '', 'adopted' => $adopted];
	}//end adopt()

	/**
	 * Why the set cannot be adopted now, or null when it can.
	 *
	 * @param array<int, array<string, mixed>>|null $roles The shipped roles, null when unreachable.
	 *
	 * @return array{ok: bool, reason: string, adopted: int}|null The refusal.
	 */
	private function adoptRefusal(?array $roles): ?array {
		if ($roles === null) {
			return ['ok' => false, 'reason' => 'unavailable', 'adopted' => 0];
		}

		if ($this->openAdoption() !== null) {
			return ['ok' => false, 'reason' => 'already_adopted', 'adopted' => 0];
		}

		return null;
	}//end adoptRefusal()

	/**
	 * Take every shipped role out of dormancy.
	 *
	 * @param array<int, array<string, mixed>> $roles The shipped roles.
	 *
	 * @return int How many were saved.
	 */
	private function wakeRoles(array $roles): int {
		$adopted = 0;
		foreach ($roles as $role) {
			$role['dormant'] = false;
			$saved = $this->shippedRoles->store->save(configKey: self::ROLE_TYPES, payload: $role, id: $this->shippedRoles->store->idOf(row: $role));
			if ($saved !== null) {
				$adopted++;
			}
		}

		return $adopted;
	}//end wakeRoles()

	/**
	 * Record who adopted the set, and when.
	 *
	 * @param IUser|null $user Who adopted it.
	 *
	 * @return array<string, mixed>|null The record, or null when it could not be written.
	 */
	private function recordAdoption(?IUser $user): ?array {
		return $this->shippedRoles->store->save(
			configKey: self::ADOPTIONS,
			payload: [
				'set' => ShippedSets::MUNICIPAL_ROLES,
				'setVersion' => $this->shippedRoles->sets->versionOf(set: ShippedSets::MUNICIPAL_ROLES),
				'adoptedBy' => $this->actor(user: $user),
				'adoptedAt' => gmdate('c'),
			],
		);
	}//end recordAdoption()

	/**
	 * Put the set back to dormant, while nothing is granted against it.
	 *
	 * @return array{ok: bool, reason: string, roleInUse: string} What happened,
	 *         and which role stopped it when it did not.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	#[Override]
	public function undoAdoption(): array {
		$roles = $this->shippedRoles();
		if ($roles === null) {
			return ['ok' => false, 'reason' => 'unavailable', 'roleInUse' => ''];
		}

		$adoption = $this->openAdoption();
		if ($adoption === null) {
			return ['ok' => false, 'reason' => 'not_adopted', 'roleInUse' => ''];
		}

		$inUse = $this->rolesHoldingGrants(roles: $roles);
		if ($inUse !== []) {
			return ['ok' => false, 'reason' => 'role_in_use', 'roleInUse' => $inUse[0]];
		}

		return $this->reverse(roles: $roles, adoption: $adoption);
	}//end undoAdoption()

	/**
	 * Put the set's roles back to dormant and record the reversal on the adoption.
	 *
	 * @param array<int, array<string, mixed>> $roles    The set's roles.
	 * @param array<string, mixed>             $adoption The open adoption.
	 *
	 * @return array{ok: bool, reason: string, roleInUse: string} What happened.
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function reverse(array $roles, array $adoption): array {
		$this->putDormant(roles: $roles);
		$this->recordReversal(adoption: $adoption);

		return ['ok' => true, 'reason' => '', 'roleInUse' => ''];
	}//end reverse()

	/**
	 * Mark every role of the set dormant again.
	 *
	 * @param array<int, array<string, mixed>> $roles The set's roles.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function putDormant(array $roles): void {
		foreach ($roles as $role) {
			$role['dormant'] = true;
			$this->shippedRoles->store->save(
				configKey: self::ROLE_TYPES,
				payload: $role,
				id: $this->shippedRoles->store->idOf(row: $role),
			);
		}
	}//end putDormant()

	/**
	 * Record on the adoption who reversed it, and when.
	 *
	 * @param array<string, mixed> $adoption The open adoption.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
	 */
	private function recordReversal(array $adoption): void {
		$adoption['reversedBy'] = $this->actor(user: $this->session->getUser());
		$adoption['reversedAt'] = gmdate('c');
		$this->shippedRoles->store->save(
			configKey: self::ADOPTIONS,
			payload: $adoption,
			id: $this->shippedRoles->store->idOf(row: $adoption),
		);
	}//end recordReversal()

	/**
	 * Who is acting, or '' when nobody is signed in.
	 *
	 * A repair step has no session, and the adoption record still has to be
	 * written: an empty actor is a fact worth recording, and refusing the write
	 * because nobody is signed in would leave the set half adopted.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return string The user id, or ''.
	 */
	private function actor(?IUser $user): string {
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end actor()

	/**
	 * Every role type this set shipped.
	 *
	 * @return array<int, array<string, mixed>>|null The roles, or null when unreachable.
	 */
	private function shippedRoles(): ?array {
		return $this->shippedRoles->store->rows(
			configKey: self::ROLE_TYPES,
			filters: ['shippedSet' => ShippedSets::MUNICIPAL_ROLES],
		);
	}//end shippedRoles()

	/**
	 * The adoption record that has not been reversed, or null.
	 *
	 * @return array<string, mixed>|null The record.
	 */
	private function openAdoption(): ?array {
		$records = $this->shippedRoles->store->rows(
			configKey: self::ADOPTIONS,
			filters: ['set' => ShippedSets::MUNICIPAL_ROLES],
		);

		if ($records === null) {
			return null;
		}

		foreach ($records as $record) {
			if ((string)($record['reversedAt'] ?? '') === '') {
				return $record;
			}
		}

		return null;
	}//end openAdoption()

	/**
	 * The names of the shipped roles somebody is actually in.
	 *
	 * @param array<int, array<string, mixed>> $roles The shipped role types.
	 *
	 * @return array<int, string> The role names, in the order they were shipped.
	 */
	private function rolesHoldingGrants(array $roles): array {
		$inUse = [];
		foreach ($roles as $role) {
			$roleTypeId = $this->shippedRoles->store->idOf(row: $role);
			if ($roleTypeId === '') {
				continue;
			}

			$grants = $this->shippedRoles->store->rows(
				configKey: self::ROLES,
				filters: ['roleType' => $roleTypeId, '_limit' => 1],
			);

			// A null answer means "could not look", not "found none", and the
			// difference matters here: reporting no grants because the role
			// schema is unconfigured would let an undo strip access nobody
			// checked for.
			if ($grants === null || $grants !== []) {
				$inUse[] = $this->reader->forReader(value: ($role['name'] ?? ''));
			}
		}

		return $inUse;
	}//end rolesHoldingGrants()
}//end class
