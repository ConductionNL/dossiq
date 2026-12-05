<?php

/**
 * Unit tests for StoreRegistrySettings.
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
use OCA\Dossiq\Controller\Support\StoreRegistrySettings;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests the store registry connection.
 */
final class StoreRegistrySettingsTest extends TestCase {

	/**
	 * Posted values that are not strings change nothing, and the Store card still reads the stored URL.
	 *
	 * @return void
	 */
	public function testValuesThatAreNotStringsChangeNothing(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');
		$appConfig->method('getValueString')->willReturn(' https://registry.example ');
		$registry = $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class);
		$registry->expects($this->once())->method('recordStoreStatus')->with('https://registry.example');

		(new StoreRegistrySettings(appConfig: $appConfig, registry: $registry))->save(url: null, register: ['x'], token: 5);
	}//end testValuesThatAreNotStringsChangeNothing()

	/**
	 * The read says whether a token is set, never what it is.
	 *
	 * @return void
	 */
	public function testTheReadNeverCarriesTheToken(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnMap(
			[
				['dossiq', 'registry_url', '', false, 'https://registry.example'],
				['dossiq', 'registry_register', 'dossiq', false, 'dossiq'],
				['dossiq', 'registry_token', '', false, 'secret'],
			]
		);

		$read = (new StoreRegistrySettings(
			appConfig: $appConfig,
			registry: $this->createMock(originalClassName: ConfiguredRegistryServiceInterface::class)
		))->read();

		self::assertSame(
			expected: ['registryUrl' => 'https://registry.example', 'registryRegister' => 'dossiq', 'registryTokenSet' => true],
			actual: $read
		);
	}//end testTheReadNeverCarriesTheToken()
}//end class
