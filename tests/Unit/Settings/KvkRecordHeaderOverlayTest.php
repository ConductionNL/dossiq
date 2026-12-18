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
		$this->assertFalse(condition: $config['headerActionsBelow']);
	}//end testACaseDrawsItsBreadcrumbAboveAndItsButtonsOnTheTitleRow()

	/**
	 * An annual-accounts filing case draws its buttons under the header line (kvk/DqCaseAnnualAccounts),
	 * every other case keeps them on the title row (kvk/DqCaseSoleProprietorship).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAFilingCaseDrawsItsButtonsUnderTheHeaderLine(): void {
		$config = $this->pageOverlays()['CaseDetail']['config'];

		$this->assertSame(
			expected: ['field' => 'caseTypeIdentifier', 'value' => 'kvk-deponering-jaarrekening'],
			actual: $config['headerActionsBelowWhen']
		);
	}//end testAFilingCaseDrawsItsButtonsUnderTheHeaderLine()

	/**
	 * A case keeps Edit in the Meer menu, so the header row holds only the record's own
	 * moves as kvk/DqCaseSoleProprietorship draws them. A company draws no Meer at all
	 * (kvk/DqCompany): no Edit (its facts change through Wijziging doorgeven), no Record
	 * contact in the header, and the menu's own entries off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testEditSitsInTheMenuOnACaseAndACompanyDrawsNoMenu(): void {
		$pages = $this->pageOverlays();

		$this->assertTrue(condition: $pages['CaseDetail']['config']['editInMenu']);

		$company = $pages['OrganisationDetail'];
		$this->assertArrayNotHasKey(key: 'editInMenu', array: $company['config']);
		$this->assertFalse(condition: $company['config']['showEditAction']);
		$this->assertSame(
			expected: ['showRefresh' => false, 'showHelpLinks' => false, 'showMarkUnread' => false, 'showOpenSidebar' => false],
			actual: $company['config']['actionsMenu']
		);
		$this->assertSame(
			expected: ['headerActions' => ['log-contact' => null, 'new-case-for-contact' => ['variant' => 'primary']]],
			actual: $company['configPatch']
		);
	}//end testEditSitsInTheMenuOnACaseAndACompanyDrawsNoMenu()

	/**
	 * A company's row is the board's (kvk/DqCompany): Uittreksel, Wijziging doorgeven and
	 * Nieuwe zaak, the first two starting a case of the package's own case type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testACompanyDrawsTheBoardsThreeButtons(): void {
		$page = $this->pageOverlays()['OrganisationDetail'];

		$this->assertSame(
			expected: ['kvk-extract', 'kvk-report-change', 'new-case-for-contact'],
			actual: $page['config']['quickActions']
		);

		$caseTypes = [
			'kvk-extract'       => ['handelsregister-kwaliteit', 'kvk-uittreksel'],
			'kvk-report-change' => ['handelsregister-mutaties', 'kvk-wijziging-gegevens'],
		];
		$actions   = $page['configAppend']['headerActions'];
		$this->assertSame(expected: array_keys($caseTypes), actual: array_column($actions, 'id'));
		foreach ($actions as $action) {
			[$package, $identifier] = $caseTypes[$action['id']];
			$this->assertSame(expected: '@objectId', actual: $action['props']['requester']);
			$this->assertSame(expected: $this->packageCaseTypeId(package: $package, identifier: $identifier), actual: $action['props']['caseType']);
		}
	}//end testACompanyDrawsTheBoardsThreeButtons()

	/**
	 * The id a case type package ships for one of its case types.
	 *
	 * @param string $package    The package folder.
	 * @param string $identifier The case type identifier.
	 *
	 * @return string The id, '' when the package does not ship it.
	 */
	private function packageCaseTypeId(string $package, string $identifier): string {
		$json = (string)file_get_contents(__DIR__.'/../../../lib/Settings/packages/'.$package.'/case-type.json');
		$found = '';
		if (preg_match('/"id":\s*"([0-9a-f-]{36})",\s*"identifier":\s*"'.preg_quote($identifier, '/').'"/', $json, $match) === 1) {
			$found = $match[1];
		}

		return $found;
	}//end packageCaseTypeId()

	/**
	 * A company draws its breadcrumb above the header and keeps its own header keys.
	 *
	 * @return void
	 */
	public function testACompanyDrawsItsBreadcrumbAbove(): void {
		$config = $this->pageOverlays()['OrganisationDetail']['config'];

		$this->assertSame(expected: 'above', actual: $config['breadcrumbPlacement']);
		$this->assertArrayHasKey(key: 'statusPill', array: $config);
	}//end testACompanyDrawsItsBreadcrumbAbove()

	/**
	 * A case reads the boards' line under its name: an annual-accounts case its
	 * last filing date and how late it is, a registration when it came in.
	 *
	 * @return void
	 */
	public function testACaseReadsTheBoardsLineUnderItsName(): void {
		$lines = $this->pageOverlays()['CaseDetail']['config']['headerLine'];

		$texts = array_column(array: $lines, column_key: 'text');
		$this->assertSame(
			expected: 'Uiterste deponeerdatum {deadline|longdate:year} · {deadline|days} dagen te laat',
			actual: $texts[0]
		);
		$this->assertSame(expected: 'kvk-deponering-jaarrekening', actual: $lines[0]['when']['all'][0]['value']);
		$this->assertContains(needle: 'Online ingediend op {receivedAt|longdate}', haystack: $texts);
		// Every entry is conditional, so a case of another type draws no line.
		foreach ($lines as $line) {
			$this->assertArrayHasKey(key: 'when', array: $line);
		}
	}//end testACaseReadsTheBoardsLineUnderItsName()

	/**
	 * An open case past its deadline marks its header late, so the kvk theme
	 * draws the top line red (kvk/DqCaseAnnualAccounts).
	 *
	 * @return void
	 */
	public function testALateOpenCaseMarksItsHeaderLate(): void {
		$states = $this->pageOverlays()['CaseDetail']['config']['headerStateWhen'];

		$this->assertSame(expected: 'late', actual: $states[0]['state']);
		$this->assertSame(
			expected: [
				['field' => 'deadline', 'op' => 'lt', 'value' => '@today'],
				['field' => 'isFinalStatus', 'op' => 'neq', 'value' => true],
			],
			actual: $states[0]['when']['all']
		);
	}//end testALateOpenCaseMarksItsHeaderLate()

	/**
	 * Beside the case-type chip and the status pill a case reads one muted
	 * line: its number, its step and its handler, "HR-2026-0412 · stap 4 van 5
	 * · behandelaar Sanne Verhoeven" (kvk/DqCaseSoleProprietorship,
	 * kvk/DqCaseAnnualAccounts).
	 *
	 * @return void
	 */
	public function testACaseReadsNumberStepAndHandlerOnThePillsRow(): void {
		$config = $this->pageOverlays()['CaseDetail']['config'];

		$this->assertTrue(condition: $config['headerFieldsPlain']);
		$fields = $config['headerFields'];
		$this->assertSame(expected: 'identifier', actual: $fields[0]);
		$this->assertSame(expected: 'steps', actual: $fields[1]['format']);
		$this->assertSame(expected: 'stap {current} van {total}', actual: $fields[1]['widgetProps']['text']);
		$this->assertFalse(condition: $fields[1]['widgetProps']['dots']);
		$this->assertSame(
			expected: '/apps/dossiq/api/case-types/@object.caseType/blueprint?case=@objectId',
			actual: $fields[1]['widgetProps']['stepsSource']['url']
		);
		$this->assertSame(expected: ['key' => 'assignee', 'text' => 'behandelaar {assignee|user}'], actual: $fields[2]);
		$this->assertCount(expectedCount: 3, haystack: $fields);
	}//end testACaseReadsNumberStepAndHandlerOnThePillsRow()

	/**
	 * A company draws the building tile left of its name (kvk/DqCompany).
	 *
	 * @return void
	 */
	public function testACompanyDrawsTheBuildingTile(): void {
		$config = $this->pageOverlays()['OrganisationDetail']['config'];

		$this->assertSame(expected: ['icon' => 'OfficeBuildingOutline'], actual: $config['headerTile']);
	}//end testACompanyDrawsTheBuildingTile()

	/**
	 * A company's tab strip is the header card's last row (kvk/DqCompany).
	 *
	 * @return void
	 */
	public function testACompanyDrawsItsTabsInTheHeaderCard(): void {
		$config = $this->pageOverlays()['OrganisationDetail']['config'];

		$this->assertTrue(condition: $config['tabsInHeader']);
	}//end testACompanyDrawsItsTabsInTheHeaderCard()
}//end class
