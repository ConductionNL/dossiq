<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The KvK set's navigation overlay lays the record headers out as the KvK
 * boards draw them: the breadcrumb above the header card on a case and a
 * company, and a case's transition buttons on the card's first row
 * (kvk/DqCaseSoleProprietorship, kvk/DqCaseAnnualAccounts, kvk/DqCompany).
 *
 * @spec openspec/specs/case-management/spec.md
 */
class KvkRecordHeaderOverlayTest extends TestCase {

	/**
	 * The page overlays of the set's `menu_overlay`, by page id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pageOverlays(): array {
		$set = json_decode(
			(string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);
		$entry = array_values(array_filter($set['appConfig'], static fn (array $row): bool => $row['key'] === 'menu_overlay'))[0];
		$overlay = json_decode($entry['value'], true, 512, JSON_THROW_ON_ERROR);

		$pages = [];
		foreach ($overlay['pages'] as $page) {
			$pages[$page['id']] = $page;
		}

		return $pages;
	}//end pageOverlays()

	/**
	 * A case draws its breadcrumb above the header and its buttons on the title row.
	 *
	 * @return void
	 */
	public function testACaseDrawsItsBreadcrumbAboveAndItsButtonsOnTheTitleRow(): void {
		$config = $this->pageOverlays()['CaseDetail']['config'];

		$this->assertSame(expected: 'above', actual: $config['breadcrumbPlacement']);
		$this->assertFalse($config['headerActionsBelow']);
	}//end testACaseDrawsItsBreadcrumbAboveAndItsButtonsOnTheTitleRow()

	/**
	 * A company draws its breadcrumb above the header and keeps its own header keys.
	 *
	 * @return void
	 */
	public function testACompanyDrawsItsBreadcrumbAbove(): void {
		$config = $this->pageOverlays()['OrganisationDetail']['config'];

		$this->assertSame(expected: 'above', actual: $config['breadcrumbPlacement']);
		$this->assertArrayHasKey('statusPill', $config);
	}//end testACompanyDrawsItsBreadcrumbAbove()
}//end class
