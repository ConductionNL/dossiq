<?php

/**
 * Dossiq hosts no processing-activities page of its own.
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
 * The processing-activities register is OpenRegister's. The manifest and the
 * source tree carry no `/verwerkingen` page, no menu entry for one and no
 * `VerwerkingenOverview` component.
 *
 * @spec openspec/specs/avg-processing-surface/spec.md
 */
final class NoProcessingActivitiesPageInDossiqTest extends TestCase {

	/**
	 * The manifest with its page fragments merged on.
	 *
	 * @return array<string, mixed>
	 */
	private static function manifest(): array {
		$root     = dirname(__DIR__, 3);
		$manifest = json_decode((string)file_get_contents($root . '/src/manifest.json'), true);
		self::assertIsArray(actual: $manifest);
		$fragments = glob($root . '/src/manifest.d/*.json');
		if ($fragments === false) {
			$fragments = [];
		}

		foreach ($fragments as $fragment) {
			$extra = json_decode((string)file_get_contents($fragment), true);
			if (is_array($extra) === true) {
				$manifest['pages'] = array_merge((array)($manifest['pages'] ?? []), (array)($extra['pages'] ?? []));
				$manifest['menu']  = array_merge((array)($manifest['menu'] ?? []), (array)($extra['menu'] ?? []));
			}
		}

		return $manifest;
	}//end manifest()

	/**
	 * No page route and no menu entry points at a processing-activities page.
	 *
	 * @spec openspec/specs/avg-processing-surface/spec.md#requirement-the-avg-processing-activities-surface-is-owned-by-openregister
	 *
	 * @return void
	 */
	public function testNoPageOrMenuEntryHostsProcessingActivities(): void {
		$manifest = self::manifest();
		self::assertGreaterThan(expected: 10, actual: count((array)$manifest['pages']));

		$hits = [];
		foreach ((array)$manifest['pages'] as $page) {
			$route = strtolower((string)($page['route'] ?? '') . ' ' . (string)($page['id'] ?? ''));
			if (preg_match('/verwerkingen|processing-activit|processingactivit/', $route) === 1) {
				$hits[] = 'page ' . $route;
			}
		}

		foreach ((array)$manifest['menu'] as $entry) {
			$label = strtolower((string)($entry['route'] ?? '') . ' ' . (string)($entry['id'] ?? ''));
			if (preg_match('/verwerkingen|processing-activit|processingactivit/', $label) === 1) {
				$hits[] = 'menu ' . $label;
			}
		}

		self::assertSame(expected: [], actual: $hits);
	}//end testNoPageOrMenuEntryHostsProcessingActivities()

	/**
	 * No `VerwerkingenOverview` component exists or is registered.
	 *
	 * @return void
	 */
	public function testNoVerwerkingenOverviewComponentIsRegistered(): void {
		$root = dirname(__DIR__, 3);
		$hits = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			$name = $file->getFilename();
			if (str_contains($name, 'VerwerkingenOverview') === true) {
				$hits[] = $name;
				continue;
			}

			if (in_array($file->getExtension(), ['js', 'vue', 'json'], true) === true
				&& str_contains((string)file_get_contents($file->getPathname()), 'VerwerkingenOverview') === true
			) {
				$hits[] = $file->getPathname();
			}
		}

		self::assertSame(expected: [], actual: $hits);
	}//end testNoVerwerkingenOverviewComponentIsRegistered()
}//end class
