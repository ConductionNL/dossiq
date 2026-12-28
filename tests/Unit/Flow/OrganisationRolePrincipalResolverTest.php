<?php

/**
 * OrganisationRolePrincipalResolver: an organisation role answers a flow step.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\DossiqPrincipalResolverListener;
use OCA\Dossiq\Flow\OrganisationRolePrincipalResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\EventDispatcher\Event;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The `role` type resolves an organisatieRol, by id or name, to its group's members now.
 */
#[UsesClass(\OCA\Dossiq\Service\Team\RoleTree::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Flow\OrganisationRolePrincipalResolver::class)]
#[CoversClass(\OCA\Dossiq\Flow\DossiqPrincipalResolverListener::class)]
#[CoversClass(\OCA\Dossiq\Flow\OrganisationRoleMembers::class)]
class OrganisationRolePrincipalResolverTest extends TestCase {

	/**
	 * The organisation roles: two spellings of one role on two groups, one bound to admin, one unbound.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function roles(): array {
		return [
			['id' => 'r-hoofd', 'roleName' => 'Afdelingshoofd', 'ncGroupId' => 'afdelingshoofden'],
			['@self' => ['id' => 'r-hoofd-2'], 'roleName' => 'afdelingshoofd', 'ncGroupId' => 'hoofden-oud'],
			['id' => 'r-beheer', 'roleName' => 'Beheer', 'ncGroupId' => 'admin'],
			['id' => 'r-leeg', 'roleName' => 'Griffier', 'ncGroupId' => ''],
		];
	}//end roles()

	/**
	 * Group members, by group id; mutable so a test can change a membership.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $members = [
		'afdelingshoofden' => ['wouter', 'annemiek'],
		'hoofden-oud'      => ['annemiek', 'daan'],
		'admin'            => ['admin'],
	];

	/**
	 * An object service answering with fixed rows and recording its queries.
	 *
	 * @param array<int, mixed> $rows The rows.
	 *
	 * @return object The stub.
	 */
	private static function objectService(array $rows): object {
		return new class($rows) {
			/**
			 * Every query received.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, mixed> $rows The rows.
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * Every scope flag received with a query.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $scopes = [];

			/**
			 * Answer a search.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope The scope flags (`_rbac`, `_multitenancy`).
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				$this->queries[] = $query;
				$this->scopes[] = $scope;

				return $this->rows;
			}
		};
	}//end objectService()

	/**
	 * The resolver over the given store, or over no configured role schema.
	 *
	 * @param object|null $store  The object service.
	 * @param string      $schema The organisation-role schema id.
	 *
	 * @return OrganisationRolePrincipalResolver The resolver.
	 */
	private function resolver(?object $store, string $schema = '12'): OrganisationRolePrincipalResolver {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => '3',
				'organisatie_rol_schema' => $schema,
				default => '',
			}
		);

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			function (string $gid): ?IGroup {
				if (isset($this->members[$gid]) === false) {
					return null;
				}

				$users = [];
				foreach ($this->members[$gid] as $uid) {
					$user = $this->createMock(originalClassName: IUser::class);
					$user->method('getUID')->willReturn($uid);
					$users[] = $user;
				}

				$group = $this->createMock(originalClassName: IGroup::class);
				$group->method('getUsers')->willReturn($users);

				return $group;
			}
		);

		return new OrganisationRolePrincipalResolver(settingsService: $settings, groupManager: $groups);
	}//end resolver()

	/**
	 * The type is `role`.
	 *
	 * @return void
	 */
	public function testTheTypeIsRole(): void {
		$this->assertSame(expected: 'role', actual: $this->resolver(store: null)->type());
	}//end testTheTypeIsRole()

	/**
	 * A name matches every spelling of the role and answers the members of all their groups, sorted, once each.
	 *
	 * @return void
	 */
	public function testANameResolvesEverySpellingToItsGroupsMembers(): void {
		$store = self::objectService(rows: self::roles());

		$this->assertSame(
			expected: ['annemiek', 'daan', 'wouter'],
			actual: $this->resolver(store: $store)->resolve(id: ' AFDELINGSHOOFD ')
		);
		$this->assertSame(expected: 500, actual: $store->queries[0]['_limit']);
		// Unscoped: a task is also created from a background job, without a session.
		$this->assertSame(expected: false, actual: $store->scopes[0]['_rbac']);
	}//end testANameResolvesEverySpellingToItsGroupsMembers()

	/**
	 * An id names one role, also when the id sits only in `@self`.
	 *
	 * @return void
	 */
	public function testAnIdNamesOneRole(): void {
		$resolver = $this->resolver(store: self::objectService(rows: self::roles()));

		$this->assertSame(expected: ['annemiek', 'wouter'], actual: $resolver->resolve(id: 'r-hoofd'));
		$this->assertSame(expected: ['annemiek', 'daan'], actual: $resolver->resolve(id: 'r-hoofd-2'));
	}//end testAnIdNamesOneRole()

	/**
	 * Whoever holds the role now answers: a membership change shows at the next question.
	 *
	 * @return void
	 */
	public function testTheRoleIsReResolvedAfterAMembershipChange(): void {
		$resolver = $this->resolver(store: self::objectService(rows: self::roles()));
		$this->assertSame(expected: ['annemiek', 'wouter'], actual: $resolver->resolve(id: 'r-hoofd'));

		$this->members['afdelingshoofden'] = ['annemiek'];

		$this->assertSame(expected: ['annemiek'], actual: $resolver->resolve(id: 'r-hoofd'));
	}//end testTheRoleIsReResolvedAfterAMembershipChange()

	/**
	 * A role bound to admin, a role without a group, an unknown role and an empty id resolve to nobody.
	 *
	 * @return void
	 */
	public function testNobodyForAdminUnboundUnknownOrEmpty(): void {
		$resolver = $this->resolver(store: self::objectService(rows: self::roles()));

		$this->assertSame(expected: [], actual: $resolver->resolve(id: 'Beheer'));
		$this->assertSame(expected: [], actual: $resolver->resolve(id: 'Griffier'));
		$this->assertSame(expected: [], actual: $resolver->resolve(id: 'Burgemeester'));
		$this->assertSame(expected: [], actual: $resolver->resolve(id: '  '));
	}//end testNobodyForAdminUnboundUnknownOrEmpty()

	/**
	 * A role whose group was deleted in Nextcloud adds nobody; the role's other groups still answer.
	 *
	 * @return void
	 */
	public function testADeletedGroupAddsNobody(): void {
		$resolver = $this->resolver(store: self::objectService(rows: self::roles()));
		unset($this->members['hoofden-oud']);

		$this->assertSame(expected: [], actual: $resolver->resolve(id: 'r-hoofd-2'));
		$this->assertSame(expected: ['annemiek', 'wouter'], actual: $resolver->resolve(id: 'Afdelingshoofd'));
	}//end testADeletedGroupAddsNobody()

	/**
	 * Without a configured role schema nothing is read and nobody answers.
	 *
	 * @return void
	 */
	public function testNobodyWithoutARoleSchema(): void {
		$store = self::objectService(rows: self::roles());

		$this->assertSame(expected: [], actual: $this->resolver(store: $store, schema: '')->resolve(id: 'Afdelingshoofd'));
		$this->assertSame(expected: [], actual: $store->queries);
	}//end testNobodyWithoutARoleSchema()

	/**
	 * The listener registers the resolver on the engine's event and ignores other events.
	 *
	 * @return void
	 */
	public function testTheListenerContributesTheRoleType(): void {
		$resolver = $this->resolver(store: null);
		$listener = new DossiqPrincipalResolverListener(resolver: $resolver, logger: new NullLogger());

		$event = new RegisterPrincipalResolversEvent();
		$listener->handle(event: new Event());
		$listener->handle(event: $event);

		$this->assertSame(expected: ['role' => $resolver], actual: $event->resolvers);
	}//end testTheListenerContributesTheRoleType()

	/**
	 * A `role` type another app already claims is left to it, without failing.
	 *
	 * @return void
	 */
	public function testAClaimedRoleTypeIsLeftToItsOwner(): void {
		$first = new class implements IPrincipalResolver {
			/**
			 * The type.
			 *
			 * @return string `role`.
			 */
			public function type(): string {
				return 'role';
			}

			/**
			 * Nobody.
			 *
			 * @param string $id The id.
			 *
			 * @return array<int, string> No users.
			 */
			public function resolve(string $id): array {
				return [];
			}
		};
		$event = new RegisterPrincipalResolversEvent();
		$event->registerResolver(resolver: $first);

		(new DossiqPrincipalResolverListener(resolver: $this->resolver(store: null), logger: new NullLogger()))->handle(event: $event);

		$this->assertSame(expected: ['role' => $first], actual: $event->resolvers);
	}//end testAClaimedRoleTypeIsLeftToItsOwner()
}//end class
