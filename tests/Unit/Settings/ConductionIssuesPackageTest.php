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
	 * The issue kinds that are case types of their own, by identifier, with the
	 * uuid5 id integriq names them by.
	 */
	private const KINDS = [
		'conduction-taak'  => 'd38663fc-6869-5748-95ed-b0ba11d79186',
		'conduction-bug'   => '8e7b10a0-a178-599c-a996-dc27f51958d3',
		'conduction-wens'  => '4e67e4da-2c88-5260-8211-4cb03f438648',
		'conduction-vraag' => '3ded704c-3a9b-5a22-b963-0934cf4c404e',
	];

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

		$this->assertGreaterThan(0, actual: $assigned);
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
		foreach (array_keys(array: self::KINDS) as $kind) {
			$expected[$kind] = $expected['conduction-issue'];
		}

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

	/**
	 * The rows of one collection that belong to one case type, without their ids.
	 *
	 * @param array<string, mixed> $doc        The decoded case-type.json.
	 * @param string               $collection The collection key.
	 * @param string               $caseType   The case type id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function shapeOf(array $doc, string $collection, string $caseType): array {
		$rows = array_filter(array: $doc[$collection], callback: static fn (array $r): bool => $r['caseType'] === $caseType);

		return array_values(array: array_map(callback: static function (array $row): array {
			unset($row['id'], $row['caseType']);
			return $row;
		}, array: $rows));
	}//end shapeOf()

	/**
	 * One flow's steps and moves, read by status name rather than id.
	 *
	 * @param array<string, mixed> $doc        The decoded case-type.json.
	 * @param string               $identifier The case type identifier, also the flow file name.
	 *
	 * @return array{steps: list<array<string, mixed>>, transitions: list<array<string, mixed>>}
	 */
	private function flowByNames(array $doc, string $identifier): array {
		$names = array_column(array: $doc['statusTypes'], column_key: 'name', index_key: 'id');
		$flow  = $this->read(relative: 'packages/conduction-issues/flows/'.$identifier.'.json');
		$steps = [];
		foreach (json_decode(json: $flow['steps'], associative: true) as $step) {
			$steps[] = [$names[$step['status']]['nl'], $step['title'], $step['isRequired']];
		}

		$moves = [];
		foreach (json_decode(json: $flow['transitions'], associative: true) as $move) {
			$moves[] = [$names[$move['fromStatus']]['nl'], $names[$move['toStatus']]['nl'], $move['label'], $move['guards'], $move['automaticActions']];
		}

		return ['steps' => $steps, 'transitions' => $moves, 'lifecycleStatus' => $flow['lifecycleStatus'], 'isActive' => $flow['isActive']];
	}//end flowByNames()

	/**
	 * Scenario: each issue kind is a case type with the statuses, results, roles and flow of Issue.
	 *
	 * @return void
	 */
	public function testEachIssueKindRunsLikeIssue(): void {
		$doc   = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$types = array_column(array: $doc['caseType'], column_key: null, index_key: 'identifier');
		$issue = $types['conduction-issue'];

		$issueFields = array_values(array: array_filter(
			array: $this->shapeOf(doc: $doc, collection: 'propertyDefinitions', caseType: self::ISSUE),
			callback: static fn (array $p): bool => $p['name'] !== 'type'
		));

		foreach (self::KINDS as $identifier => $id) {
			$this->assertArrayHasKey(key: $identifier, array: $types);
			$kind = $types[$identifier];
			$this->assertSame(expected: $id, actual: $kind['id'], message: $identifier);

			foreach (['statusTypes', 'roleTypes', 'resultTypes'] as $collection) {
				$this->assertSame(
					expected: $this->shapeOf(doc: $doc, collection: $collection, caseType: self::ISSUE),
					actual: $this->shapeOf(doc: $doc, collection: $collection, caseType: $id),
					message: $identifier.' '.$collection
				);
			}

			$issueFlow = $this->flowByNames(doc: $doc, identifier: 'conduction-issue');
			$kindFlow  = $this->flowByNames(doc: $doc, identifier: $identifier);
			$this->assertSame(expected: $issueFlow['transitions'], actual: $kindFlow['transitions'], message: $identifier);
			unset($issueFlow['transitions'], $kindFlow['transitions']);
			$this->assertSame(expected: $issueFlow, actual: $kindFlow, message: $identifier.' steps');

			$names = array_column(array: $doc['statusTypes'], column_key: 'name', index_key: 'id');
			$this->assertSame(expected: $names[$issue['initialStatus']], actual: $names[$kind['initialStatus']], message: $identifier);
			$this->assertSame(expected: $issue['processingDeadline'], actual: $kind['processingDeadline'], message: $identifier);
			$this->assertSame(expected: $issue['x-index'], actual: $kind['x-index'], message: $identifier);

			$this->assertSame(
				expected: $issueFields,
				actual: $this->shapeOf(doc: $doc, collection: 'propertyDefinitions', caseType: $id),
				message: $identifier.' fields'
			);
		}
	}//end testEachIssueKindRunsLikeIssue()

	/**
	 * Scenario: the ids are fixed, so a reinstall or another instance gives the same case types and fields.
	 *
	 * @return void
	 */
	public function testTheIssueKindsHaveFixedIds(): void {
		$namespace = $this->uuid5(namespace: '6ba7b811-9dad-11d1-80b4-00c04fd430c8', name: 'https://conduction.nl/dossiq/case-definition-packages');
		$doc       = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$types     = array_column(array: $doc['caseType'], column_key: 'id', index_key: 'identifier');

		foreach (self::KINDS as $identifier => $id) {
			$short = substr(string: $identifier, offset: strlen(string: 'conduction-'));
			$this->assertSame(expected: $this->uuid5(namespace: $namespace, name: 'conduction-issues/caseType/'.$short), actual: $id, message: $identifier);
			$this->assertSame(expected: $id, actual: $types[$identifier]);

			foreach ($doc['propertyDefinitions'] as $field) {
				if ($field['caseType'] === $id) {
					$expected = $this->uuid5(namespace: $namespace, name: 'conduction-issues/property/'.$short.'/'.$field['name']);
					$this->assertSame(expected: $expected, actual: $field['id'], message: $identifier.' '.$field['name']);
				}
			}
		}
	}//end testTheIssueKindsHaveFixedIds()

	/**
	 * A name-based (version 5) uuid.
	 *
	 * @param string $namespace The namespace uuid.
	 * @param string $name      The name.
	 *
	 * @return string The uuid.
	 */
	private function uuid5(string $namespace, string $name): string {
		$hash = sha1(string: (string)hex2bin(string: str_replace(search: '-', replace: '', subject: $namespace)).$name);

		return sprintf(
			'%s-%s-%04x-%04x-%s',
			substr(string: $hash, offset: 0, length: 8),
			substr(string: $hash, offset: 8, length: 4),
			((int)hexdec(hex_string: substr(string: $hash, offset: 12, length: 4)) & 0x0fff) | 0x5000,
			((int)hexdec(hex_string: substr(string: $hash, offset: 16, length: 4)) & 0x3fff) | 0x8000,
			substr(string: $hash, offset: 20, length: 12)
		);
	}//end uuid5()

	/**
	 * Scenario: component is a choice of the fleet's apps, and component, prioriteit and trackerStatus are filters.
	 *
	 * @return void
	 */
	public function testComponentIsAChoiceAndTheTriageFieldsAreFilters(): void {
		$doc   = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$types = array_column(array: $doc['caseType'], column_key: 'id', index_key: 'identifier');
		$typed = array_merge(['conduction-issue', 'conduction-epic', 'conduction-beheermelding'], array_keys(array: self::KINDS));

		foreach ($typed as $identifier) {
			foreach ($doc['propertyDefinitions'] as $field) {
				if ($field['caseType'] !== $types[$identifier]) {
					continue;
				}

				if ($field['name'] === 'component') {
					$this->assertSame(expected: 'enum', actual: $field['propertyType'], message: $identifier);
					foreach (['dossiq', 'openregister', 'integriq', 'planninq', 'nextcloud-vue', 'overig'] as $app) {
						$this->assertContains(needle: $app, haystack: $field['enumValues'], message: $identifier);
					}
				}

				if (in_array(needle: $field['name'], haystack: ['component', 'prioriteit', 'trackerStatus'], strict: true) === true) {
					$this->assertTrue(condition: ($field['filterable'] ?? false), message: $identifier.' '.$field['name']);
				}
			}
		}
	}//end testComponentIsAChoiceAndTheTriageFieldsAreFilters()

	/**
	 * Scenario: a story's sections have a field, the type moved onto the case type, and the planning fields are marked as moving.
	 *
	 * @return void
	 */
	public function testStoryFieldsTypeAndDeprecatedPlanningFields(): void {
		$doc   = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$types = array_column(array: $doc['caseType'], column_key: 'id', index_key: 'identifier');

		foreach (array_merge(['conduction-issue'], array_keys(array: self::KINDS)) as $identifier) {
			$fields = array_column(
				array: array_filter(array: $doc['propertyDefinitions'], callback: static fn (array $p): bool => $p['caseType'] === $types[$identifier]),
				column_key: null,
				index_key: 'name'
			);

			$expected = [
				'acceptatiecriteria' => 'string',
				'definitionOfDone'   => 'string',
				'specificatie'       => 'string',
				'branch'             => 'string',
				'taken'              => 'json',
			];
			foreach ($expected as $name => $type) {
				$this->assertSame(expected: $type, actual: ($fields[$name]['propertyType'] ?? null), message: $identifier.' '.$name);
			}

			foreach (['sprint', 'mijlpaal', 'schatting', 'tshirt', 'labels'] as $name) {
				$this->assertStringStartsWith(prefix: 'Verouderd:', string: $fields[$name]['description'], message: $identifier.' '.$name);
			}

			$this->assertSame(expected: $identifier === 'conduction-issue', actual: isset($fields['type']), message: $identifier.' type');
		}
	}//end testStoryFieldsTypeAndDeprecatedPlanningFields()

	/**
	 * Scenario: the outside key and link fields are marked deprecated wherever a case type declares them.
	 *
	 * Their values move to integriq's synchronisation contract (originKey, originUrl), so every
	 * declaration says so, and the package's version moves with it.
	 *
	 * @return void
	 */
	public function testOutsideReferenceFieldsAreDeprecated(): void {
		$doc     = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$checked = 0;
		foreach ($doc['propertyDefinitions'] as $field) {
			if (in_array(needle: $field['name'], haystack: ['externeSleutel', 'repository', 'issueNummer', 'issueUrl'], strict: true) === false) {
				continue;
			}

			$this->assertStringStartsWith(prefix: 'Verouderd:', string: $field['description'], message: $field['caseType'].' '.$field['name']);
			$this->assertStringContainsString(needle: 'originKey, originUrl', haystack: $field['description'], message: $field['caseType'].' '.$field['name']);
			$checked++;
		}

		// Nine case types declare externeSleutel; five of them also carry the three tracker fields.
		$this->assertSame(expected: 24, actual: $checked);

		$package = $this->read(relative: 'packages/conduction-issues/package.json');
		$this->assertSame(expected: '1.4.0', actual: $package['version']);
		$this->assertStringContainsString(needle: 'ExterneSleutel, repository, issueNummer and issueUrl are deprecated', haystack: $package['description']);
	}//end testOutsideReferenceFieldsAreDeprecated()

	/**
	 * Scenario: the list shows issue columns, each one a column the Cases page declares.
	 *
	 * @return void
	 */
	public function testTheIssueListColumnsAreColumnsOfTheCasesPage(): void {
		$doc      = $this->read(relative: 'packages/conduction-issues/case-type.json');
		$manifest = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../src/manifest.json'), associative: true);
		$cases    = array_values(array: array_filter(array: $manifest['pages'], callback: static fn (array $p): bool => ($p['id'] ?? '') === 'Cases'))[0];
		$declared = [];
		foreach ($cases['config']['columns'] as $column) {
			$declared[] = (string)($column['key'] ?? $column);
		}

		foreach ($doc['caseType'] as $caseType) {
			$issueTypes = array_merge(['conduction-issue'], array_keys(array: self::KINDS));
			if (in_array(needle: $caseType['identifier'], haystack: $issueTypes, strict: true) === false) {
				continue;
			}

			$columns = $caseType['x-index']['columns'];
			$this->assertSame(expected: [], actual: array_values(array: array_diff($columns, $declared)), message: $caseType['identifier']);
			$this->assertContains(needle: $caseType['x-index']['defaultSort'][0]['key'], haystack: $declared);
		}
	}//end testTheIssueListColumnsAreColumnsOfTheCasesPage()
}//end class
