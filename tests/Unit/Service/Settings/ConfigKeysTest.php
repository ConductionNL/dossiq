<?php

/**
 * ConfigKeys reads its key lists from the tables file next to it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use PHPUnit\Framework\TestCase;

/**
 * The key groups flatten in order, and the notification text keys join them where the file says.
 */
class ConfigKeysTest extends TestCase {

	/**
	 * Every group's keys, and the notification text keys at the group that names them, in file order.
	 *
	 * @return void
	 */
	public function testTheGroupsFlattenInFileOrder(): void {
		$path     = dirname(__DIR__, 4).'/lib/Service/Settings/config-keys.json';
		$file     = json_decode(json: (string) file_get_contents(filename: $path), associative: true);
		$expected = [];
		foreach ($file['all'] as $group) {
			$expected = array_merge($expected, ($group['keys'] ?? $file[$group['keysFrom']]));
		}

		$this->assertSame(expected: $expected, actual: ConfigKeys::all());
		$this->assertSame(expected: $file['notificationTextKeys'], actual: ConfigKeys::notificationTextKeys());
		$this->assertSame(expected: 'register', actual: ConfigKeys::all()[0]);
		$this->assertSame(expected: array_values(array_unique(ConfigKeys::all())), actual: ConfigKeys::all());
	}//end testTheGroupsFlattenInFileOrder()

	/**
	 * The notification text keys are the tail of every key, as the old constant spread them last.
	 *
	 * @return void
	 */
	public function testTheNotificationTextKeysCloseTheList(): void {
		$texts = ConfigKeys::notificationTextKeys();

		$this->assertCount(expectedCount: 25, haystack: $texts);
		$this->assertCount(expectedCount: 294, haystack: ConfigKeys::all());
		$this->assertSame(expected: $texts, actual: array_slice(ConfigKeys::all(), -count($texts)));
	}//end testTheNotificationTextKeysCloseTheList()
}//end class
