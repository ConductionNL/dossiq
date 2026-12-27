<?php

/**
 * The KvK example set's saved views: Sanne's "Mijn weergaven" of board kvk/Sidebar.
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
 * Sanne's two saved views in the kvk fragment and her menu.
 */
class KvkSavedViewsTest extends TestCase {

	/**
	 * The kvk fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);
	}//end set()

	/**
	 * Both views are Sanne's own and private.
	 *
	 * @return void
	 */
	public function testSanneOwnsBothViews(): void {
		$names = [];
		foreach ($this->set()['views'] as $view) {
			$this->assertSame(expected: '{{cast:sanneverhoeven.uid}}', actual: $view['data']['owner']);
			$this->assertFalse(condition: $view['data']['isPublic']);
			$names[$view['key']] = $view['data']['name'];
		}

		$this->assertSame(
			expected: ['sanne-inschrijvingen-vandaag' => 'Inschrijvingen vandaag', 'sanne-termijn-deze-week' => 'Termijn deze week'],
			actual: $names
		);
	}//end testSanneOwnsBothViews()

	/**
	 * Her menu quotes both views, in the board's order.
	 *
	 * @return void
	 */
	public function testHerMenuListsBothViews(): void {
		$menu = null;
		foreach ($this->set()['userPreferences'] as $preference) {
			if ($preference['key'] === 'pref_cn_saved_view_menu') {
				$this->assertSame(expected: '{{cast:sanneverhoeven.uid}}', actual: $preference['user']);
				$menu = json_decode($preference['value'], true);
			}
		}

		$this->assertSame(
			expected: [
				['id' => '{{view:sanne-inschrijvingen-vandaag.uuid}}', 'page' => 'Cases', 'name' => 'Inschrijvingen vandaag'],
				['id' => '{{view:sanne-termijn-deze-week.uuid}}', 'page' => 'Cases', 'name' => 'Termijn deze week'],
			],
			actual: $menu
		);
	}//end testHerMenuListsBothViews()

	/**
	 * Neither view counts its cases in the menu: board kvk/Sidebar draws them without a badge.
	 *
	 * @return void
	 */
	public function testNeitherViewShowsAMenuBadge(): void {
		foreach ($this->set()['views'] as $view) {
			$this->assertFalse(condition: $view['data']['query']['overrides']['badge']);
		}
	}//end testNeitherViewShowsAMenuBadge()

	/**
	 * Termijn deze week holds her own open cases whose deadline falls from
	 * today to seven days ahead, nearest deadline first.
	 *
	 * @return void
	 */
	public function testTermijnDezeWeekHoldsHerOpenCasesDueThisWeek(): void {
		$views = array_column(array_column($this->set()['views'], null, 'key'), 'data', 'key');
		$query = $views['sanne-termijn-deze-week']['query'];

		$this->assertSame(expected: '@me', actual: $query['filters']['assignee']);
		$this->assertFalse(condition: $query['filters']['isFinalStatus']);
		$this->assertSame(expected: '@today', actual: $query['filters']['deadline[gte]']);
		$this->assertSame(expected: '@today+7d', actual: $query['filters']['deadline[lt]']);
		$this->assertSame(expected: ['key' => 'deadline', 'order' => 'asc'], actual: $query['sort'][0]);
	}//end testTermijnDezeWeekHoldsHerOpenCasesDueThisWeek()
}//end class
