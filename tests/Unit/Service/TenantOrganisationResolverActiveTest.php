<?php

/**
 * Tests for TenantOrganisationResolver::resolveActive(): the tenant of the
 * session's active OpenRegister organisation.
 *
 * Every way the active organisation can be missing (no OpenRegister, the
 * organisation service failing, no active organisation, one without a uuid,
 * one whose stored row cannot be read) must give no tenant, with the two
 * failures that hide a real problem logged.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCA\OpenRegister\Db\Organisation;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The active organisation's tenant.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TenantOrganisationResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\OrganisationLookup::class)]
class TenantOrganisationResolverActiveTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * An organisation row.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Organisation
	 */
	private function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setSlug('zuiddrecht');
		$organisation->setStatus('active');
		$organisation->setName('Gemeente Zuiddrecht');
		$organisation->setStorageQuota(1024);
		$organisation->setRequestQuota(500);
		return $organisation;
	}//end organisation()

	/**
	 * The resolver over an organisation service and a mapper.
	 *
	 * @param mixed                       $active       What getActiveOrganisation() answers (a Throwable is thrown).
	 * @param array<string, Organisation> $stored       The stored rows by uuid.
	 * @param bool                        $openRegister Whether OpenRegister is installed.
	 *
	 * @return TenantOrganisationResolver
	 */
	private function resolver(mixed $active, array $stored = [], bool $openRegister = true): TenantOrganisationResolver {
		$service = new class($active) {
			/**
			 * Constructor.
			 *
			 * @param mixed $active The answer.
			 */
			public function __construct(private mixed $active) {
			}//end __construct()

			/**
			 * The active organisation.
			 *
			 * @return mixed
			 */
			public function getActiveOrganisation(): mixed {
				if ($this->active instanceof \Throwable) {
					throw $this->active;
				}
				return $this->active;
			}//end getActiveOrganisation()
		};
		$mapper = new class($stored) {
			/**
			 * Constructor.
			 *
			 * @param array<string, Organisation> $stored The rows.
			 */
			public function __construct(private array $stored) {
			}//end __construct()

			/**
			 * Find by uuid.
			 *
			 * @param string $uuid The uuid.
			 *
			 * @return Organisation
			 */
			public function findByUuid(string $uuid): Organisation {
				return ($this->stored[$uuid] ?? throw new RuntimeException('does not exist'));
			}//end findByUuid()
		};

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($openRegister === true ? ['openregister'] : []);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\\OpenRegister\\Service\\OrganisationService' => $service,
				'OCA\\OpenRegister\\Db\\OrganisationMapper' => $mapper,
			}
		);

		return new TenantOrganisationResolver(appManager: $apps, container: $container, logger: $this->logger);
	}//end resolver()

	/**
	 * The active organisation's stored row is projected as the tenant.
	 *
	 * @return void
	 */
	public function testTheActiveOrganisationIsTheTenant(): void {
		$this->logger->expects($this->never())->method($this->anything());

		$tenant = $this->resolver(active: $this->organisation(uuid: 'org-1'), stored: ['org-1' => $this->organisation(uuid: 'org-1')])->resolveActive();

		self::assertSame(
			[
				'uuid' => 'org-1',
				'id' => 'org-1',
				'slug' => 'zuiddrecht',
				'status' => 'active',
				'displayName' => 'Gemeente Zuiddrecht',
				'storageQuota' => 1024,
				'requestQuota' => 500,
			],
			$tenant
		);
	}//end testTheActiveOrganisationIsTheTenant()

	/**
	 * Without OpenRegister there is no active tenant, and the container is never asked.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterThereIsNoActiveTenant(): void {
		self::assertNull($this->resolver(active: new RuntimeException('must not be asked'), openRegister: false)->resolveActive());
	}//end testWithoutOpenRegisterThereIsNoActiveTenant()

	/**
	 * A failing organisation service is an error line and no tenant.
	 *
	 * @return void
	 */
	public function testAFailingOrganisationServiceIsLogged(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: could not read the active organisation from OpenRegister; no tenant',
			['exception' => 'no session']
		);

		self::assertNull($this->resolver(active: new RuntimeException('no session'))->resolveActive());
	}//end testAFailingOrganisationServiceIsLogged()

	/**
	 * No active organisation, or one without a uuid, is no tenant and no log line.
	 *
	 * @return void
	 */
	public function testNoActiveOrganisationOrNoUuidIsNoTenant(): void {
		$this->logger->expects($this->never())->method($this->anything());

		self::assertNull($this->resolver(active: null)->resolveActive());
		self::assertNull($this->resolver(active: new Organisation())->resolveActive());
	}//end testNoActiveOrganisationOrNoUuidIsNoTenant()

	/**
	 * An active organisation without a readable stored row is a warning and no tenant.
	 *
	 * @return void
	 */
	public function testAnActiveOrganisationWithoutAStoredRowIsAWarning(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq: the active organisation has no readable stored row; no tenant',
			['organisation' => 'org-gone']
		);

		self::assertNull($this->resolver(active: $this->organisation(uuid: 'org-gone'))->resolveActive());
	}//end testAnActiveOrganisationWithoutAStoredRowIsAWarning()
}//end class
