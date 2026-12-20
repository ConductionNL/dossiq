<?php

/**
 * The route clusters of the planned-inspection map: numbered features and a summary per cluster.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

/**
 * Number a month's clustered inspections and describe the route through each cluster.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
class SupervisionClusterRoutes {

	/**
	 * Number the placed inspections cluster by cluster, and describe each cluster.
	 *
	 * @param list<list<array<string, mixed>>> $groups The clusters.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} The features and the clusters:
	 *         `number`, `count`, `first`, `last`, `streets`, `categories`, `days`, `inspectors` and `km`
	 *         (the route through its addresses in number order).
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function number(array $groups): array {
		$features = [];
		$clusters = [];
		foreach ($groups as $index => $group) {
			$first      = (count($features) + 1);
			$features   = array_merge($features, self::groupFeatures(group: $group, first: $first, cluster: ($index + 1)));
			$clusters[] = $this->clusterSummary(group: $group, number: ($index + 1), first: $first);
		}

		return [$features, $clusters];
	}//end number()

	/**
	 * The map features of one cluster, numbered on from the clusters before it.
	 *
	 * @param list<array<string, mixed>> $group   The cluster's rows, in date order.
	 * @param int                        $first   The number of its first feature.
	 * @param int                        $cluster The cluster's number.
	 *
	 * @return list<array<string, mixed>> The features.
	 */
	private static function groupFeatures(array $group, int $first, int $cluster): array {
		$features = [];
		foreach ($group as $at => $row) {
			$features[] = self::feature(row: ($row + ['cluster' => $cluster]), number: ($first + $at));
		}

		return $features;
	}//end groupFeatures()

	/**
	 * One numbered map feature.
	 *
	 * @param array<string, mixed> $row    The placed row, with its `cluster`.
	 * @param int                  $number The marker number.
	 *
	 * @return array<string, mixed> The GeoJSON feature.
	 */
	private static function feature(array $row, int $number): array {
		return [
			'type'       => 'Feature',
			'geometry'   => ['type' => 'Point', 'coordinates' => [$row['lng'], $row['lat']]],
			'properties' => [
				'caseId'       => $row['caseId'],
				'category'     => $row['category'],
				'scheduledAt'  => $row['scheduledAt'],
				'markerNumber' => $number,
				'label'        => trim($number.'. '.$row['where']),
				'address'      => $row['address'],
				'cluster'      => $row['cluster'],
			],
		];
	}//end feature()

	/**
	 * Describe one cluster.
	 *
	 * @param list<array<string, mixed>> $group  The cluster's rows, in date order.
	 * @param int                        $number The cluster's number.
	 * @param int                        $first  The number of its first feature.
	 *
	 * @return array<string, mixed> `number`, `count`, `first`, `last`, `streets`, `categories`, `days`, `inspectors` and `km`.
	 */
	private function clusterSummary(array $group, int $number, int $first): array {
		return [
			'number'     => $number,
			'count'      => count($group),
			'first'      => $first,
			'last'       => ($first + count($group) - 1),
			'streets'    => self::distinct(values: array_map(static fn (array $row): string => self::streetOf(where: $row['where']), $group)),
			'categories' => self::distinct(values: array_column($group, 'category')),
			'days'       => count(self::distinct(values: array_map(static fn (array $row): string => substr($row['scheduledAt'], 0, 10), $group))),
			'inspectors' => count(self::distinct(values: array_column($group, 'inspector'))),
			'km'         => round($this->routeKilometres(group: $group), 1),
		];
	}//end clusterSummary()

	/**
	 * The length of the route through a cluster's addresses, in number order.
	 *
	 * @param list<array<string, mixed>> $group The cluster's rows, in date order.
	 *
	 * @return float The kilometres.
	 */
	private function routeKilometres(array $group): float {
		$km       = 0.0;
		$previous = null;
		foreach ($group as $row) {
			if ($previous !== null) {
				$km += $this->kilometres(lat1: $previous['lat'], lng1: $previous['lng'], lat2: $row['lat'], lng2: $row['lng']);
			}

			$previous = $row;
		}

		return $km;
	}//end routeKilometres()

	/**
	 * The street of an address in words: "Molenweg 4" is Molenweg.
	 *
	 * @param string $where The address.
	 *
	 * @return string The street, or the whole text when it names no number.
	 */
	private static function streetOf(string $where): string {
		if (preg_match('/^(.*?\D)\s*\d.*$/u', trim($where), $match) === 1) {
			return trim($match[1], " \t,");
		}

		return trim($where);
	}//end streetOf()

	/**
	 * The non-empty values, once each, in their first order.
	 *
	 * @param list<string> $values The values.
	 *
	 * @return list<string> The distinct values.
	 */
	private static function distinct(array $values): array {
		return array_values(array_unique(array_filter($values, static fn (string $value): bool => $value !== '')));
	}//end distinct()

	/**
	 * The distance between two points over the earth's surface, in kilometres.
	 *
	 * @param float $lat1 First latitude.
	 * @param float $lng1 First longitude.
	 * @param float $lat2 Second latitude.
	 * @param float $lng2 Second longitude.
	 *
	 * @return float The distance.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function kilometres(float $lat1, float $lng1, float $lat2, float $lng2): float {
		$dLat = deg2rad($lat2 - $lat1);
		$dLng = deg2rad($lng2 - $lng1);
		$a    = (sin($dLat / 2.0) ** 2.0) + (cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2.0) ** 2.0));

		return 6371.0 * 2.0 * atan2(sqrt($a), sqrt(1.0 - $a));
	}//end kilometres()
}//end class
