<?php

/**
 * The Zuiddrecht set configures dossiq as a public demo, without a shell.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Listener\SupportNoteInitialStateListener;
use PHPUnit\Framework\TestCase;

/**
 * Pins the app config the public demo fragment writes.
 */
class ZuiddrechtPublicDemoConfigTest extends TestCase {

	/**
	 * The demo hides the support note through the set's own app config, which the listener reads as off.
	 *
	 * @return void
	 */
	public function testThePublicDemoHidesTheSupportNote(): void {
		$fragment = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/77-public-demo.json'), true);

		$this->assertSame(
			[['key' => SupportNoteInitialStateListener::CONFIG_KEY, 'value' => 'false']],
			$fragment['appConfig']
		);
	}//end testThePublicDemoHidesTheSupportNote()
}//end class
