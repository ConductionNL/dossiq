<?php

/**
 * Coverage tests for WorkflowStepAuthorizationResolver.
 *
 * Covers the routing rule's single role and fallback, the per-pass cache, and
 * the three ways the roleType source is unavailable or the lookup fails.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\WorkflowStepAuthorizationResolver;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the uncovered branches of WorkflowStepAuthorizationResolver::resolveGroupIds().
 *
 * @spec openspec/changes/archive/2026-06-15-migrate-role-routing-to-or-rbac/tasks.md#P-6.1
 */
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[CoversClass(\OCA\Dossiq\Service\WorkflowStepAuthorizationResolver::class)]
final class WorkflowStepAuthorizationResolverCoverageTest extends TestCase {

	/**
	 * A resolver over the given object service and config.
	 *
	 * @param object|null           $objectService The object service, or null when OpenRegister is missing.
	 * @param array<string, string> $config        Config values by key.
	 * @param LoggerInterface|null  $logger        The logger.
	 *
	 * @return WorkflowStepAuthorizationResolver
	 */
	private function resolver(?object $objectService, array $config = ['register' => '1', 'role_type_schema' => '7'], ?LoggerInterface $logger = null): WorkflowStepAuthorizationResolver {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($config[$key] ?? '')
		);

		return new WorkflowStepAuthorizationResolver($settings, $logger ?? $this->createMock(originalClassName: LoggerInterface::class));
	}

	/**
	 * A counting object service answering roleTypes from a map.
	 *
	 * @param array<string, array<string, mixed>> $roleTypes RoleTypes by id.
	 *
	 * @return object
	 */
	private function objects(array $roleTypes): object {
		return new class ($roleTypes) {
			/** @var array<int, string> */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $roleTypes RoleTypes.
			 */
			public function __construct(public array $roleTypes) {
			}

			/**
			 * Stand-in for find().
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): ?array {
				$this->calls[] = $id . '@' . $options?->register . '/' . $options?->schema;
				return $this->roleTypes[$id] ?? null;
			}
		};
	}

	/**
	 * The routing rule's single roleType and fallback both resolve.
	 *
	 * @return void
	 */
	public function testRoutingRuleRoleTypeAndFallbackResolve(): void {
		$objects = $this->objects(['role-a' => ['ncGroupId' => ' groep-a '], 'role-f' => ['ncGroupId' => 'groep-f']]);

		$groups = $this->resolver($objects)->resolveGroupIds(['routingRule' => ['roleType' => 'role-a', 'roleTypes' => ['', 'role-a'], 'fallback' => 'role-f']]);

		self::assertSame(['groep-a', 'groep-f'], $groups);
		self::assertSame(['role-a@1/7', 'role-f@1/7'], $objects->calls);
	}

	/**
	 * A roleType is loaded once per resolver, mapped or not.
	 *
	 * @return void
	 */
	public function testRoleTypesAreCachedAcrossCalls(): void {
		$objects  = $this->objects(['role-a' => ['ncGroupId' => 'groep-a'], 'role-b' => []]);
		$resolver = $this->resolver($objects);

		self::assertSame(['groep-a'], $resolver->resolveGroupIds(['assigneeRole' => 'role-a', 'allowedRoles' => ['role-b']]));
		self::assertSame(['groep-a'], $resolver->resolveGroupIds(['assigneeRole' => 'role-a', 'allowedRoles' => ['role-b']]));
		self::assertCount(2, $objects->calls);
	}

	/**
	 * Without OpenRegister nothing resolves.
	 *
	 * @return void
	 */
	public function testNoObjectServiceResolvesToNoGroup(): void {
		self::assertSame([], $this->resolver(null)->resolveGroupIds(['assigneeRole' => 'role-a']));
	}

	/**
	 * Without the register or roleType schema configured nothing is read.
	 *
	 * @return void
	 */
	public function testUnconfiguredSchemaResolvesToNoGroup(): void {
		$objects = $this->objects(['role-a' => ['ncGroupId' => 'groep-a']]);

		self::assertSame([], $this->resolver($objects, ['register' => '1'])->resolveGroupIds(['assigneeRole' => 'role-a']));
		self::assertSame([], $this->resolver($objects, ['role_type_schema' => '7'])->resolveGroupIds(['assigneeRole' => 'role-a']));
		self::assertSame([], $objects->calls);
	}

	/**
	 * A failing lookup is logged and resolves to no group.
	 *
	 * @return void
	 */
	public function testFailingLookupIsLoggedAndResolvesToNoGroup(): void {
		$objects = new class {
			/**
			 * Stand-in for find() that always fails.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws RuntimeException Always.
			 */
			public function find(string $id, mixed $options = null): array {
				throw new RuntimeException('boom');
			}
		};
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'WorkflowStepAuthorizationResolver: roleType lookup failed',
			['roleType' => 'role-a', 'exception' => 'boom']
		);

		self::assertSame([], $this->resolver($objects, logger: $logger)->resolveGroupIds(['assigneeRole' => 'role-a']));
	}
}
