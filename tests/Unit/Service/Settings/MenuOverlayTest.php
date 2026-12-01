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
 * @spec openspec/changes/menu-overlay-app-config/specs/nav-dedup-and-grouping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Controller\DashboardController;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\MenuOverlay;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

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
			$this->assertSame(
				expected: [],
				actual: (new MenuOverlay())->decode(stored: $stored),
				message: sprintf("'%s' should read as no overlay.", $stored)
			);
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
			expected: [
				'menu'     => [['id' => 'CasesCaption', 'label' => 'Register']],
				'removals' => ['CaseObjectsMenu'],
				'nav'      => ['primaryAction' => ['label' => 'New']],
			],
			actual: (new MenuOverlay())->decode(stored: (string) $stored)
		);
	}//end testKeepsOnlyTheKeysAProfileFileHas()

	/**
	 * The page controller reads its own key and hands the decoded overlay on.
	 *
	 * @return void
	 */
	public function testThePageReceivesTheStoredOverlay(): void {
		$asked     = [];
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$asked): string {
				$asked = [$app, $key];

				return '{"removals":["CaseObjectsMenu"]}';
			}
		);

		$controller = new DashboardController(
			request: $this->createMock(originalClassName: IRequest::class),
			initialState: $this->createMock(originalClassName: IInitialState::class),
			appConfig: $appConfig,
			surfaces: new SurfaceLoadEvents(eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class)),
		);
		$method     = new ReflectionMethod(DashboardController::class, 'menuOverlay');
		$method->setAccessible(true);

		$this->assertSame(expected: ['removals' => ['CaseObjectsMenu']], actual: $method->invoke($controller));
		$this->assertSame(expected: ['dossiq', MenuOverlay::KEY], actual: $asked);
	}//end testThePageReceivesTheStoredOverlay()

	/**
	 * The settings endpoint accepts the key.
	 *
	 * @return void
	 */
	public function testTheSettingsEndpointAcceptsTheKey(): void {
		$this->assertContains(needle: MenuOverlay::KEY, haystack: ConfigKeys::ALL);
	}//end testTheSettingsEndpointAcceptsTheKey()

	/**
	 * The PHP half and the JavaScript half spell the key the same way.
	 *
	 * @return void
	 */
	public function testBothHalvesSpellTheKeyTheSameWay(): void {
		$source = file_get_contents(__DIR__.'/../../../../src/utils/structureProfile.js');
		$this->assertIsString(actual: $source);
		$this->assertSame(expected: 1, actual: preg_match("/export const OVERLAY_SETTING = '([^']+)'/", $source, $matches));
		$this->assertSame(expected: MenuOverlay::KEY, actual: $matches[1]);
	}//end testBothHalvesSpellTheKeyTheSameWay()
}//end class
