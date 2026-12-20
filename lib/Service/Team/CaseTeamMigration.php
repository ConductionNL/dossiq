<?php

/**
 * Move every case from an organisation role to the Nextcloud group that role names.
 *
 * Since one-team-model a case's team is a Nextcloud group id. Until it shipped,
 * `case.assignedGroup` was a `$ref` to `organisatieRol`, so a case picked on
 * the case page holds a role uuid while a case that was handed over already
 * holds a group id. This service turns the first kind into the second.
 *
 * 🔴 IT NEVER GUESSES. Today nothing maps a role to a group: the role carries
 * `roleName`, `department`, `team` (free text) and `publicName`, and no code
 * joins any of them to a group. So the only mapping is the one an
 * administrator states, `organisatieRol.ncGroupId`. A role without it, or
 * whose group does not exist, leaves the case as it is and the case is
 * reported. Groups whose id or display name match the role are listed as a
 * HINT for the administrator and never applied: a wrong guess moves a case to
 * a team that never sees it, which is worse than a uuid somebody can find.
 *
 * Idempotent: a converted case holds a group id afterwards, and a case that
 * already holds an existing group id is left alone.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Team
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
 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Team;

use OCA\Dossiq\Kernel\Contracts\CaseTeamMigrationInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Converts stored organisation role references on cases into Nextcloud group ids.
 *
 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
 */
class CaseTeamMigration implements CaseTeamMigrationInterface {

	use SearchesObjects;

	/**
	 * The role has no `ncGroupId`.
	 *
	 * @var string
	 */
	public const REASON_NO_GROUP = 'role-has-no-group';

	/**
	 * The role names a group that does not exist.
	 *
	 * @var string
	 */
	public const REASON_GROUP_MISSING = 'role-group-missing';

	/**
	 * The value is neither a group nor a role.
	 *
	 * @var string
	 */
	public const REASON_UNKNOWN = 'unknown-team';

	/**
	 * Rows read per page.
	 *
	 * @var int
	 */
	public const PAGE = 200;

	/**
	 * The case field holding the team.
	 *
	 * @var string
	 */
	private const FIELD = 'assignedGroup';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the app config.
	 * @param IGroupManager   $groups          Nextcloud's groups, the one authority on a team.
	 * @param LoggerInterface $logger          Logger.
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IGroupManager $groups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Walk every case and convert what can be converted.
	 *
	 * @param bool $apply False reports what would happen and writes nothing.
	 *
	 * @return array{
	 *     ran: bool,
	 *     skippedBecause: string,
	 *     converted: int,
	 *     alreadyGroup: int,
	 *     failed: int,
	 *     unmapped: list<array{case: string, title: string, value: string, reason: string, roleName: string, hints: list<string>}>
	 * } The report. `ran` is false when OpenRegister or the case schema is not
	 *   configured, and `skippedBecause` says which.
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
	 */
	#[Override]
	public function run(bool $apply): array {
		$store = $this->caseStore();
		if (is_string($store) === true) {
			return self::reportNotRun(skippedBecause: $store);
		}

		$result = $this->runAsSystemIfAvailable(
			objectService: $store->objectService,
			operation: function () use ($store, $apply): array {
				return $this->migrate(store: $store, apply: $apply);
			}
		);

		if (is_array($result) === false) {
			return self::reportNotRun(skippedBecause: '');
		}

		return $result;
	}//end run()

	/**
	 * The report of a run that did not run.
	 *
	 * @param string $skippedBecause Why, or ''.
	 *
	 * @return array<string, mixed> The report.
	 */
	private static function reportNotRun(string $skippedBecause): array {
		return [
			'ran' => false,
			'skippedBecause' => $skippedBecause,
			'converted' => 0,
			'alreadyGroup' => 0,
			'failed' => 0,
			'unmapped' => [],
		];
	}//end reportNotRun()

	/**
	 * Where the cases and roles live, or why the run cannot start.
	 *
	 * @return CaseTeamStore|string The store, or the reason it is skipped.
	 */
	private function caseStore(): CaseTeamStore|string {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return 'OpenRegister is not available';
		}

		$register = $this->settingsService->getConfigValue(key: 'register');
		$caseSchema = $this->settingsService->getConfigValue(key: 'case_schema');
		if ($register === '' || $caseSchema === '') {
			return 'the case schema is not configured';
		}

		return $this->storeOf(objectService: $objectService, register: $register, caseSchema: $caseSchema);
	}//end caseStore()

	/**
	 * The store over the configured register and schemas.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $register      The register.
	 * @param string $caseSchema    The case schema.
	 *
	 * @return CaseTeamStore The store.
	 */
	private function storeOf(object $objectService, string $register, string $caseSchema): CaseTeamStore {
		return new CaseTeamStore(
			objectService: $objectService,
			register: $register,
			caseSchema: $caseSchema,
			roleSchema: $this->settingsService->getConfigValue(key: 'organisatie_rol_schema')
		);
	}//end storeOf()

	/**
	 * Sort every case against the organisation roles, and report.
	 *
	 * @param CaseTeamStore $store Where the cases and roles live.
	 * @param bool          $apply Whether to write.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
	 */
	private function migrate(CaseTeamStore $store, bool $apply): array {
		$sort = new CaseTeamSort(
			store: $store,
			roles: $this->roles(store: $store),
			apply: $apply,
			report: new TeamMigrationReport(),
		);

		foreach ($this->cases(store: $store) as $case) {
			$this->sortOne(sort: $sort, case: $case);
		}

		return $sort->report->toArray();
	}//end migrate()

	/**
	 * Decide what one case is, and convert it when it can be.
	 *
	 * @param CaseTeamSort         $sort The run.
	 * @param array<string, mixed> $case The stored case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
	 */
	private function sortOne(CaseTeamSort $sort, array $case): void {
		$value = $this->referenceId(value: ($case[self::FIELD] ?? ''));
		if ($value === '') {
			return;
		}

		if ($this->groups->groupExists($value) === true) {
			$sort->report->count(kind: 'alreadyGroup');
			return;
		}

		$reference = $this->referenceOf(sort: $sort, case: $case, value: $value);
		$this->place(sort: $sort, reference: $reference);
	}//end sortOne()

	/**
	 * Convert a case whose role names an existing group, and report the others as unmapped.
	 *
	 * @param CaseTeamSort      $sort      The run.
	 * @param CaseTeamReference $reference The case and its role.
	 *
	 * @return void
	 */
	private function place(CaseTeamSort $sort, CaseTeamReference $reference): void {
		$group = $reference->group();
		if ($group !== '' && $this->groups->groupExists($group) === true) {
			$this->convert(sort: $sort, reference: $reference);
			return;
		}

		$sort->report->addUnmapped(row: $this->unmappedRow(reference: $reference));
	}//end place()

	/**
	 * The case and the role its stored reference names.
	 *
	 * @param CaseTeamSort         $sort  The run.
	 * @param array<string, mixed> $case  The stored case.
	 * @param string               $value The stored team reference.
	 *
	 * @return CaseTeamReference The reference.
	 */
	private function referenceOf(CaseTeamSort $sort, array $case, string $value): CaseTeamReference {
		return new CaseTeamReference(
			caseId: $this->referenceId(value: ($case['id'] ?? ($case['uuid'] ?? ($case['@self'] ?? '')))),
			case: $case,
			value: $value,
			role: ($sort->roles[$value] ?? null),
		);
	}//end referenceOf()

	/**
	 * Move a case to the group its role names, or count it on a dry run.
	 *
	 * @param CaseTeamSort      $sort      The run.
	 * @param CaseTeamReference $reference The case and its role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#requirement-existing-cases-move-to-the-group-their-role-names-req-team-03
	 */
	private function convert(CaseTeamSort $sort, CaseTeamReference $reference): void {
		if ($sort->apply === false) {
			$sort->report->count(kind: 'converted');
			return;
		}

		$sort->report->count(kind: $this->moveToGroup(sort: $sort, reference: $reference));
	}//end convert()

	/**
	 * Patch the case onto its group.
	 *
	 * @param CaseTeamSort      $sort      The run.
	 * @param CaseTeamReference $reference The case and its role.
	 *
	 * @return string The report kind: converted, or failed.
	 */
	private function moveToGroup(CaseTeamSort $sort, CaseTeamReference $reference): string {
		try {
			$this->patchObjectAsArray(
				objectService: $sort->store->objectService,
				register: $sort->store->register,
				schema: $sort->store->caseSchema,
				id: $reference->caseId,
				changes: [self::FIELD => $reference->group()],
			);
			return 'converted';
		} catch (Throwable $e) {
			$this->logMoveFailure(reference: $reference, message: $e->getMessage());
			return 'failed';
		}
	}//end moveToGroup()

	/**
	 * Log a case that could not be moved to its group.
	 *
	 * @param CaseTeamReference $reference The case and its role.
	 * @param string            $message   The exception message.
	 *
	 * @return void
	 */
	private function logMoveFailure(CaseTeamReference $reference, string $message): void {
		$this->logger->warning(
			'Dossiq team migration: case {case} could not be moved to group {group}',
			['case' => $reference->caseId, 'group' => $reference->group(), 'exception' => $message],
		);
	}//end logMoveFailure()

	/**
	 * The report row of a case that could not be converted.
	 *
	 * @param CaseTeamReference $reference The case and its role.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function unmappedRow(CaseTeamReference $reference): array {
		return [
			'case' => $reference->caseId,
			'title' => trim((string)($reference->case['title'] ?? '')),
			'value' => $reference->value,
			'reason' => $reference->reason(),
			'roleName' => trim((string)($reference->role['roleName'] ?? '')),
			'hints' => $this->hints(role: ($reference->role ?? [])),
		];
	}//end unmappedRow()

	/**
	 * Groups that look like the role, for a person to confirm. Never applied.
	 *
	 * @param array<string, mixed> $role The organisation role, or [] when the value named none.
	 *
	 * @return list<string> Group ids, without duplicates.
	 */
	private function hints(array $role): array {
		$hints = $this->namedGroups(role: $role);
		$name = trim((string)($role['roleName'] ?? ''));
		if ($name !== '') {
			foreach ($this->groups->search($name) as $group) {
				if (strcasecmp($group->getDisplayName(), $name) === 0) {
					$hints[] = $group->getGID();
				}
			}
		}

		return array_values(array_unique($hints));
	}//end hints()

	/**
	 * The role's team and role name, when a group of that id exists.
	 *
	 * @param array<string, mixed> $role The organisation role, or [] when the value named none.
	 *
	 * @return list<string> Group ids.
	 */
	private function namedGroups(array $role): array {
		$named = [];
		foreach (['team', 'roleName'] as $field) {
			$candidate = trim((string)($role[$field] ?? ''));
			if ($candidate !== '' && $this->groups->groupExists($candidate) === true) {
				$named[] = $candidate;
			}
		}

		return $named;
	}//end namedGroups()

	/**
	 * Every organisation role, by id.
	 *
	 * @param CaseTeamStore $store OpenRegister's ObjectService, the register and the organisatieRol schema
	 *                             ('' when not configured).
	 *
	 * @return array<string, array<string, mixed>> The roles by id.
	 */
	private function roles(CaseTeamStore $store): array {
		if ($store->roleSchema === '') {
			return [];
		}

		$roles = [];
		foreach ($this->pages(store: $store, schema: $store->roleSchema) as $row) {
			$id = $this->referenceId(value: ($row['id'] ?? ($row['uuid'] ?? ($row['@self'] ?? ''))));
			if ($id !== '') {
				$roles[$id] = $row;
			}
		}

		return $roles;
	}//end roles()

	/**
	 * Every case, page by page.
	 *
	 * @param CaseTeamStore $store OpenRegister's ObjectService, the register and the case schema.
	 *
	 * @return iterable<array<string, mixed>> The cases.
	 */
	private function cases(CaseTeamStore $store): iterable {
		return $this->pages(store: $store, schema: $store->caseSchema);
	}//end cases()

	/**
	 * Read a whole schema in pages, regardless of the caller.
	 *
	 * Stops on a short page, and on a page that repeats the previous one: a
	 * store that ignores `_offset` would otherwise loop for ever.
	 *
	 * @param CaseTeamStore $store  OpenRegister's ObjectService and the register.
	 * @param string        $schema The schema.
	 *
	 * @return \Generator<int, array<string, mixed>> The rows.
	 */
	private function pages(CaseTeamStore $store, string $schema): \Generator {
		$offset = 0;
		$previous = null;
		while (true) {
			$rows = $this->pageRows(store: $store, schema: $schema, offset: $offset);

			$signature = md5((string)json_encode($rows));
			if ($rows === [] || $signature === $previous) {
				return;
			}

			foreach ($rows as $row) {
				yield $row;
			}

			if (count($rows) < self::PAGE) {
				return;
			}

			$previous = $signature;
			$offset += self::PAGE;
		}//end while
	}//end pages()

	/**
	 * One page of a schema, read without the caller's scope.
	 *
	 * @param CaseTeamStore $store  OpenRegister's ObjectService and the register.
	 * @param string        $schema The schema.
	 * @param int           $offset The first row.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function pageRows(CaseTeamStore $store, string $schema, int $offset): array {
		return $this->searchObjectsAsArraysUnscoped(
			objectService: $store->objectService,
			register: $store->register,
			schema: $schema,
			filters: ['_limit' => self::PAGE, '_offset' => $offset],
		);
	}//end pageRows()

	/**
	 * The id a stored reference holds, whether a string or an expanded object.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The id, or ''.
	 */
	private function referenceId(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ($value['@self']['id'] ?? '')));
		}

		if (is_string($value) === false && is_int($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end referenceId()
}//end class
