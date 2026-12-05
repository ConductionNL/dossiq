<?php

/**
 * Noor Lindqvist's cases for La Frankendesk's citizen portal Mijn Lindenmark
 * fit the register the app ships, so OpenRegister does not refuse the set:
 * every case and status field is declared, every case is held by Noor's
 * portal subject for the ministry, every reference to another object of the
 * fragment names one that exists, every case type and status is found in the
 * burgerzaken package, and every document's file ships.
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
 * The Mijn Lindenmark fragment of the frankendesk set against the register.
 */
class LindenmarkResidentCasesTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/';

	private const FRAGMENT = 'example-sets/frankendesk.d/30-lindenmark-resident-cases.json';

	/**
	 * A JSON file under lib/Settings, decoded.
	 *
	 * @param string $path The path below lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		return json_decode((string) file_get_contents(self::SETTINGS.$path), true, 512, JSON_THROW_ON_ERROR);
	}//end read()

	/**
	 * The properties a schema declares, with its register.d additions.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed>
	 */
	private function declared(string $schema): array {
		$properties = ($this->read(path: 'dossiq_register.json')['components']['schemas'][$schema]['properties'] ?? []);
		foreach (glob(self::SETTINGS.'register.d/*.json') as $file) {
			$addition   = json_decode((string) file_get_contents($file), true);
			$properties = array_merge($properties, ($addition['components']['schemas'][$schema]['properties'] ?? []));
		}

		return $properties;
	}//end declared()

	/**
	 * The fragment's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objects(string $schema): array {
		$objects = $this->read(path: self::FRAGMENT)['objects'];
		return array_values(array_filter($objects, static fn (array $o): bool => $o['schema'] === $schema && isset($o['data']['@self']) === false));
	}//end objects()

	/**
	 * Noor's saved, unsent Uittreksel is a draft she owns, found by the start action's defaults, two of its four parts answered (board PtOverview).
	 *
	 * @return void
	 */
	public function testTheUnsentUittrekselIsNoorsDraft(): void {
		$drafts = array_values(array_filter($this->read(path: self::FRAGMENT)['objects'], static fn (array $o): bool => isset($o['data']['@self'])));
		$this->assertSame(expected: ['lm-concept-uittreksel'], actual: array_column($drafts, 'key'));
		$data = $drafts[0]['data'];
		$this->assertSame(expected: ['status' => 'draft', 'owner' => 'portal:{{cast:noor.uid}}'], actual: $data['@self']);
		$this->assertSame(expected: ['caseType' => ['schema' => 'caseType', 'where' => ['identifier' => 'uittreksel-bevolkingsregister']]], actual: $drafts[0]['lookups']);

		$package = $this->read(path: 'packages/burgerzaken/case-type.json');
		$type    = array_values(array_filter($package['caseType'], static fn (array $t): bool => $t['identifier'] === 'uittreksel-bevolkingsregister'))[0];
		$form    = $type['portalStart']['form'];
		$this->assertSame(expected: $form['defaults']['title'], actual: $data['title'], message: 'the start action finds its draft by its defaults');
		$this->assertSame(expected: 'website', actual: $data['intakeChannel']);
		$answered = array_keys($data['intakeAnswers']);
		$this->assertSame(expected: ['voorWie', 'soortUittreksel'], actual: $answered);
		foreach ($answered as $field) {
			$this->assertSame(expected: 'intakeAnswers.'.$field, actual: $form['fieldMap'][$field]);
		}

		unset($data['@self']);
		$this->assertSame(expected: [], actual: array_values(array_diff(array_keys($data), array_keys($this->declared(schema: 'case')))));
	}//end testTheUnsentUittrekselIsNoorsDraft()

	/**
	 * Every field of a case, a document, the person and the request is one its schema declares.
	 *
	 * @return void
	 */
	public function testEveryFieldIsDeclared(): void {
		$schemas = ['case', 'informatieobject', 'zaakinformatieobject', 'brpPerson', 'aanvullingsverzoek', 'organisatieRol'];
		foreach ($schemas as $schema) {
			$declared = array_keys($this->declared(schema: $schema));
			foreach ($this->objects(schema: $schema) as $object) {
				$unknown = array_values(array_diff(array_keys($object['data']), $declared));
				$this->assertSame(expected: [], actual: $unknown, message: $object['key']);
			}
		}
	}//end testEveryFieldIsDeclared()

	/**
	 * The four cases of the boards, each Noor's in the portal and the ministry's by name.
	 *
	 * @return void
	 */
	public function testEveryCaseIsNoorsAtTheMinistry(): void {
		$cases = $this->objects(schema: 'case');
		$this->assertSame(
			expected: ['LM-2026-00871', 'LM-2026-00794', 'LM-2026-00652', 'LM-2026-00512'],
			actual: array_map(static fn (array $c): string => $c['data']['identifier'], $cases)
		);
		foreach ($cases as $case) {
			$this->assertSame(expected: '{{cast:noor.uid}}', actual: $case['data']['portalSubject'], message: $case['key']);
			$this->assertSame(expected: 'subject:{{cast:noor.uid}}', actual: $case['data']['portalParty'], message: $case['key']);
			$this->assertSame(expected: 'Ministerie van Burgerzaken en Binnenland', actual: $case['data']['organisationPublicName']);
			$this->assertSame(expected: 'portal', actual: $case['data']['communicationChannel'], message: $case['key']);
		}
	}//end testEveryCaseIsNoorsAtTheMinistry()

	/**
	 * Every {{object:key.id}} names an object of the fragment.
	 *
	 * @return void
	 */
	public function testEveryReferenceResolvesInTheFragment(): void {
		$objects = $this->read(path: self::FRAGMENT)['objects'];
		preg_match_all('/\{\{object:([a-z0-9-]+)\.id\}\}/', (string) json_encode($objects), $matches);
		$this->assertSame(expected: [], actual: array_values(array_diff(array_unique($matches[1]), array_column($objects, 'key'))));
	}//end testEveryReferenceResolvesInTheFragment()

	/**
	 * Every case finds its type in the burgerzaken package by identifier, and every status it looks up is one of that type.
	 *
	 * @return void
	 */
	public function testEveryLookupFindsThePackagesType(): void {
		$package = $this->read(path: 'packages/burgerzaken/case-type.json');
		$ids     = array_column($package['caseType'], 'id', 'identifier');
		foreach ($this->objects(schema: 'case') as $case) {
			$identifier = $case['lookups']['caseType']['where']['identifier'];
			if ($identifier === 'woo-verzoek') {
				continue;
			}

			$this->assertArrayHasKey(key: $identifier, array: $ids, message: $case['key']);
			$names = array_column(array_filter($package['statusTypes'], static fn (array $s): bool => $s['caseType'] === $ids[$identifier]), 'name');
			foreach ($case['lookups'] as $key => $lookup) {
				if (str_starts_with($key, 'status-') === true) {
					$this->assertContains(needle: $lookup['where']['name'], haystack: $names, message: $case['key'].' '.$key);
				}
			}
		}
	}//end testEveryLookupFindsThePackagesType()

	/**
	 * Every type of the package ends in exactly one final status, and every status carries a public label.
	 *
	 * @return void
	 */
	public function testEveryPackageTypeEndsOnceAndSpeaksToTheResident(): void {
		$package = $this->read(path: 'packages/burgerzaken/case-type.json');
		foreach ($package['caseType'] as $type) {
			$statuses = array_filter($package['statusTypes'], static fn (array $s): bool => $s['caseType'] === $type['id']);
			$finals   = array_filter($statuses, static fn (array $s): bool => $s['isFinal'] === true);
			$this->assertCount(expectedCount: 1, haystack: $finals, message: $type['identifier']);
			$this->assertSame(expected: reset($statuses)['id'], actual: $type['initialStatus'], message: $type['identifier']);
			foreach ($statuses as $status) {
				$this->assertNotEmpty(actual: $status['publicLabel']['nl'], message: $status['name']);
			}
		}
	}//end testEveryPackageTypeEndsOnceAndSpeaksToTheResident()

	/**
	 * Verhuizing doorgeven takes Mijn Lindenmark's form: the answers at intakeAnswers, a field the case declares.
	 *
	 * @return void
	 */
	public function testTheMoveTypeReadsThePortalFormsAnswers(): void {
		$package = $this->read(path: 'packages/burgerzaken/case-type.json');
		$types   = array_column($package['caseType'], null, 'identifier');
		$intake  = ($types['verhuizing-doorgeven']['portalIntake'] ?? []);
		$this->assertSame(expected: ['answersAt' => 'intakeAnswers', 'origin' => 'portal', 'party' => true], actual: $intake);
		$this->assertArrayHasKey(key: 'intakeAnswers', array: $this->declared(schema: 'case'));
		$this->assertArrayHasKey(key: 'portalIntake', array: $this->declared(schema: 'caseType'));
	}//end testTheMoveTypeReadsThePortalFormsAnswers()
	/**
	 * Every document's file ships beside the set.
	 *
	 * @return void
	 */
	public function testEveryDocumentFileShips(): void {
		$documents = $this->objects(schema: 'informatieobject');
		$this->assertCount(expectedCount: 6, haystack: $documents);
		foreach ($documents as $document) {
			foreach ($document['files'] as $file) {
				$this->assertFileExists(filename: self::SETTINGS.'example-sets/'.$file['path']);
			}
		}
	}//end testEveryDocumentFileShips()

	/**
	 * What Noor sent herself (direction incoming, sender Noor) carries portaliq's applicant tag, so Mijn
	 * Lindenmark lists it under 'Van u' (board frankendesk/PtDocuments); what the ministry sent never does.
	 *
	 * @return void
	 */
	public function testNoorsOwnDocumentsAreTaggedAsHers(): void {
		$hers = [];
		foreach ($this->objects(schema: 'informatieobject') as $document) {
			$fromNoor = ($document['data']['direction'] === 'incoming' && $document['data']['sender'] === '{{cast:noor.displayName}}');
			foreach ($document['files'] as $file) {
				$this->assertSame(expected: $fromNoor, actual: in_array('portal:from-applicant', ($file['tags'] ?? []), true), message: $file['path']);
			}

			if ($fromNoor === true) {
				$hers[] = $document['data']['title'];
			}
		}

		$this->assertSame(expected: ['Uw aanvraag verhuizing', 'Pasfoto Ava Lindqvist'], actual: $hers);
	}//end testNoorsOwnDocumentsAreTaggedAsHers()
}//end class
