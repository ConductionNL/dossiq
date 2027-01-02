<?php

/**
 * The ZGW side of every default mapping speaks ZGW's own field names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\Support\ZgwMappingFiles;
use OCA\Dossiq\Repair\Support\ZgwWireNames;
use PHPUnit\Framework\TestCase;

/**
 * Live, a zaak came out of /zaken/v1/zaken with `caseType`, `notes`,
 * `registrationDate` and `endDate`, so a ZGW client found no `zaaktype`.
 */
class ZgwWireNamesTest extends TestCase {

	/**
	 * Every default mapping, by its resource key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function defaults(): array {
		$mappings = [];
		foreach ((new ZgwMappingFiles())->byResource() as $resourceKey => $entry) {
			$mappings[$resourceKey] = $entry['mapping'];
		}

		return $mappings;
	}//end defaults()

	/**
	 * No default mapping answers or filters on a translated ZGW name.
	 *
	 * @return void
	 */
	public function testNoDefaultMappingCarriesATranslatedZgwName(): void {
		foreach ($this->defaults() as $name => $mapping) {
			$renames = (ZgwWireNames::renames()[$mapping['zgwResource']] ?? []);
			foreach (array_keys($renames['property'] ?? []) as $old) {
				$this->assertArrayNotHasKey(key: $old, array: $mapping['propertyMapping'], message: "$name answers '$old'");
				$this->assertNotContains(needle: $old, haystack: ($mapping['nullableFields'] ?? []), message: "$name lists '$old' as nullable");
			}

			foreach (array_keys($renames['query'] ?? []) as $old) {
				$this->assertArrayNotHasKey(key: $old, array: ($mapping['queryParameterMapping'] ?? []), message: "$name filters on '$old'");
			}
		}
	}//end testNoDefaultMappingCarriesATranslatedZgwName()

	/**
	 * Every restored name is read by its reverse mapping, or is an output-only field.
	 *
	 * @return void
	 */
	public function testEveryRestoredNameIsOneTheReverseMappingReadsOrAnOutputOnlyField(): void {
		$outputOnly = ['zaaktype', 'registratiedatum'];
		foreach ($this->defaults() as $name => $mapping) {
			$read = implode(' ', array_map('strval', ($mapping['reverseMapping'] ?? [])));
			foreach (array_values((ZgwWireNames::renames()[$mapping['zgwResource']]['property'] ?? [])) as $new) {
				$this->assertTrue(
					condition: str_contains($read, '{{ '.$new) || in_array($new, $outputOnly, true),
					message: "$name answers '$new', which its reverse mapping does not read"
				);
			}
		}
	}//end testEveryRestoredNameIsOneTheReverseMappingReadsOrAnOutputOnlyField()

	/**
	 * The zaak mapping answers and filters in ZGW names.
	 *
	 * @return void
	 */
	public function testTheZaakSpeaksZgw(): void {
		$keys = array_keys((new ZgwMappingFiles())->loadZaakMappings()['zaak']['propertyMapping']);

		foreach (['toelichting', 'zaaktype', 'registratiedatum', 'einddatum'] as $zgw) {
			$this->assertContains(needle: $zgw, haystack: $keys);
		}

		$queryKeys = array_keys((new ZgwMappingFiles())->loadZaakMappings()['zaak']['queryParameterMapping']);
		$this->assertSame(expected: ['zaaktype', 'einddatum'], actual: array_values(array_intersect(['zaaktype', 'einddatum'], $queryKeys)));
	}//end testTheZaakSpeaksZgw()

	/**
	 * A stored besluitinformatieobject mapping answers and filters on `besluit`, the ZGW name (brc-005, brc-008).
	 *
	 * @return void
	 */
	public function testTheBesluitinformatieobjectSpeaksZgw(): void {
		$restored = (new ZgwWireNames())->restore(
			mapping: [
				'zgwResource' => 'besluitinformatieobject',
				'propertyMapping' => ['decision' => '{{ decision }}', 'informatieobject' => '{{ document }}'],
				'queryParameterMapping' => ['decision' => ['field' => 'decision']],
			]
		);

		$this->assertSame(expected: ['besluit', 'informatieobject'], actual: array_keys($restored['propertyMapping']));
		$this->assertSame(expected: ['besluit'], actual: array_keys($restored['queryParameterMapping']));
	}//end testTheBesluitinformatieobjectSpeaksZgw()

	/**
	 * Restore renames in place, and a key already in ZGW form wins.
	 *
	 * @return void
	 */
	public function testRestoreRenamesInPlaceAndKeepsWhatIsAlreadyZgw(): void {
		$restored = (new ZgwWireNames())->restore(
			mapping: [
				'zgwResource' => 'decision',
				'propertyMapping' => ['url' => 'u', 'notes' => '{{ explanation }}', 'toelichting' => 'kept', 'date' => '{{ decisionDate }}'],
			]
		);

		$this->assertSame(expected: ['url' => 'u', 'toelichting' => 'kept', 'datum' => '{{ decisionDate }}'], actual: $restored['propertyMapping']);
	}//end testRestoreRenamesInPlaceAndKeepsWhatIsAlreadyZgw()

	/**
	 * A mapping of a resource without renames is left as it is.
	 *
	 * @return void
	 */
	public function testAnUnknownResourceIsLeftAlone(): void {
		$mapping = ['zgwResource' => 'abonnement', 'propertyMapping' => ['notes' => 'x'], 'nullableFields' => ['endDate']];

		$this->assertSame(expected: $mapping, actual: (new ZgwWireNames())->restore(mapping: $mapping));
	}//end testAnUnknownResourceIsLeftAlone()
}//end class
