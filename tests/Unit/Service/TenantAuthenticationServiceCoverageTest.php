<?php

/**
 * TenantAuthenticationService no-OpenRegister and empty-input tests.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/multi-tenancy/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\TenantAuthenticationService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TenantAuthenticationService::class)]
#[UsesClass(\OCA\Dossiq\Service\Tenant\MandateMatrix::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class TenantAuthenticationServiceCoverageTest extends TestCase {

	/**
	 * The service over the given object service, or without OpenRegister when null.
	 *
	 * @param object|null $objectService The object service.
	 *
	 * @return TenantAuthenticationService The service.
	 */
	private function service(?object $objectService): TenantAuthenticationService {
		$installed = ['openregister'];
		if ($objectService === null) {
			$installed = ['files'];
		}

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($installed);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new TenantAuthenticationService(
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * Without OpenRegister nobody has a role and nobody belongs to a tenant.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegister(): void {
		$service = $this->service(objectService: null);

		$this->assertNull(actual: $service->resolveUserRole(tenantId: 't-1', userId: 'anna'));
		$this->assertSame(expected: [], actual: $service->listTenantsForUser(userId: 'anna'));
	}//end testWithoutOpenRegister()

	/**
	 * A store answering something other than rows lists no tenants.
	 *
	 * @return void
	 */
	public function testNonListMembershipsListNoTenants(): void {
		$store = new class {
			/**
			 * Not a list.
			 *
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         RBAC.
			 * @param bool                 $_multitenancy Multitenancy.
			 *
			 * @return mixed Not an array.
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): mixed {
				return null;
			}//end findAll()
		};

		$this->assertSame(expected: [], actual: $this->service(objectService: $store)->listTenantsForUser(userId: 'anna'));
	}//end testNonListMembershipsListNoTenants()

	/**
	 * An empty tenant or user is never a member, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testEmptyIdsAreNoMember(): void {
		$store = new class {
			/**
			 * Must not be asked.
			 *
			 * @return array<int, mixed> Never.
			 */
			public function findAll(): array {
				throw new \LogicException('looked up');
			}//end findAll()
		};
		$service = $this->service(objectService: $store);

		$this->assertFalse(condition: $service->isMemberOf(tenantId: '', userId: 'anna'));
		$this->assertFalse(condition: $service->isMemberOf(tenantId: 't-1', userId: ''));
	}//end testEmptyIdsAreNoMember()
}//end class
