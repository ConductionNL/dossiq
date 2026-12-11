<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use OCA\Dossiq\Service\Dso\DsoUnmappedActivities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The unmapped activities read off integriq's mapped `dso_verzoek` (REQ-DSO-013).
 */
#[CoversClass(DsoUnmappedActivities::class)]
class DsoUnmappedActivitiesTest extends TestCase {

	/**
	 * Only the entries integriq marked unmapped are named, by the first name they carry, in order.
	 *
	 * @return void
	 */
	public function testOnlyUnmappedEntriesAreNamed(): void {
		$record = [
			'mappedActivities' => [
				['activityName' => 'Bouwen', 'mapped' => true],
				['activityName' => '  Kappen ', 'mapped' => false],
				['naam' => 'Slopen', 'mapped' => false],
				['activityId' => 'act-3', 'mapped' => false],
				['code' => 'C4', 'mapped' => false],
				['imowId' => 'nl.imow-gm0363.activiteit.1', 'mapped' => false],
				['activityName' => '', 'mapped' => false],
				['activityName' => 'Unmarked'],
				'not an entry',
			],
		];

		$this->assertSame(
			['Kappen', 'Slopen', 'act-3', 'C4', 'nl.imow-gm0363.activiteit.1', 'onbekende activiteit'],
			(new DsoUnmappedActivities())->named(record: $record, nothingMaps: false)
		);
	}//end testOnlyUnmappedEntriesAreNamed()

	/**
	 * When nothing maps, every activity counts, read from the raw activities when the mapped list is empty.
	 *
	 * @return void
	 */
	public function testWhenNothingMapsEveryRawActivityCounts(): void {
		$activities = new DsoUnmappedActivities();

		$this->assertSame(
			['Bouwen', 'Kappen'],
			$activities->named(record: ['mappedActivities' => [], 'activiteiten' => [['naam' => 'Bouwen', 'mapped' => true], ['naam' => 'Kappen']]], nothingMaps: true)
		);
		$this->assertSame(
			['Slopen'],
			$activities->named(record: ['rawRequest' => ['activiteiten' => [['naam' => 'Slopen']]]], nothingMaps: true)
		);
	}//end testWhenNothingMapsEveryRawActivityCounts()

	/**
	 * A record without activities names one unknown activity when nothing maps or it is flagged unmapped, else none.
	 *
	 * @return void
	 */
	public function testARecordWithoutActivities(): void {
		$activities = new DsoUnmappedActivities();

		$this->assertSame(['onbekende activiteit'], $activities->named(record: [], nothingMaps: true));
		$this->assertSame(['onbekende activiteit'], $activities->named(record: ['activityUnmapped' => true], nothingMaps: false));
		$this->assertSame([], $activities->named(record: ['activityUnmapped' => 'yes'], nothingMaps: false));
		$this->assertSame([], $activities->named(record: [], nothingMaps: false));
	}//end testARecordWithoutActivities()
}//end class
