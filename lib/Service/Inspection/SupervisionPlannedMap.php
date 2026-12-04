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
 * @spec openspec/changes/supervision-plan-page/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use DateTimeImmutable;

/**
 * Number a month's planned inspections and place them at their case's address.
 *
 * @spec openspec/changes/supervision-plan-page/tasks.md#task-2
 */
class SupervisionPlannedMap {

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
	 * @spec openspec/changes/supervision-plan-page/tasks.md#task-2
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

		$features = [];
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

			$number = (count($features) + 1);
			$where  = trim((string)($inspection['location'] ?? ''));
			if ($where === '') {
				$where = (string)($point['address'] ?? '');
			}

			$row['markerNumber'] = $number;
			$row['label']        = trim($number.'. '.$where);
			$row['address']      = (string)($point['address'] ?? '');
			$features[]          = [
				'type'       => 'Feature',
				'geometry'   => ['type' => 'Point', 'coordinates' => [(float)$point['lng'], (float)$point['lat']]],
				'properties' => $row,
			];
		}//end foreach

		return [
			'type'     => 'FeatureCollection',
			'month'    => $monthKey,
			'total'    => count($planned),
			'placed'   => count($features),
			'features' => $features,
			'unplaced' => $unplaced,
		];
	}//end place()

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
	 * @spec openspec/changes/supervision-plan-page/tasks.md#task-2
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
	 * @spec openspec/changes/supervision-plan-page/tasks.md#task-2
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
