<?php

/**
 * The proxyservices example set against the proxy-change case type package: every
 * status, field and role the set looks up exists in the package, and the set's
 * own references resolve.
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
 * @spec exclude example-set data integrity; no requirement covers the demo set
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Proxy demo's change cases.
 */
class ProxyservicesExampleSetTest extends TestCase {

	/**
	 * Decode a JSON file under lib/Settings.
	 *
	 * @param string $path Path below lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $path): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/'.$path), true, 512, JSON_THROW_ON_ERROR);
	}//end json()

	/**
	 * The set's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		return array_values(array_filter($this->json('example-sets/proxyservices.json')['objects'], static fn (array $o): bool => $o['schema'] === $schema));
	}//end objectsOf()

	/**
	 * Board DqCase's change is there, in Uitvoering, with the board's people, documents and tasks.
	 *
	 * @return void
	 */
	public function testChangeTwelveHasItsStepsPeopleDocumentsAndTasks(): void {
		$set   = $this->json('example-sets/proxyservices.json');
		$cases = array_column(array_column($this->objectsOf('case'), 'data'), null, 'identifier');

		$this->assertSame('Nextcloud 32 op cloud.zorggroeplinde.nl', $cases['CHG-2026-0412']['title']);
		$this->assertSame('{{lookup:status-uitvoering}}', $cases['CHG-2026-0412']['status']);
		$this->assertCount(5, $cases['CHG-2026-0412']['statusHistory']);
		$this->assertCount(4, $this->objectsOf('informatieobject'));
		$this->assertCount(4, $this->objectsOf('zaakinformatieobject'));
		$this->assertCount(3, $this->objectsOf('role'));
		$this->assertCount(7, $set['tasks']);
		$this->assertSame(3, count(array_filter($set['tasks'], static fn (array $t): bool => $t['data']['state'] === 'completed')));
		$this->assertGreaterThanOrEqual(4, count($cases), 'the work queue of board LpEngineer needs more than one change');
	}//end testChangeTwelveHasItsStepsPeopleDocumentsAndTasks()

	/**
	 * Every status, field and role the set looks up is shipped by the proxy-change package.
	 *
	 * @return void
	 */
	public function testEveryLookupNamesSomethingThePackageShips(): void {
		$package  = $this->json('packages/proxy-change/case-type.json');
		$statuses = array_column(array_column($package['statusTypes'], 'name'), 'nl');
		$fields   = array_column($package['propertyDefinitions'], 'name');
		$roles    = array_column($package['roleTypes'], 'name');
		$shipped  = ['statusType' => $statuses, 'propertyDefinition' => $fields, 'roleType' => $roles];

		foreach ($this->json('example-sets/proxyservices.json')['objects'] as $object) {
			foreach (($object['lookups'] ?? []) as $lookup) {
				if ($lookup['schema'] === 'caseType') {
					$this->assertSame('proxy-change', $lookup['where']['identifier']);
					continue;
				}

				$this->assertContains($lookup['where']['name'], $shipped[$lookup['schema']], $object['key']);
			}
		}

		foreach ($this->objectsOf('case') as $case) {
			$this->assertSame($fields, array_column($case['data']['properties'], 'name'), $case['key'].' fills every field of the package');
		}
	}//end testEveryLookupNamesSomethingThePackageShips()

	/**
	 * Object keys are unique and every object reference points at one of them.
	 *
	 * @return void
	 */
	public function testObjectReferencesResolveToKeysOfTheSet(): void {
		$set  = $this->json('example-sets/proxyservices.json');
		$keys = array_column($set['objects'], 'key');
		$this->assertSame($keys, array_values(array_unique($keys)));

		preg_match_all('/\{\{object:([^.]+)\.id\}\}/', (string)json_encode($set), $matches);
		$this->assertNotEmpty($matches[1]);
		foreach (array_unique($matches[1]) as $reference) {
			$this->assertContains($reference, $keys);
		}
	}//end testObjectReferencesResolveToKeysOfTheSet()
}//end class
