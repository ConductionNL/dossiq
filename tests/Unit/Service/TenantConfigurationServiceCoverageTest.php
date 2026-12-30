<?php

/**
 * TenantConfigurationService read fallbacks and feature-flag tests.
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
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-08-configuration-branding/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Tenant\TenantBrandingSanitiser;
use OCA\Dossiq\Service\TenantConfigurationService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TenantConfigurationService::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class TenantConfigurationServiceCoverageTest extends TestCase {

	/**
	 * The service over the given object service, or without OpenRegister when null.
	 *
	 * @param object|null $objectService The object service.
	 *
	 * @return TenantConfigurationService The service.
	 */
	private function service(?object $objectService): TenantConfigurationService {
		$appManager = $this->createMock(IAppManager::class);
		$installed  = ['openregister'];
		if ($objectService === null) {
			$installed = ['files'];
		}

		$appManager->method('getInstalledApps')->willReturn($installed);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new TenantConfigurationService(
			appManager: $appManager,
			container: $container,
			sanitiser: new TenantBrandingSanitiser(),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end service()

	/**
	 * An object service answering the given rows (or failing) and recording saves.
	 *
	 * @param array<int, mixed>|null $rows The rows, null to fail the read.
	 *
	 * @return object The stand-in.
	 */
	private function store(?array $rows): object {
		return new class($rows) {
			/**
			 * The saves, in order.
			 *
			 * @var array<int, array{object: array<string, mixed>, uuid: string|null}>
			 */
			public array $saves = [];

			/**
			 * Constructor.
			 *
			 * @param array<int, mixed>|null $rows The rows, null to fail.
			 */
			public function __construct(private readonly ?array $rows) {
			}//end __construct()

			/**
			 * The rows.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function findAll(array $config = []): array {
				if ($this->rows === null) {
					throw new RuntimeException('read failed');
				}

				return $this->rows;
			}//end findAll()

			/**
			 * Records the save and answers the object.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed> The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saves[] = ['object' => $object, 'uuid' => $options->uuid];
				return $object;
			}//end saveObject()
		};
	}//end store()

	/**
	 * Without OpenRegister there is no configuration, and a flag is answered unsaved.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegister(): void {
		$service = $this->service(objectService: null);

		$this->assertNull(actual: $service->getConfig(tenantId: 't-1'));
		$this->assertSame(
			expected: ['tenantRef' => 't-1', 'features' => ['beta']],
			actual: $service->setFeatureFlag(tenantId: 't-1', flag: 'beta', enabled: true)
		);
	}//end testWithoutOpenRegister()

	/**
	 * A failing read is no configuration.
	 *
	 * @return void
	 */
	public function testFailingReadIsNoConfiguration(): void {
		$this->assertNull(actual: $this->service(objectService: $this->store(rows: null))->getConfig(tenantId: 't-1'));
	}//end testFailingReadIsNoConfiguration()

	/**
	 * No row is no configuration.
	 *
	 * @return void
	 */
	public function testNoRowIsNoConfiguration(): void {
		$this->assertNull(actual: $this->service(objectService: $this->store(rows: []))->getConfig(tenantId: 't-1'));
	}//end testNoRowIsNoConfiguration()

	/**
	 * Disabling a flag removes it from the stored row and saves under the row's id.
	 *
	 * @return void
	 */
	public function testDisablingAFlagRemovesIt(): void {
		$store = $this->store(rows: [['id' => 'cfg-1', 'tenantRef' => 't-1', 'features' => ['a', 'b', 'a', '']]]);

		$next = $this->service(objectService: $store)->setFeatureFlag(tenantId: 't-1', flag: 'a', enabled: false);

		$this->assertSame(expected: ['b'], actual: $next['features']);
		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(expected: 'cfg-1', actual: $store->saves[0]['uuid']);
		$this->assertSame(expected: ['b'], actual: $store->saves[0]['object']['features']);
	}//end testDisablingAFlagRemovesIt()

	/**
	 * Enabling a flag adds it once to the stored row and saves under the row's id.
	 *
	 * @spec openspec/specs/tenant-configuration/spec.md
	 *
	 * @return void
	 */
	public function testEnablingAFlagAddsItAndSavesIt(): void {
		$store = $this->store(rows: [['id' => 'cfg-1', 'tenantRef' => 't-1', 'features' => ['a']]]);

		$next = $this->service(objectService: $store)->setFeatureFlag(tenantId: 't-1', flag: 'workflow_engine_beta', enabled: true);

		$this->assertSame(expected: ['a', 'workflow_engine_beta'], actual: $next['features']);
		$this->assertCount(expectedCount: 1, haystack: $store->saves);
		$this->assertSame(expected: 'cfg-1', actual: $store->saves[0]['uuid']);
		$this->assertSame(expected: ['a', 'workflow_engine_beta'], actual: $store->saves[0]['object']['features']);
	}//end testEnablingAFlagAddsItAndSavesIt()
}//end class
