<?php

/**
 * The inspections planned for a month, read and placed for the plan page's map.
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
use OCP\IL10N;

/**
 * Read a month's planned inspections, place them at their case's address and word the clusters.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
 */
final class SupervisionPlannedMapRead {

	/**
	 * Constructor.
	 *
	 * @param SupervisionPlanReader $reader The plan, its inspections and the cases' locations.
	 * @param IL10N                 $l10n   The reader's language, for the cluster words.
	 * @param SupervisionPlannedMap $map    Places the inspections.
	 */
	public function __construct(
		private readonly SupervisionPlanReader $reader,
		private readonly IL10N $l10n,
		private readonly SupervisionPlannedMap $map=new SupervisionPlannedMap(),
	) {
	}//end __construct()

	/**
	 * The map of the asked month: `month` (Y-m), else the coming month.
	 *
	 * Without a plan for that month's year the map is empty, not a refusal.
	 *
	 * @param string $asked The asked month, Y-m; anything else means the coming month.
	 *
	 * @return array{status: int, map?: array<string, mixed>} FOUND with the map, or the reader's refusal status.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function read(string $asked): array {
		$month = self::monthOf(asked: $asked);
		$plan = $this->planOf(month: $month);
		if ($plan['status'] === SupervisionPlanReader::NOT_FOUND) {
			return $this->found(map: $this->map->place(inspections: [], categories: [], locations: [], month: $month));
		}

		if ($plan['status'] !== SupervisionPlanReader::FOUND) {
			return ['status' => $plan['status']];
		}

		return $this->found(map: $this->wordedMap(read: $plan, month: $month));
	}//end read()

	/**
	 * A found answer around a map.
	 *
	 * @param array<string, mixed> $map The map.
	 *
	 * @return array{status: int, map: array<string, mixed>} The answer.
	 */
	private function found(array $map): array {
		return ['status' => SupervisionPlanReader::FOUND, 'map' => $map];
	}//end found()

	/**
	 * The plan of the month's year, read with its inspections.
	 *
	 * @param DateTimeImmutable $month The month shown.
	 *
	 * @return array<string, mixed> The reader's answer: its status, and the plan when found.
	 */
	private function planOf(DateTimeImmutable $month): array {
		$found = $this->reader->idForYear(year: (int)$month->format('Y'));
		if ($found['status'] !== SupervisionPlanReader::FOUND) {
			return $found;
		}

		return $this->reader->read(id: (string)($found['id'] ?? ''), withInspections: true);
	}//end planOf()

	/**
	 * The map of one read plan, with its cluster names in words.
	 *
	 * @param array<string, mixed> $read  The plan as the reader returned it.
	 * @param DateTimeImmutable    $month The month shown.
	 *
	 * @return array<string, mixed> The map.
	 */
	private function wordedMap(array $read, DateTimeImmutable $month): array {
		$inspections = ($read['inspections'] ?? []);
		$categories  = ($read['categories'] ?? []);
		$map         = $this->map->place(
			inspections: $inspections,
			categories: $categories,
			locations: $this->locations(inspections: $inspections, categories: $categories, month: $month),
			month: $month
		);

		return (new SupervisionClusterWords(l10n: $this->l10n))->wordMap(map: $map);
	}//end wordedMap()

	/**
	 * The points of the cases whose inspections have no place of their own.
	 *
	 * @param list<array<string, mixed>> $inspections The plan's inspections.
	 * @param list<array<string, mixed>> $categories  The plan's categories.
	 * @param DateTimeImmutable          $month       The month shown.
	 *
	 * @return array<string, mixed> The point per case id.
	 */
	private function locations(array $inspections, array $categories, DateTimeImmutable $month): array {
		$caseIds = array_column(
			$this->map->place(inspections: $inspections, categories: $categories, locations: [], month: $month)['unplaced'],
			'caseId'
		);
		$points  = [];
		foreach ($this->reader->locationsOfCases(caseIds: $caseIds) as $caseId => $records) {
			$point = $this->map->pointOf(records: $records);
			if ($point !== null) {
				$points[(string)$caseId] = $point;
			}
		}

		return $points;
	}//end locations()

	/**
	 * The asked month (Y-m) as its first day, else the first day of the coming month.
	 *
	 * @param string $asked The asked month.
	 *
	 * @return DateTimeImmutable The month's first day, midnight.
	 */
	private static function monthOf(string $asked): DateTimeImmutable {
		if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $asked) === 1) {
			return new DateTimeImmutable($asked.'-01');
		}

		return (new DateTimeImmutable('first day of next month'))->setTime(0, 0);
	}//end monthOf()
}//end class
