<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The stored mail parties are readable by colleagues and the background service only.
 *
 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
 */
class MailPartySchemaIsPrivateTest extends TestCase {

	/**
	 * The mailParty schema is private, as the woo delivered set is, and the collecting user can still write and read.
	 *
	 * @return void
	 */
	public function testTheMailPartySchemaIsPrivateToColleaguesAndTheBackgroundService(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/99-mail-party.json'), true, 512, JSON_THROW_ON_ERROR);
		$schema = $fragment['components']['schemas']['mailParty'];
		$delivered = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/86-woo-delivered-set.json'), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame('private', $schema['authorization']['scope']);
		self::assertSame($delivered['components']['schemas']['wooDeliveredSet']['authorization'], $schema['authorization']);
		foreach (['read', 'create', 'update'] as $action) {
			self::assertSame(['dossiq-medewerkers', 'dossiq-background-service'], $schema['authorization'][$action]);
		}

		self::assertSame('1.1.0', $schema['version']);
	}//end testTheMailPartySchemaIsPrivateToColleaguesAndTheBackgroundService()
}//end class
