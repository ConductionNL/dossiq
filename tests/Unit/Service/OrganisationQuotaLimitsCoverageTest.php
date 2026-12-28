<?php

/**
 * OrganisationQuotaLimits save failure tests.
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
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\OrganisationQuotaLimits;
use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCA\OpenRegister\Db\Organisation;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A limit the mapper cannot save is logged and reported as not written.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\OrganisationQuotaLimits::class)]
#[UsesClass(\OCA\Dossiq\Service\OrganisationLookup::class)]
class OrganisationQuotaLimitsCoverageTest extends TestCase {

	/**
	 * A failing update answers false and logs the tenant, the quota type and the failure.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndNotReportedAsWritten(): void {
		$mapper = new class {
			/**
			 * Every save fails.
			 *
			 * @param object $organisation The organisation.
			 *
			 * @return never
			 */
			public function update(object $organisation): never {
				throw new RuntimeException('database locked');
			}
		};

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		$organisation = new Organisation();
		$organisation->setUuid('tenant-a');
		$resolver = $this->createMock(originalClassName: TenantOrganisationResolver::class);
		$resolver->method('findOrganisation')->willReturn($organisation);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: failed to write a quota limit onto the organisation',
			['tenantId' => 'tenant-a', 'quotaType' => 'api_calls_per_hour', 'exception' => 'database locked']
		);

		$limits = new OrganisationQuotaLimits(appManager: $appManager, container: $container, organisations: $resolver, logger: $logger);

		self::assertFalse(condition: $limits->write(tenantId: 'tenant-a', quotaType: 'api_calls_per_hour', limit: 500));
		self::assertSame(expected: 500, actual: $organisation->getRequestQuota(), message: 'the limit was set before the save failed');
	}//end testAFailingSaveIsLoggedAndNotReportedAsWritten()
}//end class
