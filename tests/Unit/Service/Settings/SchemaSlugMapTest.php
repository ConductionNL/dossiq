<?php

/**
 * Unit tests for the schema slug map loader.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Money\MoneyConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The tables SchemaSlugMap reads from schema-slug-map.json.
 */
#[CoversClass(SchemaSlugMap::class)]
class SchemaSlugMapTest extends TestCase {
	/**
	 * The slug map holds every slug once, each with a non-empty config key.
	 *
	 * @return void
	 */
	public function testSlugMapIsAStringToStringTable(): void {
		$map = SchemaSlugMap::slugToConfigKey();

		$this->assertGreaterThan(100, count($map));
		foreach ($map as $slug => $configKey) {
			$this->assertIsString($slug);
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $configKey, $slug);
		}
		$this->assertSame('case_schema', $map['case']);
		$this->assertSame('catalogus_schema', $map['zgwCatalogus']);
		$this->assertArrayNotHasKey('catalog', $map);
	}//end testSlugMapIsAStringToStringTable()

	/**
	 * The money schemas keep the config keys MoneyConfigKeys names, which the JSON spells out.
	 *
	 * @return void
	 */
	public function testMoneySlugsUseTheMoneyConfigKeys(): void {
		$map = SchemaSlugMap::slugToConfigKey();

		$this->assertSame(MoneyConfigKeys::NOTICE_OF_DEFAULT_SCHEMA, $map['noticeOfDefault']);
		$this->assertSame(MoneyConfigKeys::ACCRUING_AMOUNT_SCHEMA, $map['penaltyPaymentCalculation']);
		$this->assertSame(MoneyConfigKeys::PAYOUT_SCHEMA, $map['dwangsomUitbetaling']);
	}//end testMoneySlugsUseTheMoneyConfigKeys()

	/**
	 * The workflow template slug the alias mirrors is a mapped slug.
	 *
	 * @return void
	 */
	public function testWorkflowTemplateSlugIsMapped(): void {
		$this->assertSame('workflow_template_schema', SchemaSlugMap::slugToConfigKey()[SchemaSlugMap::WORKFLOW_TEMPLATE_SLUG]);
	}//end testWorkflowTemplateSlugIsMapped()

	/**
	 * The annotation keys are distinct x-openregister block names, in a list.
	 *
	 * @return void
	 */
	public function testAnnotationKeysAreDistinctBlockNames(): void {
		$keys = SchemaSlugMap::schemaAnnotationKeys();

		$this->assertTrue(array_is_list($keys));
		$this->assertSame($keys, array_values(array_unique($keys)));
		foreach ($keys as $key) {
			$this->assertStringStartsWith('x-openregister-', $key);
		}
		$this->assertContains('x-openregister-hierarchy', $keys);
		$this->assertContains('x-openregister-lifecycle', $keys);
	}//end testAnnotationKeysAreDistinctBlockNames()
}//end class
