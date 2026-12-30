<?php

/**
 * CasePortalFacts tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-shows-the-resident-the-properties-its-case-type-names-req-portal-036
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CasePortalFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The facts a resident reads on their case come from the definitions that say so.
 */
#[CoversClass(\OCA\Dossiq\Portal\CasePortalFacts::class)]
class CasePortalFactsTest extends TestCase {

	/**
	 * Version 2 of woo-verzoek, as register.d ships it (titles per language, order).
	 */
	private const DEFINITIONS = [
		['name' => 'periodeTot', 'title' => ['nl' => 'Periode tot', 'en' => 'Period to'], 'order' => 7, 'propertyType' => 'date', 'portalVisible' => true],
		['name' => 'onderwerp', 'title' => ['nl' => 'Onderwerp', 'en' => 'Subject'], 'order' => 1, 'propertyType' => 'string', 'portalVisible' => true],
		['name' => 'verzoekerEmail', 'title' => ['nl' => 'E-mail verzoeker'], 'order' => 3, 'propertyType' => 'email'],
		['name' => 'periodeVan', 'title' => ['nl' => 'Periode van', 'en' => 'Period from'], 'order' => 6, 'propertyType' => 'date', 'portalVisible' => true],
		['name' => 'gewensteVorm', 'definition' => 'Gewenste vorm van verstrekking', 'order' => 5, 'propertyType' => 'enum', 'enumLabels' => ['digitaal' => 'Digitaal'], 'portalVisible' => true],
	];

	/**
	 * Esther van Dam's request MVZ-2026-1187.
	 */
	private const PROPERTIES = [
		['propertyDefinition' => 'd1', 'name' => 'onderwerp', 'value' => "Adviezen en nota's over het wetsvoorstel digitale toegang (Wdto)"],
		['propertyDefinition' => 'd2', 'name' => 'verzoekerEmail', 'value' => 'esther@example.org'],
		['propertyDefinition' => 'd3', 'name' => 'periodeVan', 'value' => '2025-01-01'],
		['propertyDefinition' => 'd4', 'name' => 'periodeTot', 'value' => '2026-11-01'],
	];

	/**
	 * Only the definitions marked portalVisible count, in their order, under their titles.
	 *
	 * @return void
	 */
	public function testTheMarkedPropertiesReadInTheDefinitionsOrder(): void {
		$facts = (new CasePortalFacts())->factsOf(properties: self::PROPERTIES, definitions: self::DEFINITIONS);

		$this->assertSame(
			expected: [
				['label' => 'Onderwerp', 'value' => "Adviezen en nota's over het wetsvoorstel digitale toegang (Wdto)", 'render' => 'text', 'labels' => ['en' => 'Subject']],
				['label' => 'Periode van', 'value' => '2025-01-01', 'render' => 'date', 'labels' => ['en' => 'Period from']],
				['label' => 'Periode tot', 'value' => '2026-11-01', 'render' => 'date', 'labels' => ['en' => 'Period to']],
			],
			actual: $facts
		);
	}//end testTheMarkedPropertiesReadInTheDefinitionsOrder()

	/**
	 * An enum value reads in its label, under the definition when there is no title.
	 *
	 * @return void
	 */
	public function testAnEnumReadsItsLabel(): void {
		$facts = (new CasePortalFacts())->factsOf(
			properties: [['name' => 'gewensteVorm', 'value' => 'digitaal']],
			definitions: self::DEFINITIONS
		);

		$this->assertSame(expected: [['label' => 'Gewenste vorm van verstrekking', 'value' => 'Digitaal', 'render' => 'text']], actual: $facts);
	}//end testAnEnumReadsItsLabel()

	/**
	 * An empty, missing or structured value gives no fact; nothing marked gives none.
	 *
	 * @return void
	 */
	public function testNothingToShowGivesNoFacts(): void {
		$builder = new CasePortalFacts();
		$this->assertSame(
			expected: [],
			actual: $builder->factsOf(
				properties: [['name' => 'onderwerp', 'value' => '  '], ['name' => 'periodeVan', 'value' => ['2025']], 'kapot'],
				definitions: self::DEFINITIONS
			)
		);
		$this->assertSame(expected: [], actual: $builder->factsOf(properties: self::PROPERTIES, definitions: [['name' => 'onderwerp']]));
	}//end testNothingToShowGivesNoFacts()

	/**
	 * A title in another language only, no title or definition, a yes/no value and a number read as the portal shows them.
	 *
	 * @return void
	 */
	public function testLabelsFallBackAndValuesReadAsText(): void {
		$facts = (new CasePortalFacts())->factsOf(
			properties: [
				['name' => 'aantalPaginas', 'value' => 42],
				['name' => 'spoed', 'value' => true],
				['name' => 'kenmerk', 'value' => 'MVZ-2026-1187'],
			],
			definitions: [
				['name' => 'aantalPaginas', 'title' => ['en' => 'Pages'], 'order' => 1, 'propertyType' => 'integer', 'portalVisible' => true],
				['name' => 'spoed', 'title' => ['nl' => 'Spoed'], 'order' => 2, 'propertyType' => 'boolean', 'portalVisible' => true],
				['name' => 'kenmerk', 'order' => 3, 'portalVisible' => true],
			]
		);

		$this->assertSame(
			expected: [
				['label' => 'Pages', 'value' => '42', 'render' => 'number', 'labels' => ['en' => 'Pages']],
				['label' => 'Spoed', 'value' => 'true', 'render' => 'text'],
				['label' => 'kenmerk', 'value' => 'MVZ-2026-1187', 'render' => 'text'],
			],
			actual: $facts
		);
	}//end testLabelsFallBackAndValuesReadAsText()

	/**
	 * A label reads trimmed, whichever of title, definition or name it comes from.
	 *
	 * @return void
	 */
	public function testALabelReadsTrimmed(): void {
		$facts = (new CasePortalFacts())->factsOf(
			properties: [
				['name' => 'onderwerp', 'value' => 'a'],
				['name' => 'kenmerk', 'value' => 'b'],
			],
			definitions: [
				['name' => 'onderwerp', 'title' => ['nl' => '  Onderwerp  '], 'order' => 1, 'portalVisible' => true],
				['name' => 'kenmerk', 'definition' => ' Het kenmerk ', 'order' => 2, 'portalVisible' => true],
			]
		);

		$this->assertSame(expected: ['Onderwerp', 'Het kenmerk'], actual: array_column($facts, 'label'));
	}//end testALabelReadsTrimmed()

	/**
	 * A case carries at most MAX facts, the first ones in the definitions' order.
	 *
	 * @return void
	 */
	public function testACaseCarriesAtMostTheMaximumFacts(): void {
		$definitions = [];
		$properties  = [];
		for ($i = 1; $i <= (CasePortalFacts::MAX + 3); $i++) {
			$definitions[] = ['name' => 'veld'.$i, 'title' => ['nl' => 'Veld '.$i], 'order' => $i, 'portalVisible' => true];
			$properties[]  = ['name' => 'veld'.$i, 'value' => 'waarde '.$i];
		}

		$facts = (new CasePortalFacts())->factsOf(properties: $properties, definitions: array_reverse($definitions));

		$this->assertCount(expectedCount: CasePortalFacts::MAX, haystack: $facts);
		$this->assertSame(expected: 'Veld 1', actual: $facts[0]['label']);
		$this->assertSame(expected: 'Veld '.CasePortalFacts::MAX, actual: $facts[(CasePortalFacts::MAX - 1)]['label']);
	}//end testACaseCarriesAtMostTheMaximumFacts()
}//end class
