<?php

/**
 * A renamed setting key carries its earlier value over unless the current key already has one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\RenamedSettingKeys;
use PHPUnit\Framework\TestCase;

class RenamedSettingKeysTest extends TestCase {

	public function testTheEarlierValueIsCarriedToTheCurrentKey(): void {
		$keys = new RenamedSettingKeys(['newKey' => 'oldKey']);

		$this->assertSame(['oldKey' => 'a', 'newKey' => 'a'], $keys->carry(['oldKey' => 'a']));
	}

	public function testAnExistingCurrentValueIsNeverOverwritten(): void {
		$keys = new RenamedSettingKeys(['newKey' => 'oldKey']);

		$this->assertSame(['oldKey' => 'a', 'newKey' => 'b'], $keys->carry(['oldKey' => 'a', 'newKey' => 'b']));
	}

	public function testAFalsyEarlierValueIsStillCarried(): void {
		$keys = new RenamedSettingKeys(['newKey' => 'oldKey']);

		$this->assertSame(['oldKey' => null, 'newKey' => null], $keys->carry(['oldKey' => null]));
	}

	public function testDataWithoutTheEarlierKeyIsUnchanged(): void {
		$keys = new RenamedSettingKeys(['newKey' => 'oldKey']);

		$this->assertSame(['other' => 1], $keys->carry(['other' => 1]));
	}
}
