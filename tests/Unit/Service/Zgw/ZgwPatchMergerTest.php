<?php

/**
 * Unit tests for ZgwPatchMerger.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwPatchMerger;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for laying a ZGW PATCH over the stored object.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwPatchMerger::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ZgwMappingFiles::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwStoredStringFields::class)]
class ZgwPatchMergerTest extends TestCase {

	/**
	 * A zaaktype-like mapping: a plain field, an array field cast back, a JSON-string field,
	 * and a template that reads two ZGW fields.
	 *
	 * @var array
	 */
	private const MAPPING = [
		'reverseMapping' => [
			'title'              => '{{ omschrijving }}',
			'productsOrServices' => '{{ productenOfDiensten | json_encode }}',
			'relatedCaseTypes'   => '{{ gerelateerdeZaaktypen | json_encode }}',
			'period'             => '{{ beginGeldigheid }} {{ eindeGeldigheid }}',
		],
		'reverseCast'    => ['productsOrServices' => 'jsonToArray'],
	];

	/**
	 * Only the fields the body touched are taken over; the rest of the stored object stays.
	 *
	 * @return void
	 */
	public function testOnlyTouchedFieldsAreTakenOver(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['title' => 'Oud', 'description' => 'blijft', 'period' => 'x'],
			body: ['omschrijving' => 'Nieuw', 'beginGeldigheid' => '2026-01-01'],
			englishData: ['title' => 'Nieuw', 'description' => 'overschreven?', 'period' => 'y'],
			mappingConfig: self::MAPPING
		);

		$this->assertSame('Nieuw', $merged['title']);
		$this->assertSame('blijft', $merged['description']);
		$this->assertSame('x', $merged['period'], 'a template reading two fields is never taken over');

	}//end testOnlyTouchedFieldsAreTakenOver()

	/**
	 * A touched field the mapping did not produce is not taken over.
	 *
	 * @return void
	 */
	public function testTouchedFieldMissingFromTheMappedDataKeepsTheStoredValue(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['title' => 'Oud'],
			body: ['omschrijving' => 'Nieuw'],
			englishData: [],
			mappingConfig: self::MAPPING
		);

		$this->assertSame('Oud', $merged['title']);

	}//end testTouchedFieldMissingFromTheMappedDataKeepsTheStoredValue()

	/**
	 * Identity fields go, and an integer identifier becomes a string.
	 *
	 * @return void
	 */
	public function testIdentityFieldsAreDroppedAndTheIdentifierIsAString(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['@self' => ['id' => 'x'], 'id' => 'x', 'organisation' => 'o', 'identifier' => 123],
			body: [],
			englishData: [],
			mappingConfig: self::MAPPING
		);

		$this->assertSame(['identifier' => '123'], $merged);

	}//end testIdentityFieldsAreDroppedAndTheIdentifierIsAString()

	/**
	 * Stored arrays come back as arrays, except a field the schema stores as a JSON string.
	 *
	 * @return void
	 */
	public function testStoredArraysComeBackExceptJsonStringFields(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: [
				'productsOrServices' => ['https://p/1'],
				'relatedCaseTypes'   => [['caseType' => 'a']],
				'tags'               => ['x', 'y'],
			],
			body: ['productenOfDiensten' => ['https://p/2']],
			englishData: ['productsOrServices' => json_encode(['https://p/2'])],
			mappingConfig: self::MAPPING
		);

		$this->assertSame(['https://p/2'], $merged['productsOrServices'], 'an array property is written as an array');
		$this->assertSame(json_encode([['caseType' => 'a']]), $merged['relatedCaseTypes'], 'a JSON-string property stays a string');
		$this->assertSame(['x', 'y'], $merged['tags']);

	}//end testStoredArraysComeBackExceptJsonStringFields()

	/**
	 * A zaak PATCH keeps the case schema's JSON-encoded string properties strings, mapped or not.
	 *
	 * OpenRegister reads case.relatedCases back decoded; written back as an array it refused every
	 * PATCH of a zaak with a related zaak ("relatedCases should be type string or null").
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function testAZaakPatchKeepsTheCaseSchemasJsonStringsStrings(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: [
				'title'        => 'Oud',
				'relatedCases' => [['caseId' => 'b', 'aardRelatie' => 'vervolg']],
				'tags'         => ['x'],
			],
			body: ['omschrijving' => 'Nieuw'],
			englishData: ['title' => 'Nieuw'],
			mappingConfig: ['zgwResource' => 'zaak', 'reverseMapping' => ['title' => '{{ omschrijving }}']]
		);

		$this->assertSame(expected: 'Nieuw', actual: $merged['title']);
		$this->assertSame(expected: json_encode([['caseId' => 'b', 'aardRelatie' => 'vervolg']]), actual: $merged['relatedCases']);
		$this->assertSame(expected: ['x'], actual: $merged['tags'], message: 'a real array property still comes back as an array');
	}//end testAZaakPatchKeepsTheCaseSchemasJsonStringsStrings()

	/**
	 * A zaakobject PATCH leaves the caseObject lenses out of the save.
	 *
	 * The stored read carries objectTitle/objectStatus (computed through objectUrl) and
	 * OpenRegister refuses any write naming a lens key: "Cannot write lens properties".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function testAZaakobjectPatchDropsTheLensKeys(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: [
				'case'         => 'c-1',
				'objectUrl'    => 'https://example.org/objects/1',
				'description'  => 'Oud',
				'objectTitle'  => 'Pand 1',
				'objectStatus' => 'actief',
			],
			body: ['relatieomschrijving' => 'Nieuw'],
			englishData: ['description' => 'Nieuw'],
			mappingConfig: ['zgwResource' => 'zaakobject', 'reverseMapping' => ['description' => '{{ relatieomschrijving }}']]
		);

		$this->assertSame(expected: 'Nieuw', actual: $merged['description']);
		$this->assertSame(expected: 'https://example.org/objects/1', actual: $merged['objectUrl']);
		$this->assertArrayNotHasKey(key: 'objectTitle', array: $merged);
		$this->assertArrayNotHasKey(key: 'objectStatus', array: $merged);
	}//end testAZaakobjectPatchDropsTheLensKeys()

	/**
	 * A resource whose schema has no lenses keeps a same-named stored field.
	 *
	 * @return void
	 */
	public function testAResourceWithoutLensesKeepsItsFields(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['title' => 'Oud', 'objectTitle' => 'blijft'],
			body: [],
			englishData: [],
			mappingConfig: ['zgwResource' => 'zaak', 'reverseMapping' => []]
		);

		$this->assertSame(expected: 'blijft', actual: $merged['objectTitle']);
	}//end testAResourceWithoutLensesKeepsItsFields()

	/**
	 * A stored array patched with a value that is not JSON keeps the patched value.
	 *
	 * @return void
	 */
	public function testPatchedNonJsonValueIsKept(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['title' => ['was', 'an', 'array']],
			body: ['omschrijving' => 'Nieuw'],
			englishData: ['title' => 'Nieuw'],
			mappingConfig: self::MAPPING
		);

		$this->assertSame('Nieuw', $merged['title']);

	}//end testPatchedNonJsonValueIsKept()

	/**
	 * A stored array patched with a value that is no string (an array, a number) keeps that value as it is.
	 *
	 * @return void
	 */
	public function testPatchedNonStringValueIsKeptAsItIs(): void {
		$merged = (new ZgwPatchMerger())->merge(
			existingData: ['productsOrServices' => ['https://p/1'], 'title' => ['was', 'an', 'array']],
			body: ['productenOfDiensten' => ['https://p/2'], 'omschrijving' => 7],
			englishData: ['productsOrServices' => ['https://p/2', 'https://p/3'], 'title' => 7],
			mappingConfig: self::MAPPING
		);

		$this->assertSame(expected: ['productsOrServices' => ['https://p/2', 'https://p/3'], 'title' => 7], actual: $merged);

	}//end testPatchedNonStringValueIsKeptAsItIs()
}//end class
