<?php

/**
 * The decision schema declares the Woo fields its writers send, so a published
 * decision keeps its publication id and status when it is read back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#scenario-a-publication-id-survives-a-read
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use PHPUnit\Framework\TestCase;

class DecisionSchemaWooFieldsTest extends TestCase {

	/**
	 * A decision that was just published keeps its publication id and status
	 * when it is read back through the store.
	 *
	 * @return void
	 */
	public function testAPublicationIdSurvivesARead(): void {
		$written = [
			'title' => 'Besluit',
			'wooPublication' => [
				'publicationId' => 'pub-42',
				'publicationUrl' => 'https://example.org/publicaties/pub-42',
				'status' => 'published',
			],
		];

		$read = ShippedRegisterSchema::asStored(row: $written, slug: 'decision');

		$this->assertSame(expected: 'pub-42', actual: $read['wooPublication']['publicationId']);
		$this->assertSame(expected: 'published', actual: $read['wooPublication']['status']);
	}//end testAPublicationIdSurvivesARead()

	/**
	 * The decision schema declares every Woo field the writers send.
	 *
	 * @return void
	 */
	public function testTheDecisionSchemaDeclaresTheWooFieldsItsWritersSend(): void {
		$declared = ShippedRegisterSchema::declaredPropertyNames(slug: 'decision');

		foreach (['wooPublication', 'wooSummary', 'weigeringsgronden', 'assessmentCount', 'decidedBy'] as $field) {
			$this->assertContains(needle: $field, haystack: $declared, message: $field . ' is not declared on the decision schema');
		}

		$publication = ShippedRegisterSchema::schema(slug: 'decision')['properties']['wooPublication']['properties'];
		$this->assertArrayHasKey(key: 'publicationId', array: $publication);
		$this->assertContains(needle: 'published', haystack: $publication['status']['enum']);
	}//end testTheDecisionSchemaDeclaresTheWooFieldsItsWritersSend()
}//end DecisionSchemaWooFieldsTest
