<?php

/**
 * The Voorbeeldzaken example set's saved views: Wouter's "Mijn weergaven" of board rijkshuisstijl/Sidebar.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Wouter's two saved views in the voorbeeldzaken fragment and his menu.
 */
class VoorbeeldzakenSavedViewsTest extends TestCase {

	/**
	 * The voorbeeldzaken fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/voorbeeldzaken.json'), true);
	}//end set()

	/**
	 * Both views are Wouter's own and private.
	 *
	 * @return void
	 */
	public function testWouterOwnsBothViews(): void {
		$names = [];
		foreach ($this->set()['views'] as $view) {
			$this->assertSame(expected: '{{cast:wouter.uid}}', actual: $view['data']['owner']);
			$this->assertFalse(condition: $view['data']['isPublic']);
			$names[$view['key']] = $view['data']['name'];
		}

		$this->assertSame(
			expected: ['wouter-termijn-deze-week' => 'Termijn deze week', 'wouter-dossier-wdto' => 'Dossier Wdto'],
			actual: $names
		);
	}//end testWouterOwnsBothViews()

	/**
	 * His menu quotes both views, in the board's order.
	 *
	 * @return void
	 */
	public function testHisMenuListsBothViews(): void {
		$menu = null;
		foreach ($this->set()['userPreferences'] as $preference) {
			if ($preference['key'] === 'pref_cn_saved_view_menu') {
				$this->assertSame(expected: '{{cast:wouter.uid}}', actual: $preference['user']);
				$menu = json_decode($preference['value'], true);
			}
		}

		$this->assertSame(
			expected: [
				['id' => '{{view:wouter-termijn-deze-week.uuid}}', 'page' => 'Cases', 'name' => 'Termijn deze week'],
				['id' => '{{view:wouter-dossier-wdto.uuid}}', 'page' => 'Cases', 'name' => 'Dossier Wdto'],
			],
			actual: $menu
		);
	}//end testHisMenuListsBothViews()

	/**
	 * Neither view counts its cases in the menu: board rijkshuisstijl/Sidebar draws them without a badge.
	 *
	 * @return void
	 */
	public function testNeitherViewShowsAMenuBadge(): void {
		foreach ($this->set()['views'] as $view) {
			$this->assertFalse(condition: $view['data']['query']['overrides']['badge']);
		}
	}//end testNeitherViewShowsAMenuBadge()

	/**
	 * Dossier Wdto finds the dossier's cases by their shared tag: every case tagged wdto is in it.
	 *
	 * @return void
	 */
	public function testDossierWdtoListsEveryWdtoCase(): void {
		$set     = $this->set();
		$filters = null;
		foreach ($set['views'] as $view) {
			if ($view['key'] === 'wouter-dossier-wdto') {
				$filters = $view['data']['query']['filters'];
			}
		}

		$this->assertSame(expected: 'wdto', actual: $filters['tags']);

		$tagged = [];
		foreach ($set['objects'] as $object) {
			if (($object['schema'] ?? null) === 'case' && in_array('wdto', $object['data']['tags'] ?? [], true) === true) {
				$tagged[] = $object['data']['identifier'];
			}
		}

		sort($tagged);
		$this->assertSame(
			expected: ['DOS-2026-014', 'MVZ-2026-1187', 'MVZ-2026-2047', 'MVZ-2026-2052', 'MVZ-2026-4021'],
			actual: $tagged
		);
	}//end testDossierWdtoListsEveryWdtoCase()
}//end class
