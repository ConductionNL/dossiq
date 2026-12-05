<?php

/**
 * Unit tests for StoreItemInstall.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;
use OCA\Dossiq\Controller\Support\StoreItemInstall;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the install of a store item's components.
 */
final class StoreItemInstallTest extends TestCase {

	/**
	 * An item that declares no components installs nothing and is not a success.
	 *
	 * @return void
	 */
	public function testAnItemWithoutComponentsIsNoSuccess(): void {
		$registry = $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class);
		$registry->expects($this->never())->method('save');

		$report = (new StoreItemInstall(registry: $registry, logger: $this->createMock(originalClassName: LoggerInterface::class)))
			->install(item: ['components' => 'not json']);

		self::assertSame(expected: ['success' => false, 'components' => []], actual: $report);
	}//end testAnItemWithoutComponentsIsNoSuccess()

	/**
	 * A configuration component is written under its config key as a new object.
	 *
	 * @return void
	 */
	public function testAConfigurationComponentIsWrittenAsANewObject(): void {
		$written = [];
		$registry = $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class);
		$registry->method('save')->willReturnCallback(
			static function (string $schemaConfigKey, array $data) use (&$written): array {
				$written[] = [$schemaConfigKey, $data];
				return $data;
			}
		);

		$report = (new StoreItemInstall(registry: $registry, logger: $this->createMock(originalClassName: LoggerInterface::class)))
			->install(item: ['components' => [['schema' => 'statusType', 'object' => ['id' => 'remote', 'name' => 'Open']]]]);

		self::assertSame(
			expected: ['success' => true, 'components' => [['schema' => 'statusType', 'status' => 'installed', 'message' => '']]],
			actual: $report
		);
		self::assertSame(expected: [['status_type_schema', ['name' => 'Open']]], actual: $written);
	}//end testAConfigurationComponentIsWrittenAsANewObject()
}//end class
