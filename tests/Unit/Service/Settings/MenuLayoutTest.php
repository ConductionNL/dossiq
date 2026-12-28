<?php

/**
 * MenuLayout — the structure profile and its overlay, as initial state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\MenuLayout;
use OCA\Dossiq\Service\Settings\MenuOverlay;
use OCA\Dossiq\Service\Settings\MenuStructure;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What the page hands the frontend is what MenuStructure and MenuOverlay decide
 * from the stored app config.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-007
 */
#[UsesClass(\OCA\Dossiq\Service\Settings\MenuOverlay::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\MenuStructure::class)]
#[CoversClass(\OCA\Dossiq\Service\Settings\MenuLayout::class)]
final class MenuLayoutTest extends TestCase {

	/**
	 * The initial state the layout provides for the given stored values.
	 *
	 * @param array<string, string> $stored The app config values by key.
	 *
	 * @return array<string, mixed> The provided initial state by key.
	 */
	private function provided(array $stored): array {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);
		$state = $this->createMock(originalClassName: IInitialState::class);
		$provided = [];
		$state->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $data) use (&$provided): void {
				$provided[$key] = $data;
			}
		);

		(new MenuLayout(appConfig: $config))->provideTo(state: $state);

		return $provided;
	}//end provided()

	/**
	 * Nothing stored: the default structure and an empty overlay, under their own keys.
	 *
	 * @return void
	 */
	public function testNothingStoredGivesTheDefaults(): void {
		self::assertSame(
			expected: [
				MenuStructure::KEY => (new MenuStructure())->normalise(stored: ''),
				MenuOverlay::KEY => (new MenuOverlay())->decode(stored: ''),
			],
			actual: $this->provided(stored: [])
		);
	}//end testNothingStoredGivesTheDefaults()

	/**
	 * Stored values are decided by the class that owns each key.
	 *
	 * @return void
	 */
	public function testStoredValuesAreDecidedByTheirOwnClass(): void {
		$overlay = '{"hide":["reports"]}';

		self::assertSame(
			expected: [
				MenuStructure::KEY => (new MenuStructure())->normalise(stored: 'full'),
				MenuOverlay::KEY => (new MenuOverlay())->decode(stored: $overlay),
			],
			actual: $this->provided(stored: [MenuStructure::KEY => 'full', MenuOverlay::KEY => $overlay])
		);
	}//end testStoredValuesAreDecidedByTheirOwnClass()
}//end class
