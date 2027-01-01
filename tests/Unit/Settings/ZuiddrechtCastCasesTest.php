<?php

/**
 * The zuiddrecht example set holds the cases of the cast residents and businesses.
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
 * @spec openspec/specs/example-set/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Scenario: The set adds cases for the cast residents and businesses.
 */
class ZuiddrechtCastCasesTest extends TestCase {

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json';

	/**
	 * The fragment's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$this->assertIsArray(actual: $fragment);

		return array_column($fragment['objects'], null, 'key');
	}//end objects()

	/**
	 * Henk Bakker's parking permit is granted and came in over the phone with a KCC contact.
	 *
	 * @return void
	 */
	public function testHenkHasAGrantedParkingPermitWithItsKccPhoneContact(): void {
		$objects = $this->objects();
		$case    = $objects['parkeren-henk']['data'];

		$this->assertSame(expected: '{{object:persoon-henk.id}}', actual: $case['requester']);
		$this->assertSame(expected: 'phone', actual: $case['intakeChannel']);
		$this->assertSame(expected: 'Verleend', actual: $objects['parkeren-henk-resultaat']['data']['name']);
		$this->assertSame(expected: '{{object:parkeren-henk.id}}', actual: $objects['parkeren-henk-resultaat']['data']['case']);

		$contact = $objects['parkeren-henk-telefoon']['data'];
		$this->assertSame(expected: 'phone', actual: $contact['notificationChannel']);
		$this->assertSame(expected: '{{object:parkeren-henk.id}}', actual: $contact['case']);
		$this->assertSame(expected: '{{cast:daan.uid}}', actual: $contact['kccEmployeeId']);
	}//end testHenkHasAGrantedParkingPermitWithItsKccPhoneContact()

	/**
	 * Henk Bakker's plate change names Linda Bakker as the person acting for him.
	 *
	 * @return void
	 */
	public function testHenksPlateChangeHasLindaAsGemachtigde(): void {
		$objects = $this->objects();

		$this->assertSame(expected: '{{object:persoon-henk.id}}', actual: $objects['kenteken-henk']['data']['requester']);

		$role = $objects['kenteken-henk-gemachtigde']['data'];
		$this->assertSame(expected: '{{object:kenteken-henk.id}}', actual: $role['case']);
		$this->assertSame(expected: '{{cast:linda.displayName}}', actual: $role['name']);
		$this->assertSame(expected: '{{cast:linda.uid}}', actual: $role['participant']);
		$this->assertSame(expected: '{{object:persoon-henk.id}}', actual: $role['representedParty']);
	}//end testHenksPlateChangeHasLindaAsGemachtigde()

	/**
	 * Fatima El-Amrani's report has a planned desk appointment.
	 *
	 * @return void
	 */
	public function testFatimasReportHasAPlannedDeskAppointment(): void {
		$objects = $this->objects();

		$this->assertSame(expected: '{{object:persoon-fatima.id}}', actual: $objects['melding-fatima']['data']['requester']);
		$this->assertSame(expected: 'report', actual: $objects['melding-fatima-telefoon']['data']['nature']);

		$action = $objects['melding-fatima-afspraak']['data'];
		$this->assertSame(expected: '{{object:melding-fatima.id}}', actual: $action['case']);
		$this->assertSame(expected: 'planned', actual: $action['state']);
		$this->assertSame(expected: '{{object:afspraak-balie.identifier}}', actual: $action['actionType']);
	}//end testFatimasReportHasAPlannedDeskAppointment()

	/**
	 * The butcher's canopy permit is filed under its KVK number, and CloudGemeente's Woo request is handled.
	 *
	 * @return void
	 */
	public function testTheCanopyIsFiledUnderItsKvkNumberAndTheWooRequestIsHandled(): void {
		$objects = $this->objects();

		$canopy = $objects['terras-slagerij']['data'];
		$this->assertSame(expected: '{{object:bedrijf-slagerij.id}}', actual: $canopy['requester']);
		$this->assertSame(expected: 'company', actual: $canopy['initiatorType']);
		$this->assertSame(expected: 'kvk:{{cast:slagerij.kvk}}', actual: $canopy['portalParty']);

		$woo = $objects['woo-zaaksysteem']['data'];
		$this->assertSame(expected: '{{object:bedrijf-cloudgemeente.id}}', actual: $woo['requester']);
		$this->assertArrayHasKey(key: 'endDate', array: $woo);
		$this->assertSame(expected: '{{object:woo-zaaksysteem.id}}', actual: $objects['woo-zaaksysteem-resultaat']['data']['case']);
		$this->assertSame(expected: '{{object:woo-zaaksysteem.id}}', actual: $objects['woo-zaaksysteem-besluit']['data']['case']);
	}//end testTheCanopyIsFiledUnderItsKvkNumberAndTheWooRequestIsHandled()
}//end class
