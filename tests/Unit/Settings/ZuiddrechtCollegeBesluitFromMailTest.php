<?php
/**
 * Example data for the Zuiddrecht movie: Lars de Koning makes a College-besluit case from the alderman's mail.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Lars may make a case, and the two required questions of College-besluit are answerable in one click each.
 */
class ZuiddrechtCollegeBesluitFromMailTest extends TestCase {

	private const FOLDER = __DIR__.'/../../../lib/Settings';

	/**
	 * Lars de Koning is in dossiq-medewerkers, the group that may make a case.
	 *
	 * @return void
	 */
	public function testLarsMayMakeACase(): void {
		$set    = json_decode((string)file_get_contents(self::FOLDER.'/example-sets/zuiddrecht.json'), true);
		$groups = array_column($set['groups'], null, 'group');
		$this->assertContains(needle: 'lars', haystack: $groups['dossiq-medewerkers']['members']);
	}//end testLarsMayMakeACase()

	/**
	 * Each change is optional and finds exactly one question the besluitvorming package ships on College-besluit.
	 *
	 * @return void
	 */
	public function testTheChangesFindThePackagesQuestions(): void {
		$fragment = json_decode((string)file_get_contents(self::FOLDER.'/example-sets/zuiddrecht.d/72-college-besluit-from-mail.json'), true);
		$package  = json_decode((string)file_get_contents(self::FOLDER.'/packages/besluitvorming/case-type.json'), true);
		$changes  = array_column($fragment['changes'], null, 'key');
		$this->assertCount(expectedCount: 2, haystack: $changes);

		foreach ($changes as $key => $change) {
			$this->assertTrue(condition: $change['optional'], message: $key);
			$this->assertSame(expected: 'propertyDefinition', actual: $change['schema'], message: $key);
			$found = array_filter(
				$package['propertyDefinitions'],
				static fn (array $row): bool => $row['name'] === $change['where']['name'] && $row['caseType'] === $change['where']['caseType']
			);
			$this->assertCount(expectedCount: 1, haystack: $found, message: $key);
		}

		$body = $changes['college-besluit-vergadergremium-college']['set'];
		$this->assertContains(needle: $body['defaultValue'], haystack: $body['enumValues']);
		$holder = $changes['college-besluit-portefeuillehouder-college']['set'];
		$this->assertSame(expected: ['Karin Verbeek'], actual: $holder['enumValues']);
		$this->assertSame(expected: $holder['enumValues'], actual: array_keys($holder['enumLabels']));
	}//end testTheChangesFindThePackagesQuestions()
}//end class
