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
use PHPUnit\Framework\TestCase;

/**
 * The facts a resident reads on their case come from the definitions that say so.
 */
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
}//end class
