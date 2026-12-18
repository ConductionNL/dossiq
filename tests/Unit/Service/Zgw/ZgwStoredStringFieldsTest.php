<?php

/**
 * A mapped ZGW resource knows which stored fields its schema keeps as JSON strings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwStoredStringFields;
use PHPUnit\Framework\TestCase;

/**
 * The resource, through its schema setting and slug, to JsonEncodedStringProperties.
 */
class ZgwStoredStringFieldsTest extends TestCase {

	/**
	 * A zaak names the case schema's JSON-encoded string properties.
	 *
	 * @return void
	 */
	public function testAZaakNamesTheCaseSchemasJsonStrings(): void {
		$fields = (new ZgwStoredStringFields())->fieldsOf(mappingConfig: ['zgwResource' => 'zaak']);

		$this->assertContains(needle: 'relatedCases', haystack: $fields);
		$this->assertContains(needle: 'activity', haystack: $fields);
	}//end testAZaakNamesTheCaseSchemasJsonStrings()

	/**
	 * Each resource reads the JSON strings of its own schema.
	 *
	 * @return void
	 */
	public function testEachResourceReadsItsOwnSchema(): void {
		$this->assertSame(expected: ['referenceProcess', 'relatedCaseTypes'], actual: (new ZgwStoredStringFields())->fieldsOf(
			mappingConfig: ['zgwResource' => 'caseType']
		));
		$this->assertSame(expected: ['filters'], actual: (new ZgwStoredStringFields())->fieldsOf(mappingConfig: ['zgwResource' => 'kanaal']));
	}//end testEachResourceReadsItsOwnSchema()

	/**
	 * A zaakobject names the caseObject lenses; a resource without lenses names none.
	 *
	 * @return void
	 */
	public function testAZaakobjectNamesTheCaseObjectLenses(): void {
		$this->assertSame(expected: ['objectStatus', 'objectTitle'], actual: (new ZgwStoredStringFields())->lensesOf(
			mappingConfig: ['zgwResource' => 'zaakobject']
		));
		$this->assertSame(expected: [], actual: (new ZgwStoredStringFields())->lensesOf(mappingConfig: ['zgwResource' => 'zaak']));
		$this->assertSame(expected: [], actual: (new ZgwStoredStringFields())->lensesOf(mappingConfig: []));
	}//end testAZaakobjectNamesTheCaseObjectLenses()

	/**
	 * A resource without JSON strings, or without a schema, has none.
	 *
	 * @return void
	 */
	public function testAResourceWithoutJsonStringsOrWithoutASchemaHasNone(): void {
		$this->assertSame(expected: [], actual: (new ZgwStoredStringFields())->fieldsOf(mappingConfig: ['zgwResource' => 'status']));
		$this->assertSame(expected: [], actual: (new ZgwStoredStringFields())->fieldsOf(mappingConfig: ['zgwResource' => 'applicatie']));
		$this->assertSame(expected: [], actual: (new ZgwStoredStringFields())->fieldsOf(mappingConfig: []));
	}//end testAResourceWithoutJsonStringsOrWithoutASchemaHasNone()
}//end class
