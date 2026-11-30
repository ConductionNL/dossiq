<?php

/**
 * Tests for the remembered versions of the default ZGW mapping files.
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
use OCA\Dossiq\Repair\Support\ZgwMappingFiles;
use OCA\Dossiq\Repair\Support\ZgwMappingVersions;
use PHPUnit\Framework\TestCase;

/**
 * A remembered version that differs is a change; none remembered, an unreadable value or the same version is not.
 *
 * @covers \OCA\Dossiq\Repair\Support\ZgwMappingVersions
 * @uses \OCA\Dossiq\Repair\Support\ZgwMappingFiles
 *
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class ZgwMappingVersionsTest extends TestCase {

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

		$this->config[ZgwMappingVersions::SETTING] = 'not json';
		$this->assertSame(expected: [], actual: $this->versions()->changed());
	}//end testNothingRememberedIsNoChange()

	/**
	 * Only a category whose remembered version differs is a change; a missing or non-integer one is not.
	 *
	 * @return void
	 */
	public function testOnlyADifferentVersionIsAChange(): void {
		$this->config[ZgwMappingVersions::SETTING] = '{"zaak":1,"documents":2,"besluit":"0","catalogi":0}';

		$this->assertSame(expected: ['documents', 'catalogi'], actual: $this->versions()->changed());
	}//end testOnlyADifferentVersionIsAChange()

	/**
	 * Recording keeps every file's current version, after which nothing has changed.
	 *
	 * @return void
	 */
	public function testRecordRemembersEveryCurrentVersion(): void {
		$this->config[ZgwMappingVersions::SETTING] = '{"zaak":0}';
		$versions = $this->versions();
		$versions->record();

		$this->assertSame(
			expected: '{"zaak":1,"documents":1,"besluit":1,"catalogi":1}',
			actual: $this->config[ZgwMappingVersions::SETTING]
		);
		$this->assertSame(expected: [], actual: $versions->changed());
	}//end testRecordRemembersEveryCurrentVersion()

	/**
	 * The version check over a settings fake and the shipped files.
	 *
	 * @return ZgwMappingVersions
	 */
	private function versions(): ZgwMappingVersions {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$settings->method('setConfigValue')->willReturnCallback(
			function (string $key, string $value): void {
				$this->config[$key] = $value;
			}
		);

		return new ZgwMappingVersions(settings: $settings, files: new ZgwMappingFiles());
	}//end versions()
}//end class
