<?php

/**
 * TenantService admin check, anchor naming and container-failure tests.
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

use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCA\Dossiq\Service\TenantService;
use OCA\Dossiq\Tests\Support\MakesTenantAnchors;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Covers what TenantServiceTest leaves out.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TenantService::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantOrganisationResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\OrganisationLookup::class)]
class TenantServiceCoverageTest extends TestCase {
	use MakesTenantAnchors;

	private const ORG = '0f9e8d7c-6b5a-4321-8fed-cba987654321';

	/**
	 * Set up the anchor store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->startAnchorStore();
	}//end setUp()

	/**
	 * An organisation without slug or name is anchored under its uuid.
	 *
	 * @return void
	 */
	public function testANamelessOrganisationIsAnchoredUnderItsUuid(): void {
		$this->givenOrganisation(uuid: self::ORG, slug: '', name: '');

		$this->assertTrue(condition: $this->realTenantService()->ensureAuditAnchor(organisationUuid: self::ORG));
		$anchors = $this->storedAnchors();
		$this->assertSame(expected: [self::ORG], actual: array_column($anchors, 'slug'));
		$this->assertSame(expected: [self::ORG], actual: array_column($anchors, 'displayName'));
	}//end testANamelessOrganisationIsAnchoredUnderItsUuid()

	/**
	 * Platform admin is the Nextcloud admin group.
	 *
	 * @return void
	 */
	public function testPlatformAdminAsksTheGroupManager(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnMap([['admin', true], ['jan', false]]);
		$service = $this->service(groups: $groups, container: $this->createMock(originalClassName: ContainerInterface::class));

		$this->assertTrue(condition: $service->isPlatformAdmin(userId: 'admin'));
		$this->assertFalse(condition: $service->isPlatformAdmin(userId: 'jan'));
	}//end testPlatformAdminAsksTheGroupManager()

	/**
	 * An ObjectService the container cannot build answers false and is logged.
	 *
	 * @return void
	 */
	public function testAnUnresolvableObjectServiceAnswersFalse(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Dossiq: could not resolve ObjectService for the tenant audit anchor',
			['exception' => 'not registered']
		);

		$service = $this->service(groups: $this->createMock(originalClassName: IGroupManager::class), container: $container, logger: $logger);

		$this->assertFalse(condition: $service->ensureAuditAnchor(organisationUuid: self::ORG));
	}//end testAnUnresolvableObjectServiceAnswersFalse()

	/**
	 * A TenantService on an instance with OpenRegister installed.
	 *
	 * @param IGroupManager        $groups    The group manager.
	 * @param ContainerInterface   $container The container.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return TenantService
	 */
	private function service(IGroupManager $groups, ContainerInterface $container, ?LoggerInterface $logger = null): TenantService {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$logger = ($logger ?? $this->createMock(originalClassName: LoggerInterface::class));

		return new TenantService(
			groupManager: $groups,
			organisations: new TenantOrganisationResolver(appManager: $apps, container: $container, logger: $logger),
			appManager: $apps,
			container: $container,
			logger: $logger,
		);
	}//end service()
}//end class
