<?php

/**
 * ZgwServiceObjectStoreTest
 *
 * ZgwService reaches OpenRegister's ObjectService through the server container.
 * When the container cannot hand it over the service still constructs: it logs
 * a warning and the resource operations are built without an object store.
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperations;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The constructor's fallback when ObjectService is unavailable.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
class ZgwServiceObjectStoreTest extends TestCase {

	/**
	 * The server container in place before the test.
	 *
	 * @var object
	 */
	private object $server;

	/**
	 * Keep the original server container.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server = \OC::$server;
	}//end setUp()

	/**
	 * Restore the original server container.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server = $this->server;
		parent::tearDown();
	}//end tearDown()

	/**
	 * A container that cannot give ObjectService yields a warning and a null store.
	 *
	 * @return void
	 */
	public function testAMissingObjectServiceIsLoggedAndOperationsGetNoStore(): void {
		\OC::$server = new class {
			/**
			 * Refuse every service.
			 *
			 * @param string $id The service id.
			 *
			 * @return object
			 */
			public function get(string $id): object {
				throw new \RuntimeException('no such service: '.$id);
			}
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'ZgwService: ObjectService not available',
				['exception' => 'no such service: OCA\OpenRegister\Service\ObjectService']
			);

		$operations = $this->createMock(ZgwResourceOperations::class);
		$factory = $this->createMock(ZgwResourceOperationsFactory::class);

		$service = new ZgwService(
			$this->createMock(ZgwMappingService::class),
			$this->createMock(ZgwNotifications::class),
			$factory,
			$this->createMock(ZgwCallerAuth::class),
			$logger,
			new ZgwFieldMapping(mappingService: null),
		);

		$factory->expects($this->once())
			->method('operationsFor')
			->with($service, null)
			->willReturn($operations);

		$this->assertSame($operations, $service->resources());
		$this->assertSame($operations, $service->resources());
	}//end testAMissingObjectServiceIsLoggedAndOperationsGetNoStore()
}//end class
