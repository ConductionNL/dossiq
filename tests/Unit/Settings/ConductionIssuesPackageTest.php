<?php

/**
 * The conduction-issues package and the conduction example set are consistent.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec openspec/specs/case-type-packages/spec.md
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped JSON, so a renamed status or field breaks here and not on the demo.
 *
 * @coversNothing
 */
class ConductionIssuesPackageTest extends TestCase {

	/**
	 * Decode a shipped file.
	 *
	 * @param string $relative Path under lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $relative): array {
		$data = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/'.$relative), associative: true);
		$this->assertIsArray(actual: $data, message: $relative.' must parse');

		return $data;
	}//end read()

	/**
	 * Scenario: the eight statuses, one final, and every transition joins two of them.
	 *
	 * @return void
	 */
	public function testStatusesAndTransitions(): void {
		$doc   = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$names = array_map(callback: static fn (array $s): string => $s['name']['nl'], array: $doc['statusTypes']);
		$this->assertSame(expected: ['Nieuw', 'Refinement', 'Opgepakt', 'In behandeling', 'In review', 'Te deployen', 'Opgelost', 'Gesloten'], actual: $names);

		$final = array_filter(array: $doc['statusTypes'], callback: static fn (array $s): bool => $s['isFinal']);
		$this->assertCount(expectedCount: 1, haystack: $final);

		$flow = $this->read(relative: 'packages/conduction-issues/flows/conduction-issue.json');
		$ids  = array_column(array: $doc['statusTypes'], column_key: 'id');
		foreach (json_decode(json: $flow['transitions'], associative: true) as $transition) {
			$this->assertContains(needle: $transition['fromStatus'], haystack: $ids);
			$this->assertContains(needle: $transition['toStatus'], haystack: $ids);
		}
	}//end testStatusesAndTransitions()

	/**
	 * Scenario: the package declares the fields an issue-tracker sync fills (REQ-CTP-ISSUE-02).
	 *
	 * @return void
	 */
	public function testDeclaresIssueTrackerFields(): void {
		$definitions = $this->read(relative: 'packages/conduction-issues/case-type.json')['propertyDefinitions'];
		$byName      = array_column(array: $definitions, column_key: 'propertyType', index_key: 'name');

		$expected = [
			'repository'    => 'string',
			'issueNummer'   => 'integer',
			'issueUrl'      => 'string',
			'trackerStatus' => 'enum',
			'labels'        => 'array',
			'toegewezen'    => 'array',
			'mijlpaal'      => 'string',
		];
		foreach ($expected as $name => $type) {
			$this->assertSame(expected: $type, actual: $byName[$name] ?? null, message: $name);
		}

		$ids = array_column(array: $definitions, column_key: 'id');
		$this->assertSame(expected: count(value: $ids), actual: count(value: array_unique(array: $ids)));
	}//end testDeclaresIssueTrackerFields()

	/**
	 * Scenario: the package declares the fields publishing a case as a new issue uses (REQ-CTP-ISSUE-03).
	 *
	 * @return void
	 */
	public function testDeclaresPublishFields(): void {
		$definitions = $this->read(relative: 'packages/conduction-issues/case-type.json')['propertyDefinitions'];
		$byName      = array_column(array: $definitions, column_key: null, index_key: 'name');

		$expected = [
			'publishTarget'         => 'string',
			'publicatieStatus'      => 'enum',
			'publicatieVoorstel'    => 'json',
			'publicatieGoedgekeurd' => 'boolean',
		];
		foreach ($expected as $name => $type) {
			$this->assertSame(expected: $type, actual: ($byName[$name]['propertyType'] ?? null), message: $name);
		}

		$this->assertSame(expected: ['nog-niet', 'klaar', 'review-nodig', 'gepubliceerd'], actual: $byName['publicatieStatus']['enumValues']);
	}//end testDeclaresPublishFields()

	/**
	 * Scenario: every field the example set writes is declared by the package.
	 *
	 * @return void
	 */
	public function testExampleSetUsesDeclaredFields(): void {
		$fields = array_column(array: $this->read(relative: 'packages/conduction-issues/case-type.json')['propertyDefinitions'], column_key: 'name');
		$this->assertContains(needle: 'externeSleutel', haystack: $fields);

		$set   = $this->read(relative: 'example-sets/conduction.json');
		$cases = array_filter(array: $set['objects'], callback: static fn (array $o): bool => $o['schema'] === 'case');
		$this->assertCount(expectedCount: 12, haystack: $cases);

		$assigned = 0;
		foreach ($cases as $case) {
			foreach ($case['data']['properties'] as $property) {
				$this->assertContains(needle: $property['name'], haystack: $fields);
			}

			$assigned += (($case['data']['assignee'] ?? '') === 'noor') ? 1 : 0;
		}

		$this->assertGreaterThan(expected: 0, actual: $assigned);
	}//end testExampleSetUsesDeclaredFields()
}//end class
