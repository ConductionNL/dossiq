<?php

/**
 * The menu has no second entry for the administration surface.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads the effective menu (the manifest with its fragments merged on) and
 * checks that the former duplicate pair, `Case types` at order 95 and
 * `Configuration` at order 99, is gone and that the administration surface has
 * at most one entry.
 *
 * @spec openspec/specs/admin-settings-surface/spec.md#requirement-administration-has-exactly-one-navigation-entry
 */
final class NoDuplicateConfigurationEntriesTest extends TestCase {

	/**
	 * The effective menu, with the children of each entry listed after it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function menu(): array {
		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/src/manifest.json'), true);
		$menu = (array)($base['menu'] ?? []);
		$fragments = glob($root . '/src/manifest.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		foreach ($fragments as $fragment) {
			$extra = json_decode((string)file_get_contents($fragment), true);
			if (is_array($extra) === true) {
				$menu = array_merge($menu, (array)($extra['menu'] ?? []));
			}
		}

		$entries = [];
		foreach ($menu as $entry) {
			$entries[] = $entry;
			foreach ((array)($entry['children'] ?? []) as $child) {
				$entries[] = $child;
			}
		}

		return $entries;
	}//end menu()

	/**
	 * No `Configuration` entry exists and `Case types` appears once, outside order 95.
	 *
	 * @return void
	 */
	public function testTheFormerDuplicatePairIsAbsent(): void {
		$menu = self::menu();
		self::assertGreaterThan(expected: 10, actual: count($menu));

		$labels = array_map(static fn (array $entry): string => strtolower((string)($entry['label'] ?? '')), $menu);
		self::assertNotContains(needle: 'configuration', haystack: $labels);

		$caseTypes = array_values(array_filter($menu, static fn (array $entry): bool => strtolower((string)($entry['label'] ?? '')) === 'case types'));
		self::assertCount(expectedCount: 1, haystack: $caseTypes);
		self::assertNotSame(expected: 95, actual: $caseTypes[0]['order'] ?? null);
	}//end testTheFormerDuplicatePairIsAbsent()

	/**
	 * At most one entry points at the administration surface, by route, id or link.
	 *
	 * @return void
	 */
	public function testAtMostOneEntryPointsAtTheAdministrationSurface(): void {
		$admin = array_filter(
			self::menu(),
			static fn (array $entry): bool => preg_match('/admin/i', (string)($entry['route'] ?? '') . ' ' . (string)($entry['id'] ?? '') . ' ' . (string)($entry['href'] ?? '')) === 1
		);

		self::assertLessThanOrEqual(expected: 1, actual: count($admin));
	}//end testAtMostOneEntryPointsAtTheAdministrationSurface()
}//end class
