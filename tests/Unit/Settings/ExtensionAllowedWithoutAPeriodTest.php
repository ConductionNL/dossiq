<?php

/**
 * CT-06b: a case type may allow extension without a period; the extension itself then needs a date.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Lifecycle\ExtensionEndDate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The save of an extension-allowed case type without a period is not refused; the extension is.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class ExtensionAllowedWithoutAPeriodTest extends TestCase {

	/**
	 * The shipped register.
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/dossiq_register.json';

	/**
	 * The caseType schema requires no period, under no condition, so the save is accepted.
	 *
	 * @return void
	 */
	public function testTheCaseTypeSchemaAcceptsExtensionWithoutAPeriod(): void {
		$register = json_decode((string)file_get_contents(self::REGISTER), true);
		$caseType = $register['components']['schemas']['caseType'];

		self::assertArrayHasKey('extensionAllowed', $caseType['properties']);
		self::assertArrayHasKey('extensionPeriod', $caseType['properties']);
		self::assertNotContains('extensionPeriod', $caseType['required'] ?? []);
		foreach (['if', 'then', 'allOf', 'anyOf', 'oneOf', 'dependentRequired', 'dependencies'] as $conditional) {
			self::assertArrayNotHasKey($conditional, $caseType, 'A conditional rule could make the period required on save');
		}
	}//end testTheCaseTypeSchemaAcceptsExtensionWithoutAPeriod()

	/**
	 * Extending a case of that type without a named end date is refused with extension_period_not_configured.
	 *
	 * @return void
	 */
	public function testExtendingWithoutANamedDateIsRefused(): void {
		try {
			(new ExtensionEndDate())->resolve(current: '2027-03-01', asked: ['named' => '', 'period' => '']);
			self::fail('Extending without a period and without a named date must be refused');
		} catch (RuntimeException $e) {
			self::assertSame('extension_period_not_configured', $e->getMessage());
		}

		self::assertSame('2027-04-01', (new ExtensionEndDate())->resolve(current: '2027-03-01', asked: ['named' => '2027-04-01', 'period' => '']));
	}//end testExtendingWithoutANamedDateIsRefused()
}//end class
