<?php

/**
 * PortalThemes unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalThemes;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Portal\PortalThemes
 * @uses   \OCA\Dossiq\Portal\CitizenManifest
 * @uses   \OCA\Dossiq\Portal\CitizenCaseCollection
 * @uses   \OCA\Dossiq\Portal\PortalConversation
 * @uses   \OCA\Dossiq\Portal\SharedCaseCollection
 */
class PortalThemesTest extends TestCase {

	/**
	 * The resident's collections by id.
	 *
	 * @param array<string, string> $caseTypes The case type per filing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function collections(array $caseTypes = []): array {
		return array_column(array: (new CitizenManifest(caseTypes: $caseTypes))->collections(), column_key: null, index_key: 'id');
	}//end collections()

	/**
	 * The parking cases are "Mijn zaken" narrowed on the theme on the server, under their own id.
	 *
	 * @return void
	 */
	public function testTheParkingCasesAreMyCasesNarrowedOnTheTheme(): void {
		$collections = $this->collections();
		$mine = $collections['mijnZaken'];
		$parking = $collections['parkerenZaken'];

		$this->assertSame(expected: 'cases', actual: $parking['kind']);
		$this->assertSame(expected: 'parkeren', actual: $parking['theme']);
		$this->assertSame(expected: ['portalTheme' => 'parkeren'], actual: $parking['filter']);
		$this->assertSame(expected: $mine['fields'], actual: $parking['fields']);
		$this->assertSame(expected: $mine['scopeField'], actual: $parking['scopeField']);
		$this->assertArrayNotHasKey(key: 'theme', array: $mine);
		$this->assertArrayNotHasKey(key: 'filter', array: $mine);
	}//end testTheParkingCasesAreMyCasesNarrowedOnTheTheme()

	/**
	 * The parking tasks are the open requests narrowed on the theme, with the day they ask by.
	 *
	 * @return void
	 */
	public function testTheParkingTasksAreTheRequestsNarrowedOnTheTheme(): void {
		$tasks = $this->collections()['parkerenTaken'];

		$this->assertSame(expected: 'aanvullingsverzoek', actual: $tasks['schema']);
		$this->assertSame(expected: 'parkeren', actual: $tasks['theme']);
		$this->assertSame(expected: ['portalTheme' => 'parkeren'], actual: $tasks['filter']);
		$this->assertSame(expected: ['state' => 'open'], actual: $tasks['defaultFilters']);
		$this->assertSame(expected: 'Wat moet ik regelen', actual: $tasks['label']);
	}//end testTheParkingTasksAreTheRequestsNarrowedOnTheTheme()

	/**
	 * The permits stay on the parking page, the address without a label as the board writes it.
	 *
	 * @return void
	 */
	public function testThePermitsReadAsTheBoard(): void {
		$permits = $this->collections()[CitizenManifest::PERMIT_COLLECTION];

		$this->assertSame(expected: PortalThemes::PARKING, actual: $permits['theme']);
		$this->assertSame(expected: 'Kenteken', actual: $permits['fieldConfigs']['kenteken']['label']);
		$this->assertArrayNotHasKey(key: 'adres', array: $permits['fieldConfigs']);
	}//end testThePermitsReadAsTheBoard()

	/**
	 * A filing is offered on the parking page only when its case type is configured.
	 *
	 * @return void
	 */
	public function testAFilingIsOfferedOnlyForAConfiguredCaseType(): void {
		$actions = (new PortalThemes())->actions(
			caseTypes: ['applyParkingPermit' => 'ct-parking'],
			filing: ['schema' => 'case', 'scopeField' => 'portalSubject']
		);

		$this->assertCount(expectedCount: 1, haystack: $actions);
		$apply = $actions[0];
		$this->assertSame(expected: 'applyParkingPermit', actual: $apply['id']);
		$this->assertSame(expected: 'create', actual: $apply['type']);
		$this->assertSame(expected: 'Parkeervergunning aanvragen', actual: $apply['label']);
		$this->assertSame(expected: 'Voor bewoners en bedrijven in de binnenstad.', actual: $apply['summary']);
		$this->assertSame(expected: 'parkeren', actual: $apply['theme']);
		$this->assertSame(expected: ['caseType' => 'ct-parking', 'intakeChannel' => 'website'], actual: $apply['defaults']);
		$this->assertSame(expected: 'portalSubject', actual: $apply['scopeField']);
	}//end testAFilingIsOfferedOnlyForAConfiguredCaseType()

	/**
	 * Both parking filings reach the manifest when both case types are there.
	 *
	 * @return void
	 */
	public function testBothParkingFilingsReachTheManifest(): void {
		$manifest = new CitizenManifest(caseTypes: ['applyParkingPermit' => 'ct-1', 'buyVisitorHours' => 'ct-2']);
		$actions = array_column(array: $manifest->actions(), column_key: null, index_key: 'id');

		$this->assertSame(expected: 'Bezoekersuren kopen', actual: $actions['buyVisitorHours']['label']);
		$this->assertSame(expected: 'Koop extra uren voor uw bezoek bij uw bezoekersvergunning.', actual: $actions['buyVisitorHours']['summary']);
		$this->assertSame(expected: 'parkeren', actual: $actions['buyVisitorHours']['theme']);
		$this->assertArrayHasKey(key: 'applyParkingPermit', array: $actions);
		$unconfigured = array_column(array: (new CitizenManifest())->actions(), column_key: null, index_key: 'id');
		$this->assertArrayNotHasKey(key: 'buyVisitorHours', array: $unconfigured);
	}//end testBothParkingFilingsReachTheManifest()
}//end class
