<?php

/**
 * Tests for the instance's overlay on the structure profile.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\MenuLayout;
use OCA\Dossiq\Service\Settings\MenuOverlay;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the overlay setting.
 */
final class MenuOverlayTest extends TestCase {
	/**
	 * An unset key and anything that is not a JSON object read as no overlay.
	 *
	 * @return void
	 */
	public function testAnythingThatIsNotAnObjectReadsAsNoOverlay(): void {
		foreach (['', '  ', 'menu', '[]', '[{"id":"Cases"}]', '42', '"text"', '{broken'] as $stored) {
			$this->assertSame([], (new MenuOverlay())->decode($stored), sprintf("'%s' should read as no overlay.", $stored));
		}
	}//end testAnythingThatIsNotAnObjectReadsAsNoOverlay()

	/**
	 * Known keys of the right type are kept; unknown keys and wrong types are dropped.
	 *
	 * @return void
	 */
	public function testKeepsOnlyTheKeysAProfileFileHas(): void {
		$stored = json_encode(
			[
				'menu'     => [['id' => 'CasesCaption', 'label' => 'Register']],
				'removals' => ['CaseObjectsMenu'],
				'nav'      => ['primaryAction' => ['label' => 'New']],
				'pages'    => ['id' => 'Cases'],
				'theme'    => ['colour' => 'red'],
				'relocations' => 'Contacts',
			]
		);

		$this->assertSame(
			[
				'menu'     => [['id' => 'CasesCaption', 'label' => 'Register']],
				'removals' => ['CaseObjectsMenu'],
				'nav'      => ['primaryAction' => ['label' => 'New']],
			],
			(new MenuOverlay())->decode((string) $stored)
		);
	}//end testKeepsOnlyTheKeysAProfileFileHas()

	/**
	 * The page controller reads its own key and hands the decoded overlay on.
	 *
	 * @return void
	 */
	public function testThePageReceivesTheStoredOverlay(): void {
		$asked     = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$asked): string {
				$asked[] = [$app, $key];

				return '{"removals":["CaseObjectsMenu"]}';
			}
		);

		$provided = [];
		$state    = $this->createMock(originalClassName: IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $data) use (&$provided): void {
				$provided[$key] = $data;
			}
		);

		(new MenuLayout(appConfig: $appConfig))->provideTo(state: $state);

		$this->assertSame(expected: ['removals' => ['CaseObjectsMenu']], actual: $provided[MenuOverlay::KEY]);
		$this->assertContains(needle: ['dossiq', MenuOverlay::KEY], haystack: $asked);
	}//end testThePageReceivesTheStoredOverlay()

	/**
	 * The settings endpoint accepts the key.
	 *
	 * @return void
	 */
	public function testTheSettingsEndpointAcceptsTheKey(): void {
		$this->assertContains(MenuOverlay::KEY, ConfigKeys::ALL);
	}//end testTheSettingsEndpointAcceptsTheKey()

	/**
	 * The PHP half and the JavaScript half spell the key the same way.
	 *
	 * @return void
	 */
	public function testBothHalvesSpellTheKeyTheSameWay(): void {
		$source = file_get_contents(__DIR__.'/../../../../src/utils/structureProfile.js');
		$this->assertIsString($source);
		$this->assertSame(1, preg_match("/export const OVERLAY_SETTING = '([^']+)'/", $source, $matches));
		$this->assertSame(MenuOverlay::KEY, $matches[1]);
	}//end testBothHalvesSpellTheKeyTheSameWay()

	/**
	 * An empty object or list is kept for either kind of key.
	 *
	 * @return void
	 */
	public function testAnEmptyPartIsKeptForBothKinds(): void {
		$this->assertSame(['menu' => [], 'nav' => []], (new MenuOverlay())->decode('{"menu":{},"nav":[],"junk":{}}'));
	}//end testAnEmptyPartIsKeptForBothKinds()
}//end class
