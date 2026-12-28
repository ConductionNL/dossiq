<?php

/**
 * Tests for the default ZGW mappings of a register and the remembered versions of their files.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair\Support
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

namespace OCA\Dossiq\Tests\Unit\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Repair\Support\ZgwMappingFiles;
use OCA\Dossiq\Repair\Support\ZgwDefaultMappings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A remembered version that differs is a change; none remembered, an unreadable value or the same version is not.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
#[CoversClass(\OCA\Dossiq\Repair\Support\ZgwDefaultMappings::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ZgwMappingFiles::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\DefaultMappingTables::class)]
class ZgwDefaultMappingsTest extends TestCase {

	/**
	 * The settings the fake holds, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Nothing remembered, or something unreadable, is a baseline: no category changed.
	 *
	 * @return void
	 */
	public function testNothingRememberedIsNoChange(): void {
		$this->assertSame(expected: [], actual: $this->versions()->changed());

		$this->config[ZgwDefaultMappings::SETTING] = 'not json';
		$this->assertSame(expected: [], actual: $this->versions()->changed());
	}//end testNothingRememberedIsNoChange()

	/**
	 * Only a category whose remembered version differs is a change; a missing or non-integer one is not.
	 *
	 * @return void
	 */
	public function testOnlyADifferentVersionIsAChange(): void {
		$this->config[ZgwDefaultMappings::SETTING] = '{"zaak":1,"documents":2,"besluit":"0","catalogi":0}';

		$this->assertSame(expected: ['documents', 'catalogi'], actual: $this->versions()->changed());
	}//end testOnlyADifferentVersionIsAChange()

	/**
	 * A re-import writes only the changed categories' defaults, then remembers every current version.
	 *
	 * @return void
	 */
	public function testReimportWritesTheChangedCategoryAndRemembersEveryVersion(): void {
		$this->config[ZgwDefaultMappings::SETTING] = '{"zaak":1,"documents":1,"besluit":0,"catalogi":1}';
		$saved = [];
		$store = $this->createMock(originalClassName: ZgwMappingServiceInterface::class);
		$store->method('saveMapping')->willReturnCallback(
			function (string $resourceKey, array $config) use (&$saved): void {
				$saved[$resourceKey] = $config;
			}
		);

		$defaults = $this->versions();
		$written  = $defaults->reimportChanged(store: $store, defaults: ['decision' => ['a' => 1], 'zaak' => ['b' => 2]]);

		$this->assertSame(expected: ['besluit' => 1], actual: $written);
		$this->assertSame(expected: ['decision' => ['a' => 1]], actual: $saved);
		$this->assertSame(
			expected: '{"zaak":1,"documents":1,"besluit":1,"catalogi":1}',
			actual: $this->config[ZgwDefaultMappings::SETTING]
		);
		$this->assertSame(expected: [], actual: $defaults->changed());
	}//end testReimportWritesTheChangedCategoryAndRemembersEveryVersion()

	/**
	 * A sourced default points at the register and its configured schema, with the record identity first.
	 *
	 * @return void
	 */
	public function testForRegisterSourcesEachMappingFromItsSetting(): void {
		$this->config['case_schema'] = 'case-s';
		$mappings = $this->versions()->forRegister(registerId: 'reg-1');

		$this->assertSame(expected: 'reg-1', actual: $mappings['zaak']['sourceRegister']);
		$this->assertSame(expected: 'case-s', actual: $mappings['zaak']['sourceSchema']);
		$this->assertSame(expected: '', actual: $mappings['decision']['sourceSchema']);
		$this->assertSame(expected: ['url', 'uuid'], actual: array_slice(array_keys($mappings['zaak']['propertyMapping']), 0, 2));
		$this->assertArrayNotHasKey(key: 'sourceRegister', array: $mappings['applicatie']);
	}//end testForRegisterSourcesEachMappingFromItsSetting()

	/**
	 * The version check over a settings fake and the shipped files.
	 *
	 * @return ZgwDefaultMappings
	 */
	private function versions(): ZgwDefaultMappings {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$settings->method('getSettings')->willReturnCallback(fn (): array => $this->config);
		$settings->method('setConfigValue')->willReturnCallback(
			function (string $key, string $value): void {
				$this->config[$key] = $value;
			}
		);

		return new ZgwDefaultMappings(settings: $settings, files: new ZgwMappingFiles());
	}//end versions()
}//end class
