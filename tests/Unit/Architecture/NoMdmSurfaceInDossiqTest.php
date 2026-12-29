<?php

/**
 * Dossiq ships no master-data surface; OpenRegister owns it.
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
 * No manifest page, menu entry or route is named for master-data stewardship,
 * and no class under `lib/` is named for survivorship, quality scoring or a
 * steward view.
 *
 * @spec openspec/specs/master-data-management/spec.md
 */
final class NoMdmSurfaceInDossiqTest extends TestCase {

	private const MDM = '/mdm|steward|survivorship|duplicate-candidate|duplicatecandidate|golden-record/i';

	/**
	 * No page, menu entry or route of the app is an MDM surface.
	 *
	 * @spec openspec/specs/master-data-management/spec.md
	 *
	 * @return void
	 */
	public function testNoPageMenuEntryOrRouteIsAnMdmSurface(): void {
		$root = dirname(__DIR__, 3);

		// The base manifest and every fragment src/main.js merges on top of it.
		$fragments = glob($root . '/src/manifest.d/*.json');
		self::assertIsArray(actual: $fragments);
		$manifests = array_merge([$root . '/src/manifest.json'], $fragments);
		self::assertGreaterThan(expected: 1, actual: count($manifests));

		$names = [];
		foreach ($manifests as $manifest) {
			$data = json_decode((string)file_get_contents($manifest), true);
			self::assertIsArray(actual: $data, message: $manifest);

			foreach ((array)($data['pages'] ?? []) as $page) {
				$names[] = (string)($page['id'] ?? '') . ' ' . (string)($page['route'] ?? '');
			}

			foreach ((array)($data['menu'] ?? []) as $entry) {
				$names[] = (string)($entry['id'] ?? '') . ' ' . (string)($entry['route'] ?? '');
			}
		}

		self::assertGreaterThan(expected: 10, actual: count($names));
		self::assertSame(expected: [], actual: array_values(array_filter($names, static fn (string $name): bool => preg_match(self::MDM, $name) === 1)));

		$routes = (string)file_get_contents($root . '/appinfo/routes.php');
		self::assertSame(expected: 0, actual: preg_match(self::MDM, $routes));
	}//end testNoPageMenuEntryOrRouteIsAnMdmSurface()

	/**
	 * No class under `lib/` is named for survivorship, quality scoring or a steward view.
	 *
	 * @spec openspec/specs/master-data-management/spec.md
	 *
	 * @return void
	 */
	public function testNoLibClassMergesOrScoresRecords(): void {
		$hits  = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && preg_match('/Survivorship|QualityScor|Steward|Mdm/', $file->getFilename()) === 1) {
				$hits[] = $file->getFilename();
			}
		}

		self::assertSame(expected: [], actual: $hits);
	}//end testNoLibClassMergesOrScoresRecords()
}//end class
