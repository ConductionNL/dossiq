<?php

/**
 * TenantQuotaService write-failure coverage tests.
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
 * @spec openspec/specs/tenant-quotas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\OrganisationQuotaLimits;
use OCA\Dossiq\Service\TenantQuotaService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Seeding and resetting quotas when OpenRegister is missing or refuses the write.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TenantQuotaService::class)]
class TenantQuotaServiceCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The organisation limits.
	 *
	 * @var OrganisationQuotaLimits&MockObject
	 */
	private OrganisationQuotaLimits $limits;

	/**
	 * The service over the given installed apps and object service.
	 *
	 * @param array<int, string> $apps          The installed apps.
	 * @param object|null        $objectService The object service the container hands out.
	 *
	 * @return TenantQuotaService
	 */
	private function service(array $apps, ?object $objectService = null): TenantQuotaService {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($apps);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->limits = $this->createMock(originalClassName: OrganisationQuotaLimits::class);
		$this->limits->method('owns')->willReturnCallback(
			static fn (string $quotaType): bool => array_key_exists($quotaType, OrganisationQuotaLimits::COLUMNS)
		);

		return new TenantQuotaService(
			appManager: $appManager,
			container: $container,
			logger: $this->logger,
			organisationLimits: $this->limits
		);
	}//end service()

	/**
	 * An object service whose every save fails, counting the attempts.
	 *
	 * @return object
	 */
	private function failingStore(): object {
		return new class {
			/**
			 * The save attempts.
			 *
			 * @var integer
			 */
			public int $attempts = 0;

			/**
			 * Fail the save.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The options.
			 * @param boolean              $_rbac         RBAC.
			 * @param boolean              $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->attempts++;
				throw new RuntimeException('register offline');
			}//end saveObject()
		};
	}//end failingStore()

	/**
	 * Without OpenRegister nothing is seeded and no limit is written.
	 *
	 * @return void
	 */
	public function testInitializeWithoutOpenRegisterSeedsNothing(): void {
		$service = $this->service(apps: ['files']);
		$this->limits->expects($this->never())->method('write');

		$this->assertSame(expected: [], actual: $service->initialize(tenantId: 'tenant-a', tier: 'basic'));
	}//end testInitializeWithoutOpenRegisterSeedsNothing()

	/**
	 * Every failed row write is logged and left out of the seeded rows.
	 *
	 * @return void
	 */
	public function testInitializeLeavesOutRowsWhoseWriteFailed(): void {
		$store   = $this->failingStore();
		$service = $this->service(apps: ['openregister'], objectService: $store);
		$this->logger->expects($this->exactly(count: 4))->method('error')->with(
			'Dossiq: quota initialise write failed',
			['exception' => 'register offline']
		);

		$this->assertSame(expected: [], actual: $service->initialize(tenantId: 'tenant-a', tier: 'basic'));
		$this->assertSame(expected: 4, actual: $store->attempts);
	}//end testInitializeLeavesOutRowsWhoseWriteFailed()

	/**
	 * A due reset whose write fails is logged, and the reset quota is still answered.
	 *
	 * @return void
	 */
	public function testResetWhoseWriteFailsIsLoggedAndStillAnswered(): void {
		$store   = $this->failingStore();
		$service = $this->service(apps: ['openregister'], objectService: $store);
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: persistQuota failed',
			['exception' => 'register offline']
		);

		$reset = $service->resetIfDue(
			quota: ['id' => 'q-1', 'quotaType' => 'cases_per_month', 'currentUsage' => 42, 'resetAt' => '2020-01-01T00:00:00Z']
		);

		$this->assertSame(expected: 0, actual: $reset['currentUsage']);
		$this->assertGreaterThan(expected: time(), actual: strtotime($reset['resetAt']));
		$this->assertSame(expected: 1, actual: $store->attempts);
	}//end testResetWhoseWriteFailsIsLoggedAndStillAnswered()
}//end class
