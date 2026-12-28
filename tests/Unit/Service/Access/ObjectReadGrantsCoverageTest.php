<?php

/**
 * ObjectReadGrants unavailable-store tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\ObjectReadGrants;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Unit\Service\SubstitutionObjectServiceStub;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Grants when the record or the services cannot be reached.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Access\ObjectReadGrants::class)]
class ObjectReadGrantsCoverageTest extends TestCase {

	/**
	 * The grants over the given object service and container answer.
	 *
	 * @param object|null $objectService The object service.
	 * @param mixed       $service       What the container answers for every service.
	 *
	 * @return ObjectReadGrants
	 */
	private function grants(?object $objectService, mixed $service): ObjectReadGrants {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturn('dossiq');
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($service);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ObjectReadGrants(settingsService: $settings, container: $container, logger: $logger);
	}//end grants()

	/**
	 * Without an object service the reconcile is refused.
	 *
	 * @return void
	 */
	public function testWithoutAStoreTheReconcileIsRefused(): void {
		$this->assertSame(
			expected: ['granted' => 0, 'revoked' => 0, 'refused' => 1],
			actual: $this->grants(objectService: null, service: new \stdClass())->reconcile(schema: 'case', uuid: 'c1', readers: ['jan'], group: 'team')
		);
	}//end testWithoutAStoreTheReconcileIsRefused()

	/**
	 * A record that cannot be read is refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordIsRefused(): void {
		$store = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);
		$store->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(
			expected: ['granted' => 0, 'revoked' => 0, 'refused' => 1],
			actual: $this->grants(objectService: $store, service: new \stdClass())->reconcile(schema: 'case', uuid: 'c1', readers: ['jan'], group: 'team')
		);
	}//end testAnUnreadableRecordIsRefused()

	/**
	 * A container answer that is not a service makes grants unavailable.
	 *
	 * @return void
	 */
	public function testANonObjectServiceIsUnavailable(): void {
		$store = $this->createMock(originalClassName: SubstitutionObjectServiceStub::class);

		$this->assertFalse(condition: $this->grants(objectService: $store, service: 'not-a-service')->available());
		$this->assertTrue(condition: $this->grants(objectService: $store, service: new \stdClass())->available());
	}//end testANonObjectServiceIsUnavailable()
}//end class
