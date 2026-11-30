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

	public function testAZaakNamesTheCaseSchemasJsonStrings(): void {
		$fields = ZgwStoredStringFields::of(mappingConfig: ['zgwResource' => 'zaak']);

		$this->assertContains('relatedCases', $fields);
		$this->assertContains('activity', $fields);
	}//end testAZaakNamesTheCaseSchemasJsonStrings()

	public function testEachResourceReadsItsOwnSchema(): void {
		$this->assertSame(['referenceProcess', 'relatedCaseTypes'], ZgwStoredStringFields::of(mappingConfig: ['zgwResource' => 'caseType']));
		$this->assertSame(['filters'], ZgwStoredStringFields::of(mappingConfig: ['zgwResource' => 'kanaal']));
	}//end testEachResourceReadsItsOwnSchema()

	public function testAResourceWithoutJsonStringsOrWithoutASchemaHasNone(): void {
		$this->assertSame([], ZgwStoredStringFields::of(mappingConfig: ['zgwResource' => 'status']));
		$this->assertSame([], ZgwStoredStringFields::of(mappingConfig: ['zgwResource' => 'applicatie']));
		$this->assertSame([], ZgwStoredStringFields::of(mappingConfig: []));
	}//end testAResourceWithoutJsonStringsOrWithoutASchemaHasNone()
}//end class
