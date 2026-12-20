<?php

/**
 * The activities of a DSO intake record that no case type answers to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Dso;

/**
 * Reads the unmapped activities off integriq's mapped `dso_verzoek` (REQ-DSO-013, #3457).
 *
 * @spec openspec/specs/vth-dso-integration/spec.md
 */
final class DsoUnmappedActivities {

	/**
	 * What an activity without any name is called.
	 */
	private const UNNAMED = 'onbekende activiteit';

	/**
	 * The unmapped activities of a record, by name, in the record's order.
	 *
	 * Integriq marks each entry of `mappedActivities` with `mapped`. When no
	 * case type of the record resolves, every activity counts as unmapped.
	 *
	 * @param array<string, mixed> $record      The intake record.
	 * @param bool                 $nothingMaps Whether no case type of the record resolves.
	 *
	 * @return array<int, string> The names.
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 */
	public function named(array $record, bool $nothingMaps): array {
		$names = [];
		foreach ($this->entries(record: $record) as $entry) {
			if ($this->counts(entry: $entry, nothingMaps: $nothingMaps) === false) {
				continue;
			}

			$names[] = $this->nameOf(activity: $entry);
		}

		if ($names === [] && $this->flagsUnmapped(record: $record, nothingMaps: $nothingMaps) === true) {
			return [self::UNNAMED];
		}

		return $names;
	}//end named()

	/**
	 * Whether an entry counts as unmapped: every entry when nothing maps, else one marked `mapped: false`.
	 *
	 * @param mixed $entry       The activity entry.
	 * @param bool  $nothingMaps Whether no case type of the record resolves.
	 *
	 * @return bool True when the entry is unmapped.
	 */
	private function counts(mixed $entry, bool $nothingMaps): bool {
		if (is_array($entry) === false) {
			return false;
		}

		return $nothingMaps === true || ($entry['mapped'] ?? true) === false;
	}//end counts()

	/**
	 * Whether the record is unmapped as a whole, so it names the unnamed activity when no entry does.
	 *
	 * @param array<string, mixed> $record      The intake record.
	 * @param bool                 $nothingMaps Whether no case type of the record resolves.
	 *
	 * @return bool True when the record is unmapped.
	 */
	private function flagsUnmapped(array $record, bool $nothingMaps): bool {
		return $nothingMaps === true || ($record['activityUnmapped'] ?? false) === true;
	}//end flagsUnmapped()

	/**
	 * The record's activity entries: the mapped list, else the raw activities.
	 *
	 * @param array<string, mixed> $record The intake record.
	 *
	 * @return array<array-key, mixed>
	 */
	private function entries(array $record): array {
		foreach ([$record['mappedActivities'] ?? null, $record['activiteiten'] ?? null, $record['rawRequest']['activiteiten'] ?? null] as $list) {
			if (is_array($list) === true && $list !== []) {
				return $list;
			}
		}

		return [];
	}//end entries()

	/**
	 * The name an activity is told by.
	 *
	 * @param array<string, mixed> $activity The activity entry.
	 *
	 * @return string
	 */
	private function nameOf(array $activity): string {
		foreach (['activityName', 'naam', 'activityId', 'code', 'imowId'] as $key) {
			$value = trim((string)($activity[$key] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		return self::UNNAMED;
	}//end nameOf()
}//end class
