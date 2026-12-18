<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use DateTimeImmutable;
use OCA\Dossiq\Service\Inspection\SupervisionPlannedMap;
use PHPUnit\Framework\TestCase;

/**
 * The coming month's planned inspections, numbered and placed at their case's address from the BAG.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
class SupervisionPlannedMapTest extends TestCase {

	/**
	 * Only the month's open inspections count; the placed ones are numbered in date order, the rest listed apart.
	 *
	 * @return void
	 */
	public function testTheMonthsPlannedInspectionsArePlacedAndNumbered(): void {
		$inspections = [
			['caseRef' => 'case-b', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-11-12T09:00:00+00:00', 'location' => 'Molenweg 4'],
			['caseRef' => '/apps/dossiq/api/cases/case-a', 'planCategory' => 'cat-2', 'scheduledAt' => '2026-11-03', 'location' => ''],
			['caseRef' => 'case-c', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-11-05'],
			['caseRef' => 'case-a', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-11-20', 'completedAt' => '2026-11-20'],
			['caseRef' => 'case-a', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-11-21', 'cancelledAt' => '2026-11-01'],
			['caseRef' => 'case-a', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-12-02'],
		];
		$categories  = [['id' => 'cat-1', 'name' => 'Horeca'], ['@self' => ['id' => 'cat-2'], 'name' => 'Bouw']];
		$locations   = [
			'case-a' => ['lat' => 52.1, 'lng' => 5.1, 'address' => 'Kerkplein 1, 3811 AA Zuiddrecht'],
			'case-b' => ['lat' => 52.2, 'lng' => 5.2, 'address' => 'Molenweg 4, 3812 BB Zuiddrecht'],
		];

		$map = (new SupervisionPlannedMap())->place(
			inspections: $inspections,
			categories: $categories,
			locations: $locations,
			month: new DateTimeImmutable('2026-11-01')
		);

		$this->assertSame(expected: 'FeatureCollection', actual: $map['type']);
		$this->assertSame(expected: '2026-11', actual: $map['month']);
		$this->assertSame(expected: 3, actual: $map['total']);
		$this->assertSame(expected: 2, actual: $map['placed']);
		$this->assertSame(expected: [5.1, 52.1], actual: $map['features'][0]['geometry']['coordinates']);
		$this->assertSame(expected: 1, actual: $map['features'][0]['properties']['markerNumber']);
		$this->assertSame(expected: '1. Kerkplein 1, 3811 AA Zuiddrecht', actual: $map['features'][0]['properties']['label']);
		$this->assertSame(expected: 'Bouw', actual: $map['features'][0]['properties']['category']);
		$this->assertSame(expected: '2. Molenweg 4', actual: $map['features'][1]['properties']['label']);
		$this->assertSame(
			expected: [['caseId' => 'case-c', 'category' => 'Horeca', 'scheduledAt' => '2026-11-05', 'label' => '']],
			actual: $map['unplaced']
		);
	}//end testTheMonthsPlannedInspectionsArePlacedAndNumbered()

	/**
	 * A case's address point: a BAG-designated location first, never one at 0,0 or without coordinates.
	 *
	 * @return void
	 */
	public function testTheAddressPointPrefersTheBagLocation(): void {
		$map = new SupervisionPlannedMap();

		$this->assertNull(actual: $map->pointOf(records: [['latitude' => 0, 'longitude' => 0], ['label' => 'no coordinates']]));
		$this->assertSame(
			expected: ['lat' => 52.3, 'lng' => 5.3, 'address' => 'Stationsweg 2'],
			actual: $map->pointOf(
				records: [
					['latitude' => 52.0, 'longitude' => 5.0, 'formattedAddress' => 'Drawn by hand'],
					['latitude' => '52.3', 'longitude' => '5.3', 'formattedAddress' => 'Stationsweg 2', 'addressDesignationId' => '0363200000123456'],
				]
			)
		);
		$this->assertSame(
			expected: ['lat' => 52.0, 'lng' => 5.0, 'address' => 'Drawn by hand'],
			actual: $map->pointOf(records: [['latitude' => 52.0, 'longitude' => 5.0, 'formattedAddress' => 'Drawn by hand']])
		);
	}//end testTheAddressPointPrefersTheBagLocation()

	/**
	 * Placed inspections fall into at most three clusters of nearby addresses, numbered cluster by cluster.
	 *
	 * @return void
	 */
	public function testThePlacedInspectionsAreClusteredForARoute(): void {
		$at          = [
			'n1' => [52.160, 5.380], 'n2' => [52.161, 5.381], 'n3' => [52.162, 5.382],
			's1' => [52.100, 5.380], 's2' => [52.101, 5.381],
			'e1' => [52.130, 5.480],
		];
		$dates       = ['n1' => '2026-11-02', 's1' => '2026-11-03', 'e1' => '2026-11-04', 'n2' => '2026-11-05', 's2' => '2026-11-06', 'n3' => '2026-11-05'];
		$streets     = ['n1' => 'Noordstraat', 'n2' => 'Noordweg', 'n3' => 'Noordplein', 's1' => 'Zuidstraat', 's2' => 'Zuidweg', 'e1' => 'Oostlaan'];
		$inspections = [];
		$locations   = [];
		foreach ($at as $case => [$lat, $lng]) {
			$inspections[]    = [
				'caseRef'      => $case,
				'planCategory' => 'cat-1',
				'scheduledAt'  => $dates[$case],
				'location'     => $streets[$case].' 1',
				'inspectorRef' => 'insp-'.$case[0],
			];
			$locations[$case] = ['lat' => $lat, 'lng' => $lng, 'address' => ''];
		}

		$map = (new SupervisionPlannedMap())->place(
			inspections: $inspections,
			categories: [['id' => 'cat-1', 'name' => 'Horeca']],
			locations: $locations,
			month: new DateTimeImmutable('2026-11-01')
		);

		$this->assertCount(expectedCount: 3, haystack: $map['clusters']);
		$this->assertSame(
			expected: ['1. Noordstraat 1', '2. Noordplein 1', '3. Noordweg 1', '4. Zuidstraat 1', '5. Zuidweg 1', '6. Oostlaan 1'],
			actual: array_map(static fn (array $f): string => $f['properties']['label'], $map['features'])
		);
		$north = $map['clusters'][0];
		$this->assertSame(expected: [1, 3, 3, 2, 1], actual: [$north['number'], $north['count'], $north['last'], $north['days'], $north['inspectors']]);
		$this->assertSame(expected: ['Noordstraat', 'Noordplein', 'Noordweg'], actual: $north['streets']);
		$this->assertSame(expected: ['Horeca'], actual: $north['categories']);
		$this->assertEqualsWithDelta(expected: 0.4, actual: $north['km'], delta: 0.05);
		$this->assertSame(expected: [4, 5], actual: [$map['clusters'][1]['first'], $map['clusters'][1]['last']]);
	}//end testThePlacedInspectionsAreClusteredForARoute()

	/**
	 * An address without a house number is its own street in the cluster's streets.
	 *
	 * @return void
	 */
	public function testAnAddressWithoutANumberIsItsOwnStreet(): void {
		$map = (new SupervisionPlannedMap())->place(
			inspections: [
				['caseRef' => 'm1', 'planCategory' => 'cat-1', 'scheduledAt' => '2026-11-02', 'location' => ' Marktplein ', 'inspectorRef' => 'insp-1'],
			],
			categories: [['id' => 'cat-1', 'name' => 'Horeca']],
			locations: ['m1' => ['lat' => 52.1, 'lng' => 5.3, 'address' => '']],
			month: new DateTimeImmutable('2026-11-01')
		);

		$this->assertSame(expected: ['Marktplein'], actual: $map['clusters'][0]['streets']);
	}//end testAnAddressWithoutANumberIsItsOwnStreet()
}//end class
