<?php

/**
 * Case type rights are enforced by OpenRegister, on both of its paths.
 *
 * This runs OpenRegister's OWN PermissionHandler, MagicRbacHandler and
 * MagicSearchHandler, from the checkout beside this app, over the shipped case
 * schema (fragments merged) with dossiq's real CaseTypeRightsRowsListener
 * answering the matrix request. The single-object verdict and the SQL list
 * (over SQLite) are asserted to give the same set. Only storage is faked: the
 * case types and organisation roles the listener reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
 *
 * @spec openspec/changes/case-type-rights-enforced/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Listener\CaseTypeRightsRowsListener;
use OCA\Dossiq\Service\Access\AssignedGroupReadRows;
use OCA\Dossiq\Service\Access\CaseRightsRowSources;
use OCA\Dossiq\Service\Access\CaseTeamAccessRules;
use OCA\Dossiq\Service\Access\CaseTypeRightsMatrixRows;
use OCA\Dossiq\Service\Access\CaseTypeRightsRowsCache;
use OCA\Dossiq\Service\Access\OrganisationRoles;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Tests\Support\SiblingOpenRegister;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * OpenRegister's real classes replace the stubs for the whole process once
 * loaded, so each test runs in a process of its own.
 *
 * @coversNothing
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CaseTypeRightsEnforcedAccessTest extends TestCase {

	/**
	 * Cases: case type, team, status, confidentiality, assignee.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
	 */
	private const CASES = [
		'c-1' => ['ct-permit', 'team-vergunningen', 'st-ontvangen', 'intern', ''],
		'c-2' => ['ct-permit', 'team-vergunningen', 'st-behandeling', 'intern', ''],
		'c-3' => ['ct-permit', 'team-toezicht', 'st-ontvangen', 'intern', ''],
		'c-4' => ['ct-permit', 'team-vergunningen', 'st-ontvangen', 'geheim', ''],
		'c-5' => ['ct-other', 'team-vergunningen', 'st-behandeling', 'intern', 'dirk'],
		'c-6' => ['ct-other', 'team-toezicht', 'st-ontvangen', 'intern', '', 'org-away'],
		'c-7' => ['ct-other', 'team-toezicht', 'st-ontvangen', 'vertrouwelijk', ''],
		'c-8' => ['ct-other', 'team-toezicht', 'st-ontvangen', 'confidentieel', ''],
		'c-9' => ['ct-other', 'team-toezicht', 'st-ontvangen', '', ''],
		'c-10' => ['ct-other', 'team-toezicht', 'st-ontvangen', 'topgeheim', ''],
	];

	/**
	 * Groups per user.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const GROUPS = [
		'anna' => ['intakers', 'team-vergunningen'],
		'bram' => ['vergunningverleners'],
		'carla' => ['toezichthouders'],
		'dirk' => ['team-toezicht'],
		'femke' => ['team-toezicht'],
		'gijs' => ['team-elders'],
	];

	/**
	 * Groups per user for this test, starting from {@see self::GROUPS}.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $groupsOf = self::GROUPS;

	/**
	 * The case types and handling teams the projector writes, when a test sets its own.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $caseTypeTeams = null;

	/**
	 * The organisation roles: three functions and two teams.
	 *
	 * @var array<int, array<string, string>>
	 */
	private const ROLES = [
		['id' => 'r-intake', 'roleName' => 'Intaker', 'department' => 'Vergunningen', 'ncGroupId' => 'intakers'],
		['id' => 'r-vv', 'roleName' => 'Vergunningverlener', 'department' => 'Vergunningen', 'ncGroupId' => 'vergunningverleners'],
		['id' => 'r-th', 'roleName' => 'Toezichthouder', 'department' => 'Toezicht', 'ncGroupId' => 'toezichthouders'],
		['id' => 'r-team-v', 'roleName' => 'Team Vergunningen', 'department' => 'Vergunningen', 'ncGroupId' => 'team-vergunningen'],
		['id' => 'r-team-t', 'roleName' => 'Team Toezicht', 'department' => 'Toezicht', 'ncGroupId' => 'team-toezicht'],
	];

	/**
	 * The permit case type's rights, as the board draws them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const RIGHTS = [
		['department' => '$ownTeam', 'role' => 'Intaker', 'confidentiality' => 'intern', 'actions' => ['read', 'update', 'create'], 'statuses' => ['st-ontvangen'], 'documentActions' => ['read', 'add']],
		['department' => '*', 'role' => 'Vergunningverlener', 'confidentiality' => 'geheim', 'actions' => ['read', 'update', 'delete'], 'documentActions' => ['read', 'add', 'delete']],
		['department' => '*', 'role' => 'Toezichthouder', 'confidentiality' => 'intern', 'actions' => ['read'], 'documentActions' => ['read']],
		['department' => '*', 'role' => 'Toezichthouder', 'confidentiality' => 'intern', 'actions' => ['read', 'update'], 'until' => '2000-01-01'],
	];

	/**
	 * Put OpenRegister's real source, and the DBAL it needs, in front of the stubs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$lib = SiblingOpenRegister::path(relative: 'lib');
		$dbal = SiblingOpenRegister::path(relative: 'vendor/doctrine/dbal/src');

		spl_autoload_register(
			static function (string $class) use ($lib, $dbal): void {
				foreach (['OCA\\OpenRegister\\' => $lib, 'Doctrine\\DBAL\\' => $dbal] as $prefix => $dir) {
					if (str_starts_with($class, $prefix) === true) {
						$file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
						if (is_file($file) === true) {
							require_once $file;
						}
					}
				}
			},
			true,
			true
		);
	}//end setUp()

	/**
	 * The shipped case schema, fragments merged, as OpenRegister's entity.
	 *
	 * @return object The Schema entity.
	 */
	private function caseSchema(): object {
		$settings = __DIR__ . '/../../../../lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$case = $merged['components']['schemas']['case'];

		$class = 'OCA\\OpenRegister\\Db\\Schema';
		$schema = new $class();
		$schema->setId(71);
		$schema->setSlug('case');
		$schema->setProperties($case['properties']);
		// The handling team rules the projector writes onto the live schema. A
		// team rule makes OpenRegister drop the organisation filter for a caller
		// it qualifies, so the teams here hold a case type with no cases: they
		// grant nothing and still switch that filter off.
		$teams = ($this->caseTypeTeams ?? [['id' => 'ct-archief', 'teams' => ['team-toezicht', 'team-vergunningen']]]);
		$schema->setAuthorization((new CaseTeamAccessRules())->block(shipped: $case['authorization'], caseTypes: $teams));
		return $schema;
	}//end caseSchema()

	/**
	 * Dossiq's real listener over a faked store and role list.
	 *
	 * @param IUserSession  $session The signed-in user.
	 * @param IGroupManager $groups  Their groups.
	 *
	 * @return CaseTypeRightsRowsListener
	 */
	private function listener(IUserSession $session, IGroupManager $groups): CaseTypeRightsRowsListener {
		$store = $this->createMock(CaseTypeStore::class);
		$store->method('everyCaseType')->willReturn(
			[
				['id' => 'ct-permit', 'isDraft' => false, 'rightsMatrix' => self::RIGHTS],
				['id' => 'ct-permit-draft', 'isDraft' => true, 'rightsMatrix' => [['department' => '*', 'role' => 'Intaker', 'confidentiality' => 'zeer_geheim', 'actions' => ['read', 'update']]]],
				['id' => 'ct-other', 'isDraft' => false, 'rightsMatrix' => []],
			]
		);
		$store->method('rowId')->willReturnCallback(static fn (array $row): string => (string)$row['id']);

		$roles = $this->getMockBuilder(OrganisationRoles::class)->disableOriginalConstructor()->onlyMethods(['allUnscoped'])->getMock();
		$roles->method('allUnscoped')->willReturn(self::ROLES);

		$sources = new CaseRightsRowSources(
			caseTypes: new CaseTypeRightsMatrixRows(),
			assignedGroup: new AssignedGroupReadRows(session: $session, groups: $groups),
			kept: $this->createMock(originalClassName: CaseTypeRightsRowsCache::class),
		);

		return new CaseTypeRightsRowsListener(store: $store, roles: $roles, sources: $sources, logger: new NullLogger());
	}//end listener()

	/**
	 * OpenRegister's permission handler and list handler for one user.
	 *
	 * @param string $uid The user.
	 *
	 * @return array{0: object, 1: object} PermissionHandler, MagicRbacHandler.
	 */
	private function handlers(string $uid): array {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn($this->groupsOf[$uid]);
		$groups->method('isAdmin')->willReturn(false);
		$memberOf = $this->groupsOf[$uid];
		$groups->method('isInGroup')->willReturnCallback(static fn (string $who, string $group): bool => in_array($group, $memberOf, true));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default = false): bool => $default);

		$listener = $this->listener(session: $session, groups: $groups);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(static fn (object $event) => $listener->handle($event));

		$schemas = $this->createMock('OCA\\OpenRegister\\Db\\SchemaMapper');
		$registers = $this->createMock('OCA\\OpenRegister\\Db\\RegisterMapper');
		$objects = $this->createMock('OCA\\OpenRegister\\Db\\MagicMapper');
		$evaluatorClass = 'OCA\\OpenRegister\\Service\\OperatorEvaluator';
		$evaluator = new $evaluatorClass(new NullLogger());
		$memberOfClass = 'OCA\\OpenRegister\\Service\\Rbac\\MemberOfResolver';
		$matcherClass = 'OCA\\OpenRegister\\Service\\ConditionMatcher';
		$container = $this->createMock(ContainerInterface::class);
		// OpenRegister resolves MagicMapper through the container from ecd4e6c8 on; an
		// older checkout takes the mapper itself as the third argument.
		$third = (new \ReflectionMethod(objectOrMethod: $memberOfClass, method: '__construct'))->getParameters()[2]->getType();
		$memberOfThird = $objects;
		if ($third instanceof \ReflectionNamedType && $third->getName() === ContainerInterface::class) {
			$memberOfThird = $container;
		}

		// From 70e55704 on, OpenRegister takes the two mappers as one SchemaRegisterLookup.
		$lookupClass = 'OCA\\OpenRegister\\Service\\Rbac\\SchemaRegisterLookup';
		$first = (new \ReflectionMethod(objectOrMethod: $memberOfClass, method: '__construct'))->getParameters()[0]->getType();
		$memberOf = null;
		if ($first instanceof \ReflectionNamedType && $first->getName() === $lookupClass) {
			$memberOf = new $memberOfClass(new $lookupClass($schemas, $registers), $container, $evaluator, new NullLogger());
		}

		if ($memberOf === null) {
			$memberOf = new $memberOfClass($schemas, $registers, $memberOfThird, $evaluator, new NullLogger());
		}

		// OpenRegister main takes the caller, its groups and the member-of
		// resolver as one ConditionUserResolvers.
		$usersClass = 'OCA\\OpenRegister\\Service\\ConditionUserResolvers';
		if (class_exists(class: $usersClass) === true) {
			$matcher = new $matcherClass(new $usersClass($session, $groups, $memberOf), $container, $evaluator, new NullLogger());
		}

		if (class_exists(class: $usersClass) === false) {
			$matcher = new $matcherClass($session, $container, $evaluator, new NullLogger(), $groups, $memberOf);
		}

		$permissionClass = 'OCA\\OpenRegister\\Service\\Object\\PermissionHandler';
		// OpenRegister takes the collaborators as four bundles once PermissionCallerServices exists.
		$bundle = 'OCA\\OpenRegister\\Service\\Object\\Permission\\';
		if (class_exists(class: $bundle . 'PermissionCallerServices') === true) {
			$permissions = new $permissionClass(
				new ($bundle . 'PermissionCallerServices')($session, $users, $groups, $appConfig),
				new ($bundle . 'PermissionDataServices')($schemas, $objects, $container, new NullLogger()),
				new ($bundle . 'PermissionRuleServices')($matcher, $dispatcher),
				new ($bundle . 'PermissionGrantServices')(new ($bundle . 'PermissionDenyServices')(), new ($bundle . 'PermissionDerivedGrantServices')())
			);
		}

		if (class_exists(class: $bundle . 'PermissionCallerServices') === false) {
			$permissions = new $permissionClass($session, $users, $groups, $schemas, $objects, $matcher, $appConfig, new NullLogger(), $container, $dispatcher);
		}

		$container->method('get')->willReturnCallback(
			static function (string $id) use ($permissions, $registers, $objects, $permissionClass) {
				if ($id === $permissionClass || $id === $permissionClass . 'Interface') {
					return $permissions;
				}

				if ($id === 'OCA\\OpenRegister\\Db\\RegisterMapper' || $id === 'OCA\\OpenRegister\\Db\\RegisterMapperInterface') {
					return $registers;
				}

				if ($id === 'OCA\\OpenRegister\\Db\\MagicMapper') {
					return $objects;
				}

				if ($id === 'OCA\\OpenRegister\\Service\\OrganisationService' || $id === 'OCA\\OpenRegister\\Service\\OrganisationServiceInterface') {
					return new class {
						/**
						 * @return object The caller's active organisation.
						 */
						public function getActiveOrganisation(): object {
							return new class {
								/**
								 * @return string The uuid.
								 */
								public function getUuid(): string {
									return 'org-home';
								}
							};
						}
					};
				}

				throw new \RuntimeException('Not in this test: ' . $id);
			}
		);

		$rbacClass = 'OCA\\OpenRegister\\Db\\MagicMapper\\MagicRbacHandler';
		// OpenRegister main takes the caller, the settings and the support services as three bundles.
		$magic = 'OCA\\OpenRegister\\Db\\MagicMapper\\';
		if (class_exists(class: $magic . 'MagicMapperIdentity') === true) {
			return [
				$permissions,
				new $rbacClass(
					new ($magic . 'MagicMapperIdentity')($session, $groups, $users),
					new ($magic . 'MagicRbacSettings')($appConfig),
					new ($magic . 'MagicRbacSupport')($matcher, $container, new NullLogger())
				),
			];
		}

		return [$permissions, new $rbacClass($session, $groups, $users, $appConfig, $matcher, $container, new NullLogger())];
	}//end handlers()

	/**
	 * The cases the single-object verdict admits for one action.
	 *
	 * @param string $uid    The user.
	 * @param string $action The action.
	 *
	 * @return array<int, string>
	 */
	private function admitted(string $uid, string $action): array {
		[$permissions] = $this->handlers(uid: $uid);
		$schema = $this->caseSchema();
		$entityClass = 'OCA\\OpenRegister\\Db\\ObjectEntity';

		$admitted = [];
		foreach (self::CASES as $uuid => $row) {
			[$caseType, $team, $status, $level, $assignee] = $row;
			$object = new $entityClass();
			$object->setUuid($uuid);
			$object->setOrganisation(($row[5] ?? 'org-home'));
			$object->setOwner('intake');
			$object->setObject(['caseType' => $caseType, 'assignedGroup' => $team, 'status' => $status, 'confidentiality' => $level, 'assignee' => $assignee]);
			if ($this->asks(permissions: $permissions, schema: $schema, action: $action, uid: $uid, object: $object) === true) {
				$admitted[] = $uuid;
			}
		}

		return $admitted;
	}//end admitted()

	/**
	 * One single-object verdict, in the shape the checkout's handler takes.
	 *
	 * OpenRegister main asks one PermissionAsk; older checkouts took named arguments.
	 *
	 * @param object $permissions The permission handler.
	 * @param object $schema      The schema.
	 * @param string $action      The action.
	 * @param string $uid         The user.
	 * @param object $object      The object.
	 *
	 * @return bool The verdict.
	 */
	private function asks(object $permissions, object $schema, string $action, string $uid, object $object): bool {
		$askClass = 'OCA\\OpenRegister\\Service\\Object\\PermissionAsk';
		$first = ((new \ReflectionMethod($permissions, 'hasPermission'))->getParameters()[0] ?? null);
		if ($first?->getName() !== 'ask') {
			return $permissions->hasPermission(schema: $schema, action: $action, userId: $uid, objectOwner: 'intake', object: $object);
		}

		$ask = (new $askClass(schema: $schema, action: $action))->askedBy(userId: $uid, objectOwner: 'intake')->about(object: $object, register: null);
		return $permissions->hasPermission($ask);
	}//end asks()

	/**
	 * The cases the SQL list returns for one user.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<int, string>
	 */
	private function listed(string $uid): array {
		[, $rbac] = $this->handlers(uid: $uid);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => "'" . str_replace("'", "''", (string)$value) . "'");
		$queryBuilder = $this->createMock('OCP\\DB\\QueryBuilder\\IQueryBuilder');
		$queryBuilder->method('getConnection')->willReturn($connection);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$platform = 'Doctrine\\DBAL\\Platforms\\SqlitePlatform';
		$db->method('getDatabasePlatform')->willReturn(new $platform());

		$organisationClass = 'OCA\\OpenRegister\\Db\\MagicMapper\\MagicOrganizationHandler';
		$organisation = $this->createMock($organisationClass);
		$organisation->method('resolveOrganizationScope')->willReturn(['mode' => constant($organisationClass . '::SCOPE_IN'), 'uuids' => ['org-home']]);
		$organisation->method('isAdminOverrideEnabled')->willReturn(false);

		$searchClass = 'OCA\\OpenRegister\\Db\\MagicMapper\\MagicSearchHandler';
		$search = new $searchClass(
			$db,
			new NullLogger(),
			$rbac,
			$organisation,
			$this->createMock('OCA\\OpenRegister\\Service\\Object\\SchemaTypeConverter'),
			$this->createMock('OCA\\OpenRegister\\Service\\DateTimeNormalizer'),
			relatedRows: $this->createMock('OCA\\OpenRegister\\Service\\Query\\RelatedRowQueryApplier')
		);
		// OpenRegister main asks for one WhereClauseRequest over a MagicReadTable.
		$magic = 'OCA\\OpenRegister\\Db\\MagicMapper\\';
		if (method_exists($search, 'buildWhereClause') === true) {
			$conditions = $search->buildWhereClause(
				request: new ($magic . 'WhereClauseRequest')(query: [], table: new ($magic . 'MagicReadTable')(schema: $this->caseSchema()))
			);
		}

		if (method_exists($search, 'buildWhereClause') === false) {
			$conditions = $search->buildWhereConditionsSql(query: [], schema: $this->caseSchema());
		}

		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->sqliteCreateFunction('JSON_UNQUOTE', static fn ($value) => $value, 1);
		$pdo->exec(
			'CREATE TABLE t (_uuid TEXT, _owner TEXT, _organisation TEXT, _authorization TEXT, _deleted TEXT, _archived TEXT,'
			. ' _status TEXT, _expires TEXT, _published TEXT, _depublished TEXT,'
			. ' case_type TEXT, assigned_group TEXT, status TEXT, confidentiality TEXT, assignee TEXT)'
		);
		$insert = $pdo->prepare(
			"INSERT INTO t (_uuid, _owner, case_type, assigned_group, status, confidentiality, assignee, _organisation) VALUES (?, 'intake', ?, ?, ?, ?, ?, ?)"
		);
		foreach (self::CASES as $uuid => $row) {
			$insert->execute(array_merge([$uuid], array_slice($row, 0, 5), [($row[5] ?? 'org-home')]));
		}

		$where = '';
		if ($conditions !== []) {
			$where = ' WHERE ' . implode(' AND ', $conditions);
		}

		return $pdo->query('SELECT _uuid FROM t' . $where . ' ORDER BY _uuid')->fetchAll(PDO::FETCH_COLUMN);
	}//end listed()

	/**
	 * The cases a single read returns: the find query selects, then the verdict admits.
	 *
	 * The organisation boundary is the query's; the single-object verdict has none.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<int, string>
	 */
	private function readable(string $uid): array {
		return array_values(array_intersect($this->admitted(uid: $uid, action: 'read'), $this->listed(uid: $uid)));
	}//end readable()

	/**
	 * An intaker reads their own team's cases up to intern, on both paths.
	 *
	 * @return void
	 */
	public function testAnIntakerReadsTheirOwnTeamOnBothPaths(): void {
		self::assertSame(
			expected: ['c-1', 'c-2', 'c-5'],
			actual: $this->admitted(uid: 'anna', action: 'read'),
			message: 'c-5 through her team; c-4 is geheim, above what a team reads',
		);
		self::assertSame(expected: ['c-1', 'c-2', 'c-5'], actual: $this->listed(uid: 'anna'));
	}//end testAnIntakerReadsTheirOwnTeamOnBothPaths()

	/**
	 * An intaker edits, creates and adds documents only in Ontvangen; reads files in every status.
	 *
	 * @return void
	 */
	public function testAnIntakerEditsOnlyInTheRowsStatuses(): void {
		self::assertSame(['c-1'], $this->admitted(uid: 'anna', action: 'update'));
		self::assertSame(['c-1'], $this->admitted(uid: 'anna', action: 'create'));
		self::assertSame(['c-1'], $this->admitted(uid: 'anna', action: 'addFiles'));
		self::assertSame(['c-1', 'c-2'], $this->admitted(uid: 'anna', action: 'readFiles'));
		self::assertSame([], $this->admitted(uid: 'anna', action: 'deleteFiles'));
	}//end testAnIntakerEditsOnlyInTheRowsStatuses()

	/**
	 * A permit officer at geheim reads and changes every permit case, of every level below.
	 *
	 * @return void
	 */
	public function testALevelCoversTheLowerLevels(): void {
		self::assertSame(['c-1', 'c-2', 'c-3', 'c-4'], $this->admitted(uid: 'bram', action: 'read'));
		self::assertSame(['c-1', 'c-2', 'c-3', 'c-4'], $this->listed(uid: 'bram'));
		self::assertSame(['c-1', 'c-2', 'c-3', 'c-4'], $this->admitted(uid: 'bram', action: 'deleteFiles'));
	}//end testALevelCoversTheLowerLevels()

	/**
	 * An inspector reads files and changes nothing; the expired edit row grants nothing.
	 *
	 * @return void
	 */
	public function testAnInspectorReadsOnly(): void {
		self::assertSame(['c-1', 'c-2', 'c-3'], $this->admitted(uid: 'carla', action: 'read'));
		self::assertSame(['c-1', 'c-2', 'c-3'], $this->listed(uid: 'carla'));
		self::assertSame(['c-1', 'c-2', 'c-3'], $this->admitted(uid: 'carla', action: 'readFiles'));
		self::assertSame([], $this->admitted(uid: 'carla', action: 'update'));
		self::assertSame([], $this->admitted(uid: 'carla', action: 'addFiles'));
	}//end testAnInspectorReadsOnly()

	/**
	 * The assignee keeps their own case, which has no rights rows, outside any status.
	 *
	 * @return void
	 */
	public function testTheAssigneeKeepsTheirOwnRights(): void {
		self::assertSame(
			expected: ['c-3', 'c-5', 'c-7'],
			actual: $this->readable(uid: 'dirk'),
			message: 'c-3 and c-7 through his team; c-6 is in another organisation',
		);
		self::assertSame(expected: ['c-3', 'c-5', 'c-7'], actual: $this->listed(uid: 'dirk'));
		self::assertSame(['c-5'], $this->admitted(uid: 'dirk', action: 'update'));
		self::assertSame(['c-5'], $this->admitted(uid: 'dirk', action: 'addFiles'));
	}//end testTheAssigneeKeepsTheirOwnRights()

	/**
	 * The declared `handle` verb is the assignee's only: a rights row's update does not reach it.
	 *
	 * Asked of OpenRegister's own PermissionHandler, so this is the live half of
	 * tests/Unit/Access/CaseAccessParityTest's mutation rows (case-access-declared-not-guarded,
	 * Ruben 5 December 2026, option b).
	 *
	 * @return void
	 */
	public function testOnlyTheAssigneeHandles(): void {
		self::assertSame(expected: ['c-5'], actual: $this->admitted(uid: 'dirk', action: 'handle'));
		self::assertSame(expected: [], actual: $this->admitted(uid: 'bram', action: 'handle'), message: 'bram updates c-1 to c-4 through his rights row');
		self::assertSame(expected: [], actual: $this->admitted(uid: 'anna', action: 'handle'), message: 'anna updates c-1 through her own team row');
		self::assertSame(expected: [], actual: $this->admitted(uid: 'femke', action: 'handle'), message: 'femke reads through the assigned group');
	}//end testOnlyTheAssigneeHandles()

	/**
	 * A case type that switches `teamHandlesUnclaimed` on lets its handling team handle its unclaimed cases.
	 *
	 * The case portaliq files has a team and no assignee (the KvK move case, 7 Dec 2026); without
	 * this nobody may move it. Asked of OpenRegister's real PermissionHandler: the team member
	 * handles an unclaimed case of the opted-in type and reads its grants, a case assigned to
	 * somebody else stays theirs, a type that does not opt in keeps claim before acting, and a
	 * non-member gets nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/handling-team-takes-unclaimed-cases/specs/case-access-control/spec.md
	 */
	public function testATeamHandlesItsUnclaimedCasesWhereTheTypeSaysSo(): void {
		$this->caseTypeTeams = [
			['id' => 'ct-permit', 'teams' => ['team-vergunningen'], 'teamHandlesUnclaimed' => true],
			['id' => 'ct-other', 'teams' => ['team-elders'], 'teamHandlesUnclaimed' => false],
		];

		self::assertSame(
			expected: ['c-1', 'c-2', 'c-3', 'c-4'],
			actual: $this->admitted(uid: 'anna', action: 'handle'),
			message: 'anna is in team-vergunningen, the handling team of ct-permit, whose cases are all unclaimed',
		);
		self::assertSame(expected: ['c-1', 'c-2', 'c-3', 'c-4'], actual: $this->admitted(uid: 'anna', action: 'readGrants'));
		self::assertSame(expected: [], actual: $this->admitted(uid: 'gijs', action: 'handle'), message: 'team-elders handles ct-other, which does not opt in');
		self::assertSame(expected: [], actual: $this->admitted(uid: 'bram', action: 'handle'), message: 'bram is in no handling team');
		self::assertSame(expected: ['c-5'], actual: $this->admitted(uid: 'dirk', action: 'handle'), message: 'the assignee keeps their case');

		$this->caseTypeTeams = [['id' => 'ct-other', 'teams' => ['team-toezicht'], 'teamHandlesUnclaimed' => true]];
		$femke = $this->admitted(uid: 'femke', action: 'handle');
		self::assertNotContains(needle: 'c-5', haystack: $femke, message: 'c-5 is assigned to dirk, so it stays his');
		self::assertContains(needle: 'c-7', haystack: $femke, message: 'c-7 is an unclaimed ct-other case');
		self::assertSame(expected: [], actual: array_values(array_intersect($femke, ['c-1', 'c-2', 'c-3', 'c-4'])), message: 'ct-permit is not her team\'s');
	}//end testATeamHandlesItsUnclaimedCasesWhereTheTypeSaysSo()

	/**
	 * A rights row that names delete does not grant it: deleting a case stays with administrators.
	 *
	 * @return void
	 */
	public function testARightsRowNeverGrantsDelete(): void {
		self::assertSame(expected: [], actual: $this->admitted(uid: 'bram', action: 'delete'));
		self::assertSame(expected: ['c-1', 'c-2', 'c-3', 'c-4'], actual: $this->admitted(uid: 'bram', action: 'update'));
	}//end testARightsRowNeverGrantsDelete()

	/**
	 * A member of a case's assigned group reads it, on both paths.
	 *
	 * @return void
	 */
	public function testAMemberOfTheAssignedGroupReadsTheCase(): void {
		self::assertSame(expected: ['c-3', 'c-7'], actual: $this->readable(uid: 'femke'), message: 'c-6 belongs to another organisation');
		self::assertSame(expected: ['c-3', 'c-7'], actual: $this->listed(uid: 'femke'), message: 'c-6 belongs to another organisation');
	}//end testAMemberOfTheAssignedGroupReadsTheCase()

	/**
	 * The group reads up to and including vertrouwelijk; above it, or without a known level, it reads nothing.
	 *
	 * @return void
	 */
	public function testTheGroupReadStopsAboveVertrouwelijk(): void {
		$admitted = $this->admitted(uid: 'femke', action: 'read');
		$listed = $this->listed(uid: 'femke');

		self::assertContains(needle: 'c-7', haystack: $admitted, message: 'vertrouwelijk');
		self::assertContains(needle: 'c-7', haystack: $listed, message: 'vertrouwelijk');
		foreach (['c-8' => 'confidentieel', 'c-9' => 'no level', 'c-10' => 'an unknown level'] as $case => $why) {
			self::assertNotContains(needle: $case, haystack: $admitted, message: $why);
			self::assertNotContains(needle: $case, haystack: $listed, message: $why);
		}
	}//end testTheGroupReadStopsAboveVertrouwelijk()

	/**
	 * Reading is all the assigned group gives: no change, no move, no files.
	 *
	 * @return void
	 */
	public function testTheAssignedGroupChangesNothing(): void {
		foreach (['update', 'delete', 'create', 'readFiles', 'addFiles', 'deleteFiles'] as $action) {
			self::assertSame(expected: [], actual: $this->admitted(uid: 'femke', action: $action), message: $action);
		}
	}//end testTheAssignedGroupChangesNothing()

	/**
	 * A member of the same group in another organisation does not list that organisation's case.
	 *
	 * @return void
	 */
	public function testTheSameGroupInAnotherOrganisationDoesNotList(): void {
		self::assertNotContains(needle: 'c-6', haystack: $this->listed(uid: 'femke'));
		self::assertNotContains(needle: 'c-6', haystack: $this->listed(uid: 'dirk'));
		self::assertNotContains(needle: 'c-6', haystack: $this->readable(uid: 'femke'), message: 'single read');
	}//end testTheSameGroupInAnotherOrganisationDoesNotList()

	/**
	 * Taken out of the group, a reader loses the case.
	 *
	 * @return void
	 */
	public function testLeavingTheGroupLosesTheCase(): void {
		$this->groupsOf['femke'] = [];

		self::assertSame(expected: [], actual: $this->admitted(uid: 'femke', action: 'read'));
		self::assertSame(expected: [], actual: $this->listed(uid: 'femke'));
	}//end testLeavingTheGroupLosesTheCase()

	/**
	 * A user in no case's group reads none of them.
	 *
	 * @return void
	 */
	public function testANonMemberReadsNothing(): void {
		self::assertSame(expected: [], actual: $this->admitted(uid: 'gijs', action: 'read'));
		self::assertSame(expected: [], actual: $this->listed(uid: 'gijs'));
	}//end testANonMemberReadsNothing()
}//end class
