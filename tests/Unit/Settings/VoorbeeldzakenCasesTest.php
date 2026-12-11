<?php

/**
 * Dossiq's part of the Voorbeeldzaken example set: the case work of the
 * fictitious Ministerie van Voorbeeldzaken, on the kamervragen and beleidsnota
 * packages, the subsidie package and version 2 of woo-verzoek.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\CaseDefinition\ShippedPackageRules;
use PHPUnit\Framework\TestCase;

/**
 * The ministry's cases are seeded on case types that ship.
 */
class VoorbeeldzakenCasesTest extends TestCase {

	private const ROOT = __DIR__.'/../../../lib/Settings';

	/**
	 * The decoded JSON file.
	 *
	 * @param string $path Path under lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $path): array {
		$data = json_decode((string)file_get_contents(self::ROOT.'/'.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");

		return $data;
	}//end json()

	/**
	 * The objects of the fragment of one schema, by key.
	 *
	 * @param string $schema The schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(string $schema): array {
		$out = [];
		foreach ($this->json(path: 'example-sets/voorbeeldzaken.json')['objects'] as $object) {
			if ($object['schema'] === $schema) {
				$out[$object['key']] = $object;
			}
		}

		return $out;
	}//end objects()

	/**
	 * Status, role, result and field names per case type identifier, from the packages and Woo version 2.
	 *
	 * @return array<string, array<string, array<string, bool>>>
	 */
	private function names(): array {
		$names = [];
		foreach (['kamervragen', 'beleidsnota', 'beleidsdossier', 'subsidie'] as $package) {
			$document = $this->json(path: "packages/$package/case-type.json");
			$byId     = [];
			$types    = $document['caseType'];
			if (array_is_list($types) === false) {
				$types = [$types];
			}

			foreach ($types as $type) {
				$byId[$type['id']] = $type['identifier'];
			}

			$parts = [
				'statusTypes'         => 'statusType',
				'roleTypes'           => 'roleType',
				'resultTypes'         => 'resultType',
				'propertyDefinitions' => 'propertyDefinition',
			];
			foreach ($parts as $part => $schema) {
				foreach ($document[$part] ?? [] as $row) {
					$name = $row['name'];
					if (is_array($name) === true) {
						$name = $name['nl'];
					}

					$names[$byId[$row['caseType']]][$schema][$name] = true;
				}
			}
		}

		foreach ($this->json(path: 'register.d/81-woo-verzoek-version-2.json')['components']['objects'] as $row) {
			$schema = $row['@self']['schema'];
			if (in_array($schema, ['statusType', 'resultType', 'propertyDefinition'], true) === true) {
				$name = $row['name'];
				if (is_array($name) === true) {
					$name = $name['nl'];
				}

				$names['woo-verzoek'][$schema][$name] = true;
			}
		}

		foreach ($this->json(path: 'register.d/81-woo-verzoek.json')['components']['objects'] as $row) {
			if ($row['@self']['schema'] === 'propertyDefinition') {
				$names['woo-verzoek']['propertyDefinition'][$row['name']] = true;
			}
		}

		return $names;
	}//end names()

	/**
	 * kamervragen and beleidsnota meet the rules every shipped package meets.
	 *
	 * @return void
	 */
	public function testTheNewPackagesPassTheShippedPackageRules(): void {
		foreach (['kamervragen', 'beleidsnota'] as $package) {
			$dir   = self::ROOT."/packages/$package";
			$files = [];
			foreach (['package.json', 'case-type.json'] as $name) {
				$files[$name] = (string)file_get_contents("$dir/$name");
			}

			$result = (new ShippedPackageRules())->check(['id' => $package, 'files' => $files]);
			$this->assertSame(expected: [], actual: $result['errors'], message: $package);
			$this->assertTrue(condition: $result['valid'], message: $package);
		}
	}//end testTheNewPackagesPassTheShippedPackageRules()

	/**
	 * Each new case type has its term, its steps in order, starts at the first and ends closed.
	 *
	 * @return void
	 */
	public function testEachNewCaseTypeWalksItsStepsToAClosedEnd(): void {
		$expected = [
			'kamervragen' => ['P21D', ['Ontvangen', 'Uitgezet', 'Concept-antwoord', 'Afstemming', 'Ter ondertekening', 'Verzonden']],
			'beleidsnota' => ['P56D', ['Opstellen', 'Interne afstemming', 'Juridische toets', 'Ter besluitvorming', 'Vastgesteld']],
		];
		foreach ($expected as $package => [$term, $steps]) {
			$document = $this->json(path: "packages/$package/case-type.json");
			$type     = $document['caseType'][0];
			$own      = $document['statusTypes'];
			usort($own, static fn (array $a, array $b): int => ($a['order'] <=> $b['order']));
			$this->assertSame(expected: $term, actual: $type['processingDeadline'], message: $package);
			$this->assertSame(expected: $steps, actual: array_column(array_column($own, 'name'), 'nl'), message: $package);
			$this->assertSame(expected: $own[0]['id'], actual: $type['initialStatus'], message: $package);
			$this->assertTrue(condition: end($own)['isFinal'], message: $package);
			$this->assertSame(expected: 'closed', actual: end($own)['role'], message: $package);
			$this->assertTrue(condition: $type['extensionAllowed'], message: $package);
		}
	}//end testEachNewCaseTypeWalksItsStepsToAClosedEnd()

	/**
	 * The ministry's own case types read in Dutch and English: every translatable text is a {nl, en} map.
	 *
	 * @return void
	 */
	public function testTheMinistryCaseTypesReadInDutchAndEnglish(): void {
		$translatable = [
			'caseType'    => ['title', 'description', 'purpose', 'trigger', 'subject'],
			'statusTypes' => ['name', 'description'],
			'roleTypes'   => ['name', 'description'],
			'resultTypes' => ['name', 'description'],
		];
		foreach (['kamervragen', 'beleidsnota'] as $package) {
			$document = $this->json(path: "packages/$package/case-type.json");
			foreach ($translatable as $part => $fields) {
				foreach ($document[$part] as $row) {
					foreach ($fields as $field) {
						$value = $row[$field];
						$where = "$package $part {$row['id']} $field";
						$this->assertIsArray(actual: $value, message: $where);
						$this->assertSame(expected: ['nl', 'en'], actual: array_keys($value), message: $where);
						$this->assertNotSame(expected: '', actual: trim((string)$value['en']), message: $where);
						$this->assertNotSame(expected: $value['nl'], actual: $value['en'], message: $where);
					}
				}
			}
		}
	}//end testTheMinistryCaseTypesReadInDutchAndEnglish()

	/**
	 * Every status, role, result and field a row looks up is one its case type ships.
	 *
	 * @return void
	 */
	public function testEveryLookupFindsANameItsCaseTypeShips(): void {
		$names = $this->names();
		foreach ($this->json(path: 'example-sets/voorbeeldzaken.json')['objects'] as $object) {
			$lookups = $object['lookups'] ?? [];
			if ($lookups === []) {
				continue;
			}

			$identifier = $lookups['caseType']['where']['identifier'];
			$this->assertArrayHasKey(key: $identifier, array: $names, message: $object['key']);
			foreach ($lookups as $name => $lookup) {
				if ($name !== 'caseType') {
					$this->assertArrayHasKey(key: $lookup['where']['name'], array: $names[$identifier][$lookup['schema']] ?? [], message: $object['key'].' '.$name);
				}
			}
		}
	}//end testEveryLookupFindsANameItsCaseTypeShips()

	/**
	 * Esther van Dam\'s Woo request carries the number the citizen portal shows, and is hers.
	 *
	 * @return void
	 */
	public function testEstherHasTheWooRequestThePortalShows(): void {
		$case = $this->objects(schema: 'case')['mvz-woo-servicepunt']['data'];
		$this->assertSame(expected: 'MVZ-2026-1187', actual: $case['identifier']);
		$this->assertSame(expected: '{{cast:esther.uid}}', actual: $case['portalSubject']);
		$this->assertSame(expected: '{{object:mvz-persoon-esther.id}}', actual: $case['requester']);
	}//end testEstherHasTheWooRequestThePortalShows()

	/**
	 * Case numbers are unique MVZ numbers, a policy dossier a DOS number, and only the newest Woo request waits without a handler.
	 *
	 * @return void
	 */
	public function testCaseNumbersAreUniqueAndOneCaseWaitsWithoutAHandler(): void {
		$cases   = $this->objects(schema: 'case');
		$numbers = array_map(static fn (array $c): string => $c['data']['identifier'], $cases);
		$this->assertSame(expected: count($numbers), actual: count(array_unique($numbers)));
		foreach ($numbers as $number) {
			$this->assertMatchesRegularExpression(pattern: '/^(MVZ-2026-\d{4}|DOS-2026-\d{3})$/', string: $number);
		}

		$unassigned = array_keys(array_filter($cases, static fn (array $c): bool => isset($c['data']['assignee']) === false));
		$this->assertSame(expected: ['mvz-woo-adviezen'], actual: $unassigned);
	}//end testCaseNumbersAreUniqueAndOneCaseWaitsWithoutAHandler()

	/**
	 * The organisations carry the master entity refs Pipelinq gives the same clients.
	 *
	 * @return void
	 */
	public function testOrganisationsCarryTheRefsPipelinqUses(): void {
		$refs = array_map(static fn (array $o): string => $o['data']['masterEntityRef'], $this->objects(schema: 'unregisteredOrganisation'));
		$this->assertSame(
			expected: [
				'mvz-organisatie-voorbode'            => '6b766b00-0000-4000-8003-000000000001',
				'mvz-organisatie-voorbeeldkamer'      => '6b766b00-0000-4000-8003-000000000002',
				'mvz-organisatie-groenewijken'        => '6b766b00-0000-4000-8003-000000000003',
				'mvz-organisatie-energiekwesterbroek' => '6b766b00-0000-4000-8003-000000000004',
				'mvz-organisatie-zuiddrecht'          => '6b766b00-0000-4000-8003-000000000005',
				'mvz-organisatie-koepel'              => '6b766b00-0000-4000-8003-000000000006',
			],
			actual: $refs
		);
	}//end testOrganisationsCarryTheRefsPipelinqUses()
}//end class
