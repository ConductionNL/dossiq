<?php

/**
 * Unit tests for SupervisionClusterRoutes: numbered features and a route per cluster.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionClusterRoutes;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;


/**
 * Clusters numbered on from each other, with a summary and route length each.
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionClusterRoutes::class)]
class SupervisionClusterRoutesTest extends TestCase {

	/**
	 * Numbering runs on across clusters, and each cluster names its first and last number.
	 *
	 * @return void
	 */
	public function testNumbersRunOnAcrossClusters(): void {
		$row = static fn (string $case, string $where, float $lat): array => [
			'caseId'      => $case,
			'category'    => 'Horeca',
			'scheduledAt' => '2026-03-0'.$case.'T09:00:00',
			'where'       => $where,
			'address'     => $where,
			'inspector'   => 'ann',
			'lat'         => $lat,
			'lng'         => 5.0,
		];

		[$features, $clusters] = (new SupervisionClusterRoutes())->number(
			groups: [[$row('1', 'Molenweg 4', 52.0), $row('2', 'Molenweg 8', 52.01)], [$row('3', 'Kerkstraat 1', 51.0)]]
		);

		self::assertSame([1, 2, 3], array_map(static fn (array $f): int => $f['properties']['markerNumber'], $features));
		self::assertSame([1, 1, 2], array_map(static fn (array $f): int => $f['properties']['cluster'], $features));
		self::assertSame('3. Kerkstraat 1', $features[2]['properties']['label']);
		self::assertSame([5.0, 52.0], $features[0]['geometry']['coordinates']);
		self::assertSame([1, 2, 2], [$clusters[0]['first'], $clusters[0]['last'], $clusters[0]['days']]);
		self::assertSame(['Molenweg'], $clusters[0]['streets']);
		self::assertSame(1.1, $clusters[0]['km']);
		self::assertSame([3, 3, 0.0], [$clusters[1]['first'], $clusters[1]['last'], $clusters[1]['km']]);
	}//end testNumbersRunOnAcrossClusters()

	/**
	 * One degree of latitude is about 111 km.
	 *
	 * @return void
	 */
	public function testKilometresOverTheEarthsSurface(): void {
		self::assertEqualsWithDelta(111.19, (new SupervisionClusterRoutes())->kilometres(lat1: 52.0, lng1: 5.0, lat2: 53.0, lng2: 5.0), 0.01);
	}//end testKilometresOverTheEarthsSurface()
}//end class
