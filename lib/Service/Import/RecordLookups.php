<?php

/**
 * Dossiq record-import lookups
 *
 * A `recordImports` field may declare `lookup: {schema, field, register?}`:
 * its source value is a reference to another object, and the case takes that
 * object's field instead (a complaint's category uuid becomes the category's
 * name). This resolves every declared lookup on the source records before
 * they are mapped, reading each looked-up schema once.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Import;

/**
 * Resolves the declared lookups of a record import.
 *
 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
 */
class RecordLookups {

	/**
	 * The records with every declared lookup resolved: the record then carries
	 * the referenced object's `field` at the field's `from` in place of the reference.
	 *
	 * A reference that names no object, or an object without the field, leaves
	 * null at the path, so the case gets no value rather than a bare uuid. A
	 * listing that throws is not caught: the caller's run then reads as
	 * unreadable and nothing moves half-resolved.
	 *
	 * @param array<string, mixed>                                         $import  The declaration; its source register
	 *                                                                              is the default lookup register.
	 * @param array<int, array<string, mixed>>                             $records The source records.
	 * @param callable(string, string): array<int, array<string, mixed>> $list    Every row of a register's schema.
	 *
	 * @return array<int, array<string, mixed>> The records, resolved.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 */
	public function resolved(array $import, array $records, callable $list): array {
		foreach ((array)($import['fields'] ?? []) as $field) {
			$lookup = (array)($field['lookup'] ?? []);
			$from = (string)($field['from'] ?? '');
			if ($lookup === [] || $from === '' || str_contains($from, '.') === true) {
				continue;
			}

			$rows = $list(
				(string)($lookup['register'] ?? ($import['sourceRegister'] ?? '')),
				(string)($lookup['schema'] ?? '')
			);
			$table = $this->table(rows: $rows, wanted: (string)($lookup['field'] ?? 'name'));
			$records = $this->replaced(records: $records, from: $from, table: $table);
		}

		return $records;
	}//end resolved()

	/**
	 * Every reference in the records at `from` replaced by its looked-up value.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 * @param string                           $from    The top-level field holding the reference.
	 * @param array<string, mixed>             $table   The looked-up value per uuid and slug.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 */
	private function replaced(array $records, string $from, array $table): array {
		foreach ($records as $index => $record) {
			$reference = ($record[$from] ?? null);
			if (is_scalar($reference) === true) {
				$records[$index][$from] = ($table[trim((string)$reference)] ?? null);
			}
		}

		return $records;
	}//end replaced()

	/**
	 * One field of every row, keyed by the row's uuid and by its slug.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows of the looked-up schema.
	 * @param string                           $wanted The field to take.
	 *
	 * @return array<string, mixed> The field's value per uuid and slug; rows without it are left out.
	 */
	private function table(array $rows, string $wanted): array {
		$table = [];
		foreach ($rows as $row) {
			$value = ($row[$wanted] ?? null);
			if (is_scalar($value) === false || trim((string)$value) === '') {
				continue;
			}

			$keys = [(string)($row['id'] ?? ($row['@self']['id'] ?? ($row['uuid'] ?? ''))), (string)($row['@self']['slug'] ?? '')];
			foreach (array_filter($keys, static fn (string $key): bool => $key !== '') as $key) {
				$table[$key] = $value;
			}
		}

		return $table;
	}//end table()
}//end class
