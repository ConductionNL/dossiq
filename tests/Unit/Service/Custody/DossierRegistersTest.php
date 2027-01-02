<?php

/**
 * Unit test for DossierRegisters.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Custody
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Custody;

use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The factory hands out a register reader that answers from the settings it was given.
 *
 * @covers \OCA\Dossiq\Service\Custody\DossierRegisters
 */
class DossierRegistersTest extends TestCase {

	/**
	 * The reader reads the configured schema, and names the key when it is unset.
	 *
	 * @return void
	 *
	 * @spec exclude Structural factory, no functional requirement.
	 */
	public function testTheReaderAnswersFromTheGivenSettings(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap([['case_schema', 'case-schema-id'], ['other_schema', '']]);

		$register = DossierRegisters::over(settingsService: $settings);

		$this->assertInstanceOf(expected: DossierRegisterInterface::class, actual: $register);
		$this->assertSame(expected: 'case-schema-id', actual: $register->schema(key: 'case_schema'));
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Dossiq schema other_schema not configured');
		$register->schema(key: 'other_schema');
	}//end testTheReaderAnswersFromTheGivenSettings()
}//end class
