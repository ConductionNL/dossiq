<?php

/**
 * Esther van Dam's overview on MijnOverheid (voorbeeld): the cases of the
 * voorbeeldzaken set's other organisations and the task that waits on her.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The voorbeeldzaken.d fragment for board rijkshuisstijl/PtOverview.
 */
class VoorbeeldzakenEstherOverviewTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/';

	private const PART = 'example-sets/voorbeeldzaken.d/10-esther-other-organisations.json';

	/**
	 * A JSON file under lib/Settings, decoded.
	 *
	 * @param string $path The path below lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		$data = json_decode((string)file_get_contents(self::SETTINGS.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");

		return $data;
	}//end read()

	/**
	 * The part's objects by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objects(): array {
		$out = [];
		foreach ($this->read(path: self::PART)['objects'] as $object) {
			$out[$object['key']] = $object;
		}

		return $out;
	}//end objects()

	/**
	 * Both cases are Esther's on the portal and carry the numbers the board draws.
	 *
	 * @return void
	 */
	public function testBothCasesAreEsthersWithTheBoardNumbers(): void {
		$objects = $this->objects();
		$this->assertSame(expected: 'DVR-2026-33019', actual: $objects['dvr-sub-esther-woning']['data']['identifier']);
		$this->assertSame(expected: 'Z-2026-04412', actual: $objects['zdr-parkeren-esther']['data']['identifier']);
		foreach (['dvr-sub-esther-woning', 'zdr-parkeren-esther'] as $key) {
			$this->assertSame(expected: '{{cast:esther.uid}}', actual: $objects[$key]['data']['portalSubject'], message: $key);
			$this->assertSame(expected: '{{object:mvz-persoon-esther.id}}', actual: $objects[$key]['data']['requester'], message: $key);
		}
	}//end testBothCasesAreEsthersWithTheBoardNumbers()

	/**
	 * The subsidy case waits on her with an open request, and her portal task to answer it is due in seven days.
	 *
	 * @return void
	 */
	public function testTheSubsidyWaitsOnHerWithATaskDueInAWeek(): void {
		$objects = $this->objects();
		$this->assertTrue(condition: $objects['dvr-sub-esther-woning']['data']['waitingOnApplicant']);
		$request = $objects['dvr-sub-esther-woning-aanvulling']['data'];
		$this->assertSame(expected: 'open', actual: $request['state']);
		$this->assertSame(expected: '{{object:dvr-sub-esther-woning.id}}', actual: $request['case']);

		$tasks = $this->read(path: self::PART)['tasks'];
		$this->assertCount(expectedCount: 1, haystack: $tasks);
		$task = $tasks[0]['data'];
		$this->assertSame(expected: 'external', actual: $task['performerType']);
		$this->assertSame(expected: 'party:{{cast:esther.uid}}', actual: $task['assignee']);
		$this->assertSame(expected: '{{object:dvr-sub-esther-woning.id}}', actual: $task['objectUuid']);
		$this->assertSame(expected: '{{date:7}}', actual: $task['dueAt']);
		$this->assertSame(expected: $request['hersteltermijn'], actual: $task['dueAt']);
	}//end testTheSubsidyWaitsOnHerWithATaskDueInAWeek()

	/**
	 * The parking permit is closed, with a result, so the portal reads it as finished.
	 *
	 * @return void
	 */
	public function testTheParkingPermitIsClosedWithAResult(): void {
		$objects = $this->objects();
		$case    = $objects['zdr-parkeren-esther']['data'];
		$this->assertSame(expected: '{{lookup:status-afgehandeld}}', actual: $case['status']);
		$this->assertArrayHasKey(key: 'endDate', array: $case);
		$this->assertSame(expected: '{{object:zdr-parkeren-esther.id}}', actual: $objects['zdr-parkeren-esther-resultaat']['data']['case']);
	}//end testTheParkingPermitIsClosedWithAResult()

	/**
	 * The case points back at its result, so resultPublicLabel says Verleend
	 * and the portal row reads 'Verleend op <day>' (board rijkshuisstijl/PtOverview).
	 *
	 * @return void
	 */
	public function testTheParkingPermitPointsAtItsResult(): void {
		$changes = array_column($this->read(path: self::PART)['changes'], null, 'key');
		$link    = $changes['zdr-parkeren-esther-uitkomst'];
		$this->assertSame(expected: 'zdr-parkeren-esther', actual: $link['object']);
		$this->assertSame(expected: '{{object:zdr-parkeren-esther-resultaat.id}}', actual: $link['set']['result']);
	}//end testTheParkingPermitPointsAtItsResult()

	/**
	 * Every status and result the part looks up is one its case type ships.
	 *
	 * @return void
	 */
	public function testEveryLookupFindsANameItsCaseTypeShips(): void {
		$names    = [];
		$subsidie = $this->read(path: 'packages/subsidie/case-type.json');
		foreach (['statusTypes' => 'statusType', 'resultTypes' => 'resultType'] as $part => $schema) {
			foreach ($subsidie[$part] ?? [] as $row) {
				$names['subsidie'][$schema][is_array($row['name']) === true ? $row['name']['nl'] : $row['name']] = true;
			}
		}

		$parking = '5e7a1000-0000-4000-a000-000000000001';
		foreach ($this->read(path: 'register.d/85-permits.json')['components']['objects'] as $row) {
			if (($row['caseType'] ?? '') === $parking && isset($row['name']) === true) {
				$names['parkeervergunning-bewoners'][$row['@self']['schema']][is_array($row['name']) === true ? $row['name']['nl'] : $row['name']] = true;
			}
		}

		foreach ($this->objects() as $key => $object) {
			$lookups = $object['lookups'] ?? [];
			if ($lookups === []) {
				continue;
			}

			$identifier = $lookups['caseType']['where']['identifier'];
			foreach ($lookups as $name => $lookup) {
				if ($name !== 'caseType') {
					$this->assertArrayHasKey(key: $lookup['where']['name'], array: $names[$identifier][$lookup['schema']] ?? [], message: "$key $name");
				}
			}
		}
	}//end testEveryLookupFindsANameItsCaseTypeShips()
}//end class
