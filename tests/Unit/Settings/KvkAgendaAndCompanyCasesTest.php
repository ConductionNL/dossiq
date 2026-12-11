<?php

/**
 * The KvK example set's agenda for today and the cases on Groenwerk's bv:
 * the start page's agenda (board LpStart) and the company page's cases
 * (board DqCompany) read these rows.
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
 * Today's agenda and the bv's cases in the kvk fragment.
 */
class KvkAgendaAndCompanyCasesTest extends TestCase {

	/**
	 * The kvk fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);
	}//end set()

	/**
	 * Sanne's day holds the four appointments the board draws, each today and on a case of the set.
	 *
	 * @return void
	 */
	public function testSannesDayHasTheFourAppointmentsOfTheBoard(): void {
		$set   = $this->set();
		$cases = array_column(array_filter($set['objects'], static fn (array $row): bool => ($row['schema'] ?? '') === 'case'), 'key');
		$sanne = array_values(array_filter($set['appointments'], static fn (array $row): bool => $row['data']['owner'] === '{{cast:sanneverhoeven.uid}}'));

		$this->assertSame(
			expected: ['{{datetime:0 09:30}}', '{{datetime:0 11:00}}', '{{datetime:0 14:00}}', '{{datetime:0 15:30}}'],
			actual: array_map(static fn (array $row): string => $row['data']['start'], $sanne)
		);
		foreach ($set['appointments'] as $row) {
			$this->assertMatchesRegularExpression(pattern: '/^\{\{object:(.+)\.id\}\}$/', string: $row['data']['object']);
			$key = preg_replace('/^\{\{object:(.+)\.id\}\}$/', '$1', $row['data']['object']);
			$this->assertContains(needle: $key, haystack: $cases, message: $row['key'].' is on a case of the set');
		}
	}//end testSannesDayHasTheFourAppointmentsOfTheBoard()

	/**
	 * The bv's registration, continuation and UBO filing have the bv as requester.
	 *
	 * @return void
	 */
	public function testTheBvIsTheRequesterOfItsThreeCases(): void {
		$cases = array_column($this->set()['objects'], 'data', 'key');

		foreach (['kvk-groenwerk-bv', 'kvk-groenwerk-voortzetting', 'kvk-groenwerk-ubo'] as $key) {
			$this->assertSame(expected: '{{object:bedrijf-groenwerkbv.id}}', actual: $cases[$key]['requester'], message: $key);
		}

		// Dossiq's requester projection rewrites the initiator from the requester on save,
		// so the fragment names the bv there too, or the set's proof reports the field as not kept.
		foreach (['kvk-groenwerk-bv', 'kvk-groenwerk-voortzetting'] as $key) {
			$this->assertSame(expected: '{{cast:groenwerkbv.name}}', actual: $cases[$key]['initiatorDisplayName'], message: $key);
		}
	}//end testTheBvIsTheRequesterOfItsThreeCases()

	/**
	 * Sanne's appointments carry the place the boards print under them, in their lower case.
	 *
	 * @return void
	 */
	public function testSannesAppointmentsCarryTheBoardsPlaces(): void {
		$sanne = array_values(array_filter($this->set()['appointments'], static fn (array $row): bool => $row['data']['owner'] === '{{cast:sanneverhoeven.uid}}'));

		$this->assertSame(
			expected: ['kamer 3.08 · {{cast:ruud.displayName}}', 'balie 2', 'telefonisch', 'online'],
			actual: array_map(static fn (array $row): string => $row['data']['location'], $sanne)
		);
	}//end testSannesAppointmentsCarryTheBoardsPlaces()

	/**
	 * Ruud's appointments carry the line kvk/LpTeamLead prints under them.
	 *
	 * @return void
	 */
	public function testRuudsAppointmentsCarryTheTeamLeadBoardsLines(): void {
		$ruud = array_values(array_filter($this->set()['appointments'], static fn (array $row): bool => $row['data']['owner'] === '{{cast:ruud.uid}}'));

		$this->assertSame(
			expected: [
				'kamer 3.08 · verdeling december',
				'deponeringen en de signalen aan het OM',
				'met {{cast:esmee.displayName}} en {{cast:bas.displayName}} · terugbelverzoeken',
				'online · {{cast:iris.displayName}}',
				'met facilitair',
			],
			actual: array_map(static fn (array $row): string => $row['data']['location'], $ruud)
		);
		$this->assertSame(expected: 'Rooster balie zaterdag 5 december', actual: $ruud[4]['data']['summary']);
	}//end testRuudsAppointmentsCarryTheTeamLeadBoardsLines()

	/**
	 * Sanne's work instruction session carries the meta line kvk/LpStart prints under it in "Vandaag eerst".
	 *
	 * @return void
	 */
	public function testSannesWorkInstructionSessionCarriesTheStartBoardsMetaLine(): void {
		$sanne = array_values(array_filter($this->set()['appointments'], static fn (array $row): bool => $row['key'] === 'kvk-ubo-sanne'));

		$this->assertSame(expected: 'Werkinstructie UBO-opgave 2.3', actual: $sanne[0]['data']['summary']);
		$this->assertSame(expected: 'geldt vanaf 1 december · online sessie van {{cast:iris.displayName}}', actual: $sanne[0]['data']['description']);
	}//end testSannesWorkInstructionSessionCarriesTheStartBoardsMetaLine()

	/**
	 * Only Fenna Roelofs' counter appointment carries public words, the ones board kvk/PtStatus prints in its aside "Afspraak".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-hands-the-portal-the-appointments-marked-for-the-resident
	 */
	public function testOnlyFennasAppointmentCarriesThePortalsPublicWords(): void {
		$public = array_filter($this->set()['appointments'], static fn (array $row): bool => isset($row['data']['public']));

		$this->assertSame(expected: ['kvk-afspraak-fenna'], actual: array_values(array_column($public, 'key')));
		$this->assertSame(
			expected: ['summary' => 'Identiteitscontrole en KVK-nummer', 'location' => 'KVK-kantoor Utrecht, balie 2'],
			actual: array_values($public)[0]['data']['public']
		);
	}//end testOnlyFennasAppointmentCarriesThePortalsPublicWords()
}//end class
