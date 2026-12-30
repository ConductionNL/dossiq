<?php

/**
 * PortalThemes unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalThemes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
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
	 * A parking task names its case by title and number, as board ThemeOverview writes it.
	 *
	 * @return void
	 */
	public function testAParkingTaskNamesItsCaseByTitleAndNumber(): void {
		$tasks = $this->collections()['parkerenTaken'];

		$this->assertContains(needle: 'caseIdentifier', haystack: $tasks['fields']);
		$this->assertSame(expected: ['caseTitle', 'caseIdentifier', 'amountDue'], actual: $tasks['subtitleFields']);
		$this->assertSame(expected: 'zaak {value}', actual: $tasks['fieldConfigs']['caseIdentifier']['template']);
		// A payment names its amount, written in euros ("€ 38,50").
		$this->assertContains(needle: 'amountDue', haystack: $tasks['fields']);
		$this->assertSame(expected: 'eur', actual: $tasks['fieldConfigs']['amountDue']['format']);
		// The overview's own task line stays the case title alone.
		$this->assertSame(expected: ['caseTitle'], actual: $this->collections()['vragenAanU']['subtitleFields']);
	}//end testAParkingTaskNamesItsCaseByTitleAndNumber()

	/**
	 * The permits stay on the parking page, the address without a label as the board writes it.
	 *
	 * @return void
	 */
	public function testThePermitsReadAsTheBoard(): void {
		$permits = $this->collections()[CitizenManifest::PERMIT_COLLECTION];

		$this->assertSame(expected: PortalThemes::PARKING, actual: $permits['theme']);
		$this->assertSame(expected: 'Kenteken', actual: $permits['fieldConfigs']['kenteken']['label']);
		// An empty label, not an absent one: without it portaliq writes the schema's title ("Address") before the value.
		$this->assertSame(expected: '', actual: $permits['fieldConfigs']['adres']['label']);
	}//end testThePermitsReadAsTheBoard()
}//end class
