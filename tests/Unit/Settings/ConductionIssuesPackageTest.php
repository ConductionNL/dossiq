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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped JSON, so a renamed status or field breaks here and not on the demo.
 */
#[CoversNothing]
class ConductionIssuesPackageTest extends TestCase {

	/**
	 * Id of the Issue case type.
	 */
	private const ISSUE = '0be24be1-2157-58fb-9e70-3757dbe32f61';

	/**
	 * The statuses of one case type, in file order.
	 *
	 * @param array<string, mixed> $doc      The decoded case-type.json.
	 * @param string               $caseType The case type id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function statusesOf(array $doc, string $caseType): array {
		return array_values(array: array_filter(array: $doc['statusTypes'], callback: static fn (array $s): bool => $s['caseType'] === $caseType));
	}//end statusesOf()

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
		$doc      = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$statuses = $this->statusesOf(doc: $doc, caseType: self::ISSUE);
		$names    = array_map(callback: static fn (array $s): string => $s['name']['nl'], array: $statuses);
		$this->assertSame(expected: ['Nieuw', 'Refinement', 'Opgepakt', 'In behandeling', 'In review', 'Te deployen', 'Opgelost', 'Gesloten'], actual: $names);

		$final = array_filter(array: $statuses, callback: static fn (array $s): bool => $s['isFinal']);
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

	/**
	 * Scenario: the Jira issue types with a workflow of their own are case types, each with its own flow (REQ-CTP-ISSUE-05).
	 *
	 * @return void
	 */
	public function testJiraWorkflowCaseTypes(): void {
		$doc      = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$expected = [
			'conduction-issue'           => ['Nieuw', 'Refinement', 'Opgepakt', 'In behandeling', 'In review', 'Te deployen', 'Opgelost', 'Gesloten'],
			'conduction-epic'            => ['Nieuw', 'In behandeling', 'Gesloten'],
			'conduction-beheermelding'   => ['Nieuw', 'In behandeling', 'In review', 'Te deployen', 'Wacht op klant', 'Opgelost', 'Gesloten'],
			'conduction-partnerbesluit'  => ['Concept', 'Besluit', 'Goedgekeurd', 'Afgewezen', 'Gesloten'],
			'conduction-iso-registratie' => ['Nieuw', 'In behandeling', 'Gesloten'],
		];
		$this->assertSame(expected: array_keys(array: $expected), actual: array_column(array: $doc['caseType'], column_key: 'identifier'));

		$ids = [];
		foreach (['caseType', 'propertyDefinitions', 'statusTypes', 'roleTypes', 'resultTypes'] as $key) {
			$ids = array_merge($ids, array_column(array: $doc[$key], column_key: 'id'));
		}

		$this->assertSame(expected: count(value: $ids), actual: count(value: array_unique(array: $ids)), message: 'ids are unique across the package');

		foreach ($doc['caseType'] as $caseType) {
			$statuses = $this->statusesOf(doc: $doc, caseType: $caseType['id']);
			$names    = array_map(callback: static fn (array $s): string => $s['name']['nl'], array: $statuses);
			$this->assertSame(expected: $expected[$caseType['identifier']], actual: $names, message: $caseType['identifier']);
			$this->assertCount(expectedCount: 1, haystack: array_filter(array: $statuses, callback: static fn (array $s): bool => $s['isFinal']), message: $caseType['identifier']);

			$statusIds = array_column(array: $statuses, column_key: 'id');
			$this->assertContains(needle: $caseType['initialStatus'], haystack: $statusIds);

			$flow = $this->read(relative: 'packages/conduction-issues/flows/'.$caseType['identifier'].'.json');
			$this->assertSame(expected: $caseType['workflowDefinition'], actual: $flow['id']);
			$this->assertSame(expected: $caseType['id'], actual: $flow['caseType']);
			foreach (json_decode(json: $flow['transitions'], associative: true) as $transition) {
				$this->assertContains(needle: $transition['fromStatus'], haystack: $statusIds, message: $caseType['identifier'].' wildcard or foreign source');
				$this->assertContains(needle: $transition['toStatus'], haystack: $statusIds);
			}

			$fields = array_column(array: array_filter(array: $doc['propertyDefinitions'], callback: static fn (array $p): bool => $p['caseType'] === $caseType['id']), column_key: 'name');
			$this->assertContains(needle: 'externeSleutel', haystack: $fields, message: $caseType['identifier']);
			$this->assertSame(expected: count(value: $fields), actual: count(value: array_unique(array: $fields)), message: $caseType['identifier']);
			$this->assertNotEmpty(actual: array_filter(array: $doc['resultTypes'], callback: static fn (array $r): bool => $r['caseType'] === $caseType['id']));
		}

		$issueFields = array_column(array: array_filter(array: $doc['propertyDefinitions'], callback: static fn (array $p): bool => $p['caseType'] === self::ISSUE), column_key: 'name');
		foreach (['acceptatiecriteria', 'schatting', 'tshirt'] as $field) {
			$this->assertContains(needle: $field, haystack: $issueFields);
		}
	}//end testJiraWorkflowCaseTypes()

	/**
	 * The transitions of one shipped flow as "From > To" => the Dutch label.
	 *
	 * @param string $identifier The case type identifier, also the flow file name.
	 *
	 * @return array<string, string> The transitions keyed by their two status names.
	 */
	private function transitionsOf(string $identifier): array {
		$doc    = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$names  = array_column(array: $doc['statusTypes'], column_key: 'name', index_key: 'id');
		$flow   = $this->read(relative: 'packages/conduction-issues/flows/'.$identifier.'.json');
		$result = [];
		foreach (json_decode(json: $flow['transitions'], associative: true) as $transition) {
			$result[$names[$transition['fromStatus']]['nl'].' > '.$names[$transition['toStatus']]['nl']] = $transition['label']['nl'];
		}

		return $result;
	}//end transitionsOf()

	/**
	 * Scenario: an issue follows the Jira-like flow.
	 *
	 * @return void
	 */
	public function testAnApprovedReviewResolvesAndAResolvedIssueClosesOrReopens(): void {
		$flow = $this->transitionsOf(identifier: 'conduction-issue');

		$this->assertSame(expected: 'Goedkeuren', actual: $flow['In review > Opgelost']);
		$this->assertArrayHasKey(key: 'Opgelost > Gesloten', array: $flow);
		$this->assertArrayHasKey(key: 'Opgelost > In behandeling', array: $flow);
	}//end testAnApprovedReviewResolvesAndAResolvedIssueClosesOrReopens()

	/**
	 * Scenario: a refined issue and a fix waiting for deployment.
	 *
	 * @return void
	 */
	public function testARefinedIssueAndAFixWaitingForDeployment(): void {
		$flow = $this->transitionsOf(identifier: 'conduction-issue');

		$edges = [
			'Nieuw > Refinement',
			'Refinement > Opgepakt',
			'Refinement > In behandeling',
			'Refinement > Gesloten',
			'In review > Te deployen',
			'Te deployen > Opgelost',
			'Te deployen > In behandeling',
		];
		foreach ($edges as $edge) {
			$this->assertArrayHasKey(key: $edge, array: $flow);
		}
	}//end testARefinedIssueAndAFixWaitingForDeployment()

	/**
	 * Scenario: a service request waits on the client.
	 *
	 * @return void
	 */
	public function testAServiceRequestWaitsOnTheClientAndTheClientApproves(): void {
		$flow = $this->transitionsOf(identifier: 'conduction-beheermelding');

		$this->assertSame(expected: 'Naar klant', actual: $flow['Te deployen > Wacht op klant']);
		$this->assertSame(expected: 'Klant akkoord', actual: $flow['Wacht op klant > Opgelost']);
	}//end testAServiceRequestWaitsOnTheClientAndTheClientApproves()

	/**
	 * Scenario: a partner decision is recorded.
	 *
	 * @return void
	 */
	public function testARejectedPartnerDecisionIsAfgewezenAndClosesAsGesloten(): void {
		$flow = $this->transitionsOf(identifier: 'conduction-partnerbesluit');

		$this->assertArrayHasKey(key: 'Besluit > Afgewezen', array: $flow);
		$this->assertSame(expected: 'Sluiten', actual: $flow['Afgewezen > Gesloten']);
	}//end testARejectedPartnerDecisionIsAfgewezenAndClosesAsGesloten()
}//end class
