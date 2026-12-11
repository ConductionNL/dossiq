<?php

/**
 * The planned inspections of one month, placed at their case's address.
 *
 * Board DqSupervisionPlan, "Inspecties op de kaart": the inspections planned
 * for the coming month, numbered in date order, each at the address point of
 * its case from the BAG (the case-location the case carries). An inspection
 * has no coordinates of its own until it is visited (`gpsLocation`), so the
 * case's location stands in for it. One without such a location is not put
 * on the map: it is listed apart, so the address can be completed.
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

use DateTimeImmutable;

/**
 * Number a month's planned inspections and place them at their case's address.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
class SupervisionPlannedMap {

	/**
	 * How many route clusters the board proposes.
	 */
	private const CLUSTERS = 3;

	/**
	 * The map answer for one month.
	 *
	 * @param list<array<string, mixed>>               $inspections The plan's field inspections.
	 * @param list<array<string, mixed>>               $categories  The plan's categories, for their names.
	 * @param array<string, array<string, mixed>>      $locations   Per case id: `lat`, `lng` and `address`.
	 * @param DateTimeImmutable                        $month       Any day of the month to show.
	 *
	 * @return array<string, mixed> A GeoJSON FeatureCollection of the placed inspections (each with
	 *                              `markerNumber` and `label`), plus `month` (Y-m), `total` (planned
	 *                              that month), `placed` and `unplaced` (rows without an address point).
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function place(array $inspections, array $categories, array $locations, DateTimeImmutable $month): array {
		$monthKey = $month->format('Y-m');
		$names    = $this->categoryNames(categories: $categories);
		$planned  = array_values(
			array_filter(
				$inspections,
				static fn (array $inspection): bool => self::isOpen(inspection: $inspection) === true
					&& str_starts_with((string)($inspection['scheduledAt'] ?? ''), $monthKey) === true
			)
		);
		usort(
			$planned,
			static fn (array $a, array $b): int => [(string)($a['scheduledAt'] ?? ''), (string)($a['location'] ?? '')]
				<=> [(string)($b['scheduledAt'] ?? ''), (string)($b['location'] ?? '')]
		);

		$placed   = [];
		$unplaced = [];
		foreach ($planned as $inspection) {
			$caseId = self::caseIdOf(reference: (string)($inspection['caseRef'] ?? ''));
			$point  = ($locations[$caseId] ?? null);
			$row    = [
				'caseId'      => $caseId,
				'category'    => ($names[(string)($inspection['planCategory'] ?? '')] ?? ''),
				'scheduledAt' => (string)($inspection['scheduledAt'] ?? ''),
			];
			if ($point === null) {
				$row['label'] = trim((string)($inspection['location'] ?? ''));
				$unplaced[]   = $row;
				continue;
			}

			$where = trim((string)($inspection['location'] ?? ''));
			if ($where === '') {
				$where = (string)($point['address'] ?? '');
			}

			$row['where']     = $where;
			$row['address']   = (string)($point['address'] ?? '');
			$row['inspector'] = trim((string)($inspection['inspectorRef'] ?? ''));
			$row['lat']       = (float)$point['lat'];
			$row['lng']       = (float)$point['lng'];
			$placed[]         = $row;
		}//end foreach

		[$features, $clusters] = $this->numberByCluster(groups: $this->clustersOf(rows: $placed));

		return [
			'type'     => 'FeatureCollection',
			'month'    => $monthKey,
			'total'    => count($planned),
			'placed'   => count($features),
			'features' => $features,
			'clusters' => $clusters,
			'unplaced' => $unplaced,
		];
	}//end place()

	/**
	 * The placed inspections grouped into at most three clusters of nearby addresses, for a route per cluster.
	 *
	 * K-means over the address points, seeded with the earliest inspection and then
	 * each time the point farthest from the seeds so far, so the same month always
	 * gives the same clusters. A cluster comes in the order of its earliest date.
	 *
	 * @param list<array<string, mixed>> $rows The placed rows, in date order.
	 *
	 * @return list<list<array<string, mixed>>> The clusters, each in date order.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function clustersOf(array $rows): array {
		$k = min(self::CLUSTERS, count($rows));
		if ($k === 0) {
			return [];
		}

		$centres  = $this->seedCentres(rows: $rows, k: $k);
		$assigned = [];
		for ($round = 0; $round < 20; $round++) {
			$next = [];
			foreach ($rows as $index => $row) {
				$next[$index] = $this->nearestCentre(row: $row, centres: $centres);
			}

			if ($next === $assigned) {
				break;
			}

			$assigned = $next;
			$centres  = $this->recentred(rows: $rows, assigned: $assigned, centres: $centres);
		}

		$groups = [];
		foreach ($rows as $index => $row) {
			$groups[$assigned[$index]][] = $row;
		}

		usort($groups, static fn (array $a, array $b): int => $a[0]['scheduledAt'] <=> $b[0]['scheduledAt']);

		return $groups;
	}//end clustersOf()

	/**
	 * The first centres: the earliest inspection, then each time the point farthest from the seeds so far.
	 *
	 * @param list<array<string, mixed>> $rows The placed rows, in date order.
	 * @param int                        $k    How many centres, at least one and at most the number of rows.
	 *
	 * @return list<array{0: float, 1: float}> The centres, as latitude and longitude.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function seedCentres(array $rows, int $k): array {
		$centres = [[$rows[0]['lat'], $rows[0]['lng']]];
		for ($seeded = 1; $seeded < $k; $seeded++) {
			$far  = 0;
			$best = -1.0;
			foreach ($rows as $index => $row) {
				$near = min($this->distancesTo(row: $row, centres: $centres));
				if ($near > $best) {
					$best = $near;
					$far  = $index;
				}
			}

			$centres[] = [$rows[$far]['lat'], $rows[$far]['lng']];
		}

		return $centres;
	}//end seedCentres()

	/**
	 * The index of the centre nearest to a row; the first of equals.
	 *
	 * @param array<string, mixed>            $row     The row.
	 * @param list<array{0: float, 1: float}> $centres The centres.
	 *
	 * @return int The centre's index.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function nearestCentre(array $row, array $centres): int {
		$distances = $this->distancesTo(row: $row, centres: $centres);

		return (int)array_search(min($distances), $distances, true);
	}//end nearestCentre()

	/**
	 * The kilometres from a row to each centre, in centre order.
	 *
	 * @param array<string, mixed>            $row     The row.
	 * @param list<array{0: float, 1: float}> $centres The centres.
	 *
	 * @return list<float> The distances.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function distancesTo(array $row, array $centres): array {
		return array_map(fn (array $c): float => $this->kilometres(lat1: $row['lat'], lng1: $row['lng'], lat2: $c[0], lng2: $c[1]), $centres);
	}//end distancesTo()

	/**
	 * Each centre moved to the mean of the rows assigned to it; a centre nobody is assigned to stays.
	 *
	 * @param list<array<string, mixed>>      $rows     The rows.
	 * @param array<int, int>                 $assigned The centre index per row index.
	 * @param list<array{0: float, 1: float}> $centres  The centres.
	 *
	 * @return list<array{0: float, 1: float}> The centres, moved.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function recentred(array $rows, array $assigned, array $centres): array {
		$membersOf = [];
		foreach ($rows as $index => $row) {
			$membersOf[$assigned[$index]][] = $row;
		}

		foreach (array_keys($centres) as $c) {
			$members = ($membersOf[$c] ?? []);
			if ($members !== []) {
				$size = (float)count($members);
				$centres[$c] = [(float)array_sum(array_column($members, 'lat')) / $size, (float)array_sum(array_column($members, 'lng')) / $size];
			}
		}

		return $centres;
	}//end recentred()

	/**
	 * Number the placed inspections cluster by cluster, and describe each cluster.
	 *
	 * @param list<list<array<string, mixed>>> $groups The clusters.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} The features and the clusters:
	 *         `number`, `count`, `first`, `last`, `streets`, `categories`, `days`, `inspectors` and `km`
	 *         (the route through its addresses in number order).
	 */
	private function numberByCluster(array $groups): array {
		$features = [];
		$clusters = [];
		foreach ($groups as $index => $group) {
			$first = (count($features) + 1);
			$km    = 0.0;
			foreach ($group as $at => $row) {
				$number = (count($features) + 1);
				if ($at > 0) {
					$km += $this->kilometres(lat1: $group[($at - 1)]['lat'], lng1: $group[($at - 1)]['lng'], lat2: $row['lat'], lng2: $row['lng']);
				}

				$properties = [
					'caseId'       => $row['caseId'],
					'category'     => $row['category'],
					'scheduledAt'  => $row['scheduledAt'],
					'markerNumber' => $number,
					'label'        => trim($number.'. '.$row['where']),
					'address'      => $row['address'],
					'cluster'      => ($index + 1),
				];
				$features[] = [
					'type'       => 'Feature',
					'geometry'   => ['type' => 'Point', 'coordinates' => [$row['lng'], $row['lat']]],
					'properties' => $properties,
				];
			}

			$clusters[] = [
				'number'     => ($index + 1),
				'count'      => count($group),
				'first'      => $first,
				'last'       => count($features),
				'streets'    => self::distinct(values: array_map(static fn (array $row): string => self::streetOf(where: $row['where']), $group)),
				'categories' => self::distinct(values: array_column($group, 'category')),
				'days'       => count(self::distinct(values: array_map(static fn (array $row): string => substr($row['scheduledAt'], 0, 10), $group))),
				'inspectors' => count(self::distinct(values: array_column($group, 'inspector'))),
				'km'         => round($km, 1),
			];
		}//end foreach

		return [$features, $clusters];
	}//end numberByCluster()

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
	 */
	private function kilometres(float $lat1, float $lng1, float $lat2, float $lng2): float {
		$dLat = deg2rad($lat2 - $lat1);
		$dLng = deg2rad($lng2 - $lng1);
		$a    = (sin($dLat / 2.0) ** 2.0) + (cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2.0) ** 2.0));

		return 6371.0 * 2.0 * atan2(sqrt($a), sqrt(1.0 - $a));
	}//end kilometres()

	/**
	 * The address point of a case from its case-location records.
	 *
	 * A location with a BAG address designation is preferred; a location
	 * without usable coordinates (none, or exactly 0,0) is not one.
	 *
	 * @param list<array<string, mixed>> $records The case-location records of one case.
	 *
	 * @return array<string, mixed>|null `lat`, `lng` and `address`, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function pointOf(array $records): ?array {
		$best = null;
		foreach ($records as $record) {
			$lat = ($record['latitude'] ?? null);
			$lng = ($record['longitude'] ?? null);
			if (is_numeric($lat) === false || is_numeric($lng) === false || ((float)$lat === 0.0 && (float)$lng === 0.0)) {
				continue;
			}

			$point = ['lat' => (float)$lat, 'lng' => (float)$lng, 'address' => trim((string)($record['formattedAddress'] ?? ''))];
			if (trim((string)($record['addressDesignationId'] ?? '')) !== '') {
				return $point;
			}

			$best ??= $point;
		}

		return $best;
	}//end pointOf()

	/**
	 * The case id a `caseRef` names: the uuid itself, or the last segment of a URI.
	 *
	 * @param string $reference The reference.
	 *
	 * @return string The id, '' for none.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public static function caseIdOf(string $reference): string {
		$reference = rtrim(trim($reference), '/');
		$slash     = strrpos($reference, '/');
		if ($slash === false) {
			return $reference;
		}

		return substr($reference, ($slash + 1));
	}//end caseIdOf()

	/**
	 * Whether an inspection is still to be done: neither completed nor cancelled.
	 *
	 * @param array<string, mixed> $inspection The inspection.
	 *
	 * @return bool True while it is open.
	 */
	private static function isOpen(array $inspection): bool {
		return trim((string)($inspection['completedAt'] ?? '')) === '' && trim((string)($inspection['cancelledAt'] ?? '')) === '';
	}//end isOpen()

	/**
	 * Category name per category id.
	 *
	 * @param list<array<string, mixed>> $categories The categories.
	 *
	 * @return array<string, string> The names.
	 */
	private function categoryNames(array $categories): array {
		$names = [];
		foreach ($categories as $category) {
			$self = [];
			if (is_array($category['@self'] ?? null) === true) {
				$self = $category['@self'];
			}

			$id   = (string)($category['id'] ?? ($self['id'] ?? ($category['uuid'] ?? '')));
			if ($id !== '') {
				$names[$id] = (string)($category['name'] ?? '');
			}
		}

		return $names;
	}//end categoryNames()
}//end class
