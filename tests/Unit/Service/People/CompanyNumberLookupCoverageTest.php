<?php

/**
 * CompanyNumberLookup unconfigured-store and row-mapping tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\People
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
 * @spec openspec/specs/brp-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\People;

use OCA\Dossiq\Service\People\CompanyNumberLookup;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\People\CompanyNumberLookup::class)]
class CompanyNumberLookupCoverageTest extends TestCase {

	/**
	 * Without OpenRegister a well-formed number finds nothing.
	 *
	 * @return void
	 */
	public function testNoStoreFindsNothing(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->expects($this->once())->method('getObjectService')->willReturn(null);
		$settings->method('getConfigValue')->willReturn('dossiq');

		$answer = (new CompanyNumberLookup(settingsService: $settings, l10n: $this->createMock(IL10N::class)))
			->find(kvkNumber: ' 12345678 ');

		$this->assertSame(expected: ['results' => []], actual: $answer);
	}//end testNoStoreFindsNothing()

	/**
	 * A nameless row is named by its number, and a row without an address carries none.
	 *
	 * @return void
	 */
	public function testNamelessRowWithoutAddress(): void {
		$company = CompanyNumberLookup::companyOf(row: ['kvkNummer' => '12345678', 'naam' => '  ', 'adres' => ['binnenlandsAdres' => 'unknown']]);

		$this->assertSame(expected: ['kvkNumber' => '12345678', 'tradeName' => '12345678'], actual: $company);
	}//end testNamelessRowWithoutAddress()
}//end class
