<?php

/**
 * Pages that moved elsewhere stay gone from the manifest, the menu and the routes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The in-app settings page, the standalone locations and substitution pages and
 * the consultation token page were each replaced; nothing may bring them back.
 */
class RetiredPagesStayGoneTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * Every page and menu entry the base manifest and its fragments declare, as [id, route] pairs.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	private static function entries(): array {
		$files = array_merge([self::root() . '/src/manifest.json'], (glob(self::root() . '/src/manifest.d/*.json') ?: []));
		$entries = [];
		foreach ($files as $file) {
			$manifest = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($manifest, $file . ' is not JSON');
			foreach (['pages', 'menu'] as $key) {
				self::collect(nodes: ($manifest[$key] ?? []), entries: $entries);
			}
		}

		return $entries;
	}//end entries()

	/**
	 * Walk a list of pages or menu entries, children included.
	 *
	 * @param mixed                                $nodes   The nodes.
	 * @param list<array{0: string, 1: string}>    $entries The entries collected so far.
	 *
	 * @return void
	 */
	private static function collect(mixed $nodes, array &$entries): void {
		if (is_array($nodes) === false) {
			return;
		}

		foreach ($nodes as $node) {
			if (is_array($node) === false) {
				continue;
			}

			$entries[] = [(string)($node['id'] ?? ''), (string)($node['route'] ?? '')];
			self::collect(nodes: ($node['children'] ?? []), entries: $entries);
		}
	}//end collect()

	/**
	 * The entries whose id or route matches a pattern.
	 *
	 * @param string $pattern A regular expression over "id route".
	 *
	 * @return list<string>
	 */
	private static function matching(string $pattern): array {
		$found = [];
		foreach (self::entries() as [$id, $route]) {
			if (preg_match($pattern, $id . ' ' . $route) === 1) {
				$found[] = $id . ' ' . $route;
			}
		}

		return $found;
	}//end matching()

	/**
	 * The scan reads real entries, so an empty answer below means something.
	 *
	 * @return void
	 */
	public function testTheScanReadsTheManifest(): void {
		$this->assertContains('CaseTypes /settings/case-types', array_map(static fn (array $e): string => $e[0] . ' ' . $e[1], self::entries()));
	}//end testTheScanReadsTheManifest()

	/**
	 * No page sits at `/settings` itself, and the old administration root view is not registered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings-surface/spec.md
	 */
	public function testTheInAppSettingsPageIsGone(): void {
		$this->assertSame([], self::matching('#^\S* /settings$#'));
		$this->assertStringNotContainsString('AdminRootView', (string)file_get_contents(self::root() . '/src/registry.js'));
	}//end testTheInAppSettingsPageIsGone()

	/**
	 * No Locations page, no LocationDetail route and no locations menu entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-location-surface/spec.md
	 */
	public function testTheStandaloneLocationsPageIsGone(): void {
		$this->assertSame([], self::matching('#^(Locations|LocationDetail|LocationsMenu)\b|\s/locations\b#'));
	}//end testTheStandaloneLocationsPageIsGone()

	/**
	 * No `/substitution` page and no substitution menu entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/personal-settings-surface/spec.md
	 */
	public function testTheStandaloneSubstitutionPageIsGone(): void {
		$this->assertSame([], self::matching('#^Substitution\S*\s|\s/substitution\b#i'));
	}//end testTheStandaloneSubstitutionPageIsGone()

	/**
	 * The consultation token controller, its page and its public route are not present.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-share-via-shares-leaf/spec.md
	 */
	public function testTheConsultationTokenPageIsGone(): void {
		$this->assertFileDoesNotExist(self::root() . '/lib/Controller/ConsultationPublicController.php');
		$this->assertSame([], (glob(self::root() . '/src/**/ExternalConsultationResponsePage.vue') ?: []));
		$this->assertSame('', (string)shell_exec('grep -rl ExternalConsultationResponsePage ' . escapeshellarg(self::root() . '/src') . ' 2>/dev/null'));
		$this->assertStringNotContainsString('/api/public/consultations', (string)file_get_contents(self::root() . '/appinfo/routes.php'));
	}//end testTheConsultationTokenPageIsGone()
}//end class
