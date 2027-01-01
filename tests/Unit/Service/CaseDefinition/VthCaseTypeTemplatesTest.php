<?php

/**
 * The vth package ships the case types its spec names, with the parts the spec lists.
 *
 * These tests read the package file the importer reads and check, per case
 * type, the processing deadline, status types, document types, property
 * definitions and role types the VTH templates promise. A part dropped from
 * the package fails here instead of in a municipality's import.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/vth-module/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use PHPUnit\Framework\TestCase;

/**
 * The parts of the shipped VTH case types.
 */
class VthCaseTypeTemplatesTest extends TestCase {

	/**
	 * The names of one kind of part of the shipped case type with this title.
	 *
	 * @param string $title The case type title.
	 * @param string $kind  One of statusTypes, roleTypes, propertyDefinitions or documentTypes.
	 *
	 * @return array<int, string> The part names, in package order.
	 */
	private function partsOf(string $title, string $kind): array {
		$package = json_decode(
			json: (string) file_get_contents(filename: __DIR__ . '/../../../../lib/Settings/packages/vth/case-type.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		$caseTypeId = null;
		foreach ($package['caseType'] as $caseType) {
			if (($caseType['title'] ?? '') === $title) {
				$caseTypeId = $caseType['id'];
			}
		}

		self::assertNotNull($caseTypeId, 'The vth package ships no case type titled ' . $title . '.');

		$names = [];
		foreach ($package[$kind] as $part) {
			if (($part['caseType'] ?? '') === $caseTypeId) {
				$names[] = (string) $part['name'];
			}
		}

		return $names;
	}//end partsOf()

	/**
	 * The processing deadline of the shipped case type with this title.
	 *
	 * @param string $title The case type title.
	 *
	 * @return string The ISO 8601 duration.
	 */
	private function deadlineOf(string $title): string {
		$package = json_decode(
			json: (string) file_get_contents(filename: __DIR__ . '/../../../../lib/Settings/packages/vth/case-type.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		foreach ($package['caseType'] as $caseType) {
			if (($caseType['title'] ?? '') === $title) {
				return (string) $caseType['processingDeadline'];
			}
		}

		self::fail('The vth package ships no case type titled ' . $title . '.');
	}//end deadlineOf()

	/**
	 * The omgevingsvergunning template ships its deadline, statuses, documents, properties and roles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-omgevingsvergunning-template
	 */
	public function testTheOmgevingsvergunningTemplateShipsWhatTheSpecLists(): void {
		$title = 'Omgevingsvergunning Bouwactiviteit';

		self::assertSame('P56D', $this->deadlineOf(title: $title));

		foreach (['Ontvangen', 'Ontvankelijkheidstoets', 'In behandeling', 'Advies', 'Besluitvorming', 'Afgehandeld'] as $status) {
			self::assertContains($status, $this->partsOf(title: $title, kind: 'statusTypes'));
		}

		foreach (['Bouwtekening', 'Constructieberekening', 'Situatietekening', 'Welstandsadvies', "Foto's bestaande situatie"] as $document) {
			self::assertContains($document, $this->partsOf(title: $title, kind: 'documentTypes'));
		}

		foreach (['bouwkosten', 'oppervlakte', 'aantalBouwlagen', 'bagObject'] as $property) {
			self::assertContains($property, $this->partsOf(title: $title, kind: 'propertyDefinitions'));
		}

		foreach (['Behandelaar', 'Aanvrager', 'Gemachtigde', 'Adviseur (welstand)'] as $role) {
			self::assertContains($role, $this->partsOf(title: $title, kind: 'roleTypes'));
		}
	}//end testTheOmgevingsvergunningTemplateShipsWhatTheSpecLists()

	/**
	 * The handhavingszaak template ships the spec's statuses and document types.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-handhavingszaak-template
	 */
	public function testTheHandhavingszaakTemplateShipsItsStatusesAndDocuments(): void {
		$title = 'Handhavingszaak';

		self::assertSame(
			['Constatering', 'Vooraankondiging', 'Zienswijze', 'Handhavingsbesluit', 'Begunstigingstermijn', 'Hercontrole', 'Afgehandeld'],
			$this->partsOf(title: $title, kind: 'statusTypes')
		);

		foreach (['Constateringsrapport', 'Vooraankondigingsbrief', 'Handhavingsbesluit', 'Dwangsombeschikking'] as $document) {
			self::assertContains($document, $this->partsOf(title: $title, kind: 'documentTypes'));
		}

		foreach (['overtredingstype', 'ernst', 'gedrag'] as $property) {
			self::assertContains($property, $this->partsOf(title: $title, kind: 'propertyDefinitions'));
		}
	}//end testTheHandhavingszaakTemplateShipsItsStatusesAndDocuments()
}//end class
