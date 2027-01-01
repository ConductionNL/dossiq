<?php

/**
 * The case type rows one queue read scores with, read once per request
 *
 * A queue asks for the thresholds of each case type its cases name. Every
 * case of a type asks for the same row, and a queue is a read, so nothing in
 * it changes a case type: each row is read once. Before scoring, the queue
 * primes the types its cases name in one search; an id that search does not
 * answer keeps its own read.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * Case type rows by register, schema and id, for the length of a request.
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */
final class QueueCaseTypeRows {
	use SearchesObjects;

	/**
	 * The rows read so far, by "register|schema|id"; null when the type does not exist.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $rows = [];

	/**
	 * A case type row, read once per request.
	 *
	 * @param object $objectService OpenRegister ObjectService.
	 * @param string $register      Register slug/id.
	 * @param string $schema        The case type schema.
	 * @param string $id            The case type id.
	 *
	 * @return array<string, mixed>|null The row, or null when absent.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function row(object $objectService, string $register, string $schema, string $id): ?array {
		$key = $register.'|'.$schema.'|'.$id;
		if (array_key_exists($key, $this->rows) === false) {
			$this->rows[$key] = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id);
		}

		return $this->rows[$key];
	}//end row()

	/**
	 * Read the named case types not read yet in one search.
	 *
	 * Ids the search does not answer (a slug, a type this reader cannot see, a
	 * failed search) are left for row() to read on their own.
	 *
	 * @param object             $objectService OpenRegister ObjectService.
	 * @param string             $register      Register slug/id.
	 * @param string             $schema        The case type schema ('' when none is configured).
	 * @param array<int, string> $ids           The case type ids the cases name ('' allowed).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	public function prime(object $objectService, string $register, string $schema, array $ids): void {
		$wanted = $this->unreadIds(prefix: $register.'|'.$schema.'|', ids: $ids);

		// No case type schema: nothing to read. One type is one read either way.
		if ($schema === '' || count($wanted) < 2) {
			return;
		}

		$filters = ['_ids' => $wanted, '_limit' => count($wanted)];
		try {
			$found = $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: $filters);
		} catch (\Throwable $e) {
			return;
		}

		$this->remember(answer: ['prefix' => $register.'|'.$schema.'|', 'rows' => $found], wanted: $wanted);
	}//end prime()

	/**
	 * The distinct, non-empty ids that are not read yet under this register and schema.
	 *
	 * @param string             $prefix The `register|schema|` key prefix.
	 * @param array<int, string> $ids    The case type ids.
	 *
	 * @return list<string> The ids still to read.
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	private function unreadIds(string $prefix, array $ids): array {
		return array_values(
			array_filter(
				array_unique(array_map('strval', $ids)),
				fn (string $id): bool => $id !== '' && array_key_exists($prefix.$id, $this->rows) === false
			)
		);
	}//end unreadIds()

	/**
	 * Keep the found rows that were asked for, by their key.
	 *
	 * @param array{prefix: string, rows: array<int, array<string, mixed>>} $answer The `register|schema|` key prefix and the rows the search answered.
	 * @param list<string>                                                  $wanted The ids asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
	 */
	private function remember(array $answer, array $wanted): void {
		foreach ($answer['rows'] as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			if (in_array($id, $wanted, true) === true) {
				$this->rows[$answer['prefix'].$id] = $row;
			}
		}
	}//end remember()
}//end class
