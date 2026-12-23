<?php

/**
 * The Woo publication field names are fields the register declares.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Publication;

use OCA\Dossiq\Service\Publication\PublishedCaseFields;
use PHPUnit\Framework\TestCase;

/**
 * A field name here that the schema does not declare is written to nothing:
 * OpenRegister drops it, and the publication state never shows on the case.
 */
class PublishedCaseFieldsTest extends TestCase {

	/**
	 * The properties each schema declares, over the register and its fragments.
	 *
	 * @return array<string, list<string>>
	 */
	private static function declared(): array {
		$root  = dirname(__DIR__, 4) . '/lib/Settings';
		$files = array_merge([$root . '/dossiq_register.json'], (glob($root . '/register.d/*.json') ?: []));
		$props = [];
		foreach ($files as $file) {
			$register = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($register, $file . ' is not JSON');
			foreach ((array)($register['components']['schemas'] ?? []) as $slug => $schema) {
				$props[$slug] = array_merge(($props[$slug] ?? []), array_keys((array)($schema['properties'] ?? [])));
			}
		}

		return $props;
	}//end declared()

	/**
	 * The fields written on the case are case properties.
	 *
	 * @return void
	 */
	public function testTheCaseFieldsAreOnTheCaseSchema(): void {
		$case = self::declared()['case'];
		foreach ([PublishedCaseFields::CASE_STATUS, PublishedCaseFields::CASE_URL, PublishedCaseFields::CASE_WITHHELD_NOTE, PublishedCaseFields::CASE_REQUEST] as $field) {
			$this->assertContains($field, $case, $field . ' is a case property');
		}
	}//end testTheCaseFieldsAreOnTheCaseSchema()

	/**
	 * The fields read from the decision are decision properties.
	 *
	 * @return void
	 */
	public function testTheDecisionFieldsAreOnTheDecisionSchema(): void {
		$decision = self::declared()['decision'];
		foreach ([PublishedCaseFields::DECISION_MARKER, PublishedCaseFields::DECISION_PUBLICATION, PublishedCaseFields::WITHHELD_GROUNDS] as $field) {
			$this->assertContains($field, $decision, $field . ' is a decision property');
		}
	}//end testTheDecisionFieldsAreOnTheDecisionSchema()

	/**
	 * The two refusal reasons can be told apart.
	 *
	 * @return void
	 */
	public function testTheRefusalReasonsDiffer(): void {
		$this->assertNotSame(PublishedCaseFields::NO_DECISION, PublishedCaseFields::SEVERAL_DECISIONS);
	}//end testTheRefusalReasonsDiffer()
}//end class
