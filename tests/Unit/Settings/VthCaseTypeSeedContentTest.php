<?php

/**
 * The VTH case definition package ships the case types the seed spec names.
 *
 * Each test reads lib/Settings/packages/vth/case-type.json and checks one
 * case type against the statuses, roles, documents, properties and
 * deadlines that openspec/specs/vth-case-type-seed/spec.md lists for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class VthCaseTypeSeedContentTest extends TestCase {

	/**
	 * The package file, relative to the repository root.
	 *
	 * @var string
	 */
	private const PACKAGE_FILE = __DIR__ . '/../../../lib/Settings/packages/vth/case-type.json';

	/**
	 * One case type with its rows, read from the package file.
	 *
	 * @param string $title The case type title.
	 *
	 * @return array{caseType: array<string, mixed>, statuses: array<int, string>, roles: array<int, string>, documents: array<int, string>, properties: array<string, array<string, mixed>>}
	 */
	private function seed(string $title): array {
		$data = json_decode((string)file_get_contents(self::PACKAGE_FILE), true, 512, JSON_THROW_ON_ERROR);
		$matches = array_values(array_filter($data['caseType'], static fn (array $row): bool => $row['title'] === $title));
		self::assertCount(1, $matches, 'Exactly one case type is titled ' . $title . '.');
		$id = $matches[0]['id'];

		$own = static fn (string $key): array => array_values(array_filter($data[$key], static fn (array $row): bool => $row['caseType'] === $id));
		$statuses = $own('statusTypes');
		usort($statuses, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
		$properties = [];
		foreach ($own('propertyDefinitions') as $row) {
			$properties[$row['name']] = $row;
		}

		return [
			'caseType'   => $matches[0],
			'statuses'   => array_column($statuses, 'name'),
			'roles'      => array_map('strtolower', array_column($own('roleTypes'), 'name')),
			'documents'  => array_map('strtolower', array_column($own('documentTypes'), 'name')),
			'properties' => $properties,
		];
	}//end seed()

	/**
	 * Assert a case type holds every listed name, lower-cased.
	 *
	 * @param array<int, string> $expected The names the spec lists.
	 * @param array<int, string> $actual The names the package ships, lower-cased.
	 *
	 * @return void
	 */
	private function assertHolds(array $expected, array $actual): void {
		foreach ($expected as $name) {
			self::assertContains($name, $actual);
		}
	}//end assertHolds()

	/**
	 * Omgevingsvergunning Bouwactiviteit.
	 *
	 * @return void
	 */
	public function testOmgevingsvergunningBouwactiviteitCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Omgevingsvergunning Bouwactiviteit');

		self::assertSame(['Ontvangen', 'Ontvankelijkheidstoets', 'In behandeling', 'Advies', 'Besluitvorming', 'Bekendmaking', 'Afgehandeld'], $seed['statuses']);
		$this->assertHolds(['behandelaar', 'aanvrager', 'gemachtigde', 'adviseur (welstand)', 'adviseur (brandweer)', 'teamleider'], $seed['roles']);
		$this->assertHolds(['bouwtekening', 'constructieberekening', 'situatietekening', 'welstandsadvies', "foto's bestaande situatie", 'besluit', 'bekendmakingstekst'], $seed['documents']);
		foreach (['bouwkosten', 'oppervlakte', 'aantalBouwlagen', 'bagObject', 'activiteiten', 'procedureType', 'dsoVerzoekId'] as $name) {
			self::assertArrayHasKey($name, $seed['properties']);
		}

		self::assertSame('number', $seed['properties']['bouwkosten']['propertyType']);
		self::assertSame('enum', $seed['properties']['procedureType']['propertyType']);
		self::assertSame(['regulier', 'uitgebreid'], $seed['properties']['procedureType']['enumValues']);
		self::assertSame('P56D', $seed['caseType']['processingDeadline']);
		self::assertSame('P42D', $seed['caseType']['extensionPeriod']);
	}//end testOmgevingsvergunningBouwactiviteitCarriesItsSeedConfiguration()

	/**
	 * Sloopmelding.
	 *
	 * @return void
	 */
	public function testSloopmeldingCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Sloopmelding');

		self::assertSame(['Ontvangen', 'Beoordeling', 'Akkoord', 'Afgehandeld'], $seed['statuses']);
		self::assertSame('P28D', $seed['caseType']['processingDeadline']);
		self::assertSame('boolean', $seed['properties']['asbestInventarisatie']['propertyType']);
		self::assertSame('number', $seed['properties']['sloopOppervlakte']['propertyType']);
	}//end testSloopmeldingCarriesItsSeedConfiguration()

	/**
	 * Toezichtzaak Bouw.
	 *
	 * @return void
	 */
	public function testToezichtzaakBouwCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Toezichtzaak Bouw');

		self::assertSame(['Gepland', 'Inspectie fase 1', 'Inspectie fase 2', 'Inspectie fase 3', 'Rapport', 'Opvolging', 'Afgehandeld'], $seed['statuses']);
		$this->assertHolds(['inspecteur', 'contactpersoon', 'opdrachtgever'], $seed['roles']);
		$this->assertHolds(['constateringsrapport', 'inspectierapport', "foto's"], $seed['documents']);
		self::assertNotContains('inspectieapport', $seed['documents']);
		self::assertArrayHasKey('bouwvergunningZaak', $seed['properties']);
		self::assertSame('json', $seed['properties']['inspectieFases']['propertyType']);
		self::assertSame(['conform', 'niet_conform', 'deels_conform'], $seed['properties']['laatsteInspectieResultaat']['enumValues']);
	}//end testToezichtzaakBouwCarriesItsSeedConfiguration()

	/**
	 * Toezichtzaak Milieu.
	 *
	 * @return void
	 */
	public function testToezichtzaakMilieuCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Toezichtzaak Milieu');

		self::assertSame(['Gepland', 'Inspectie', 'Rapport', 'Opvolging', 'Afgehandeld'], $seed['statuses']);
		$this->assertHolds(['inspecteur', 'contactpersoon', 'inrichtinghouder'], $seed['roles']);
		self::assertSame(['periodiek', 'incidenteel'], $seed['properties']['inspectieType']['enumValues']);
		self::assertSame(['hoog', 'midden', 'laag'], $seed['properties']['risicoCategorie']['enumValues']);
		self::assertSame('number', $seed['properties']['voorgaandeInspecties']['propertyType']);
	}//end testToezichtzaakMilieuCarriesItsSeedConfiguration()

	/**
	 * Invorderingszaak.
	 *
	 * @return void
	 */
	public function testInvorderingszaakCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Invorderingszaak');

		self::assertSame(['Verbeuring', 'Invordering', 'Betaald', 'Afgehandeld'], $seed['statuses']);
		self::assertArrayHasKey('bronHandhavingszaak', $seed['properties']);
		self::assertSame('number', $seed['properties']['verbeurdBedrag']['propertyType']);
		self::assertSame('date', $seed['properties']['verbeuringsDatum']['propertyType']);
	}//end testInvorderingszaakCarriesItsSeedConfiguration()

	/**
	 * Handhavingszaak.
	 *
	 * The properties carry the English names they were renamed to; the spec
	 * still lists the Dutch ones (interventie, dwangsomBedrag,
	 * dwangsomMaximaal, begunstigingstermijn).
	 *
	 * @return void
	 */
	public function testHandhavingszaakCarriesItsSeedConfiguration(): void {
		$seed = $this->seed('Handhavingszaak');

		self::assertSame(['Constatering', 'Vooraankondiging', 'Zienswijze', 'Handhavingsbesluit', 'Begunstigingstermijn', 'Hercontrole', 'Afgehandeld'], $seed['statuses']);
		$this->assertHolds(['behandelaar', 'overtreder', 'gemachtigde', 'teamleider'], $seed['roles']);
		$this->assertHolds(['constateringsrapport', 'vooraankondigingsbrief', 'handhavingsbesluit', 'dwangsombeschikking', 'hercontrolerapport'], $seed['documents']);
		self::assertSame('string', $seed['properties']['overtredingstype']['propertyType']);
		self::assertSame(['gering', 'aanzienlijk', 'ernstig'], $seed['properties']['ernst']['enumValues']);
		self::assertSame(['goedwillend', 'onverschillig', 'calculerend', 'crimineel'], $seed['properties']['gedrag']['enumValues']);
		self::assertSame('string', $seed['properties']['intervention']['propertyType']);
		self::assertSame('number', $seed['properties']['penaltyPaymentAmount']['propertyType']);
		self::assertSame('number', $seed['properties']['penaltyPaymentMaximum']['propertyType']);
		self::assertSame('number', $seed['properties']['compliancePeriod']['propertyType']);
		self::assertArrayHasKey('bronInspectie', $seed['properties']);
	}//end testHandhavingszaakCarriesItsSeedConfiguration()
}//end class
