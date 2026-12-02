<?php

/**
 * The status uuid keys of a case type's `portalStatusActions`.
 *
 * Portaliq reads `portalStatusActions` by the uuid of the status a case is in.
 * A shipped case type or an example set cannot know those uuids, so a case
 * type may name a status by its role (`in-progress`) or by its name
 * (`In behandeling`). This adds, beside each such key, the same entry under
 * the uuid of the status it names. The key as written stays, so a declaration
 * reads back as it was written.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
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
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

/**
 * Keys each status action by the uuid of the status its key names.
 *
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */
final class StatusActionKeys {

	/**
	 * The actions with a uuid key added for every key that names a status by role or name.
	 *
	 * A key that is already the uuid of one of the statuses is left as it is.
	 * A role wins over a name; of two statuses with the same role the one with
	 * the lowest `order` is meant. A key that names no status adds nothing.
	 *
	 * @param array<int|string, mixed>         $actions  The case type's `portalStatusActions`.
	 * @param array<int, array<string, mixed>> $statuses The case type's status rows.
	 *
	 * @return array<int|string, mixed> The actions, with the uuid keys.
	 *
	 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
	 */
	public function keyed(array $actions, array $statuses): array {
		$ids = $this->idsOf(statuses: $statuses);
		$keyed = $actions;
		foreach ($actions as $key => $entry) {
			$key = (string)$key;
			if (isset($ids[$key]) === true || is_array($entry) === false) {
				continue;
			}

			$id = $this->statusNamedBy(key: $key, statuses: $statuses);
			if ($id !== '') {
				$keyed[$id] = $entry;
			}
		}

		return $keyed;
	}//end keyed()

	/**
	 * The uuids of the statuses, as keys.
	 *
	 * @param array<int, array<string, mixed>> $statuses The status rows.
	 *
	 * @return array<string, true>
	 */
	private function idsOf(array $statuses): array {
		$ids = [];
		foreach ($statuses as $status) {
			$id = $this->idOf(status: $status);
			if ($id !== '') {
				$ids[$id] = true;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * The uuid of the status a key names by role, else by name, or ''.
	 *
	 * @param string                           $key      The key as written.
	 * @param array<int, array<string, mixed>> $statuses The status rows.
	 *
	 * @return string
	 */
	private function statusNamedBy(string $key, array $statuses): string {
		$wanted = mb_strtolower(trim($key));
		if ($wanted === '') {
			return '';
		}

		$byRole = $this->lowestOrder(
			statuses: array_filter(
				$statuses,
				static fn (array $status): bool => mb_strtolower(trim((string)($status['role'] ?? ''))) === $wanted
			)
		);
		if ($byRole !== '') {
			return $byRole;
		}

		return $this->lowestOrder(
			statuses: array_filter(
				$statuses,
				fn (array $status): bool => in_array($wanted, $this->namesOf(status: $status), true)
			)
		);
	}//end statusNamedBy()

	/**
	 * The uuid of the status with the lowest `order`, or '' when there is none.
	 *
	 * @param array<int|string, array<string, mixed>> $statuses The matching status rows.
	 *
	 * @return string
	 */
	private function lowestOrder(array $statuses): string {
		$best = '';
		$bestOrder = null;
		foreach ($statuses as $status) {
			$id = $this->idOf(status: $status);
			$order = (int)($status['order'] ?? 0);
			if ($id !== '' && ($bestOrder === null || $order < $bestOrder)) {
				$best = $id;
				$bestOrder = $order;
			}
		}

		return $best;
	}//end lowestOrder()

	/**
	 * A status's names in every language it carries, lower case.
	 *
	 * @param array<string, mixed> $status The status row.
	 *
	 * @return array<int, string>
	 */
	private function namesOf(array $status): array {
		$name = ($status['name'] ?? null);
		$values = [$name];
		if (is_array($name) === true) {
			$values = array_values($name);
		}

		$names = [];
		foreach ($values as $value) {
			if (is_string($value) === true && trim($value) !== '') {
				$names[] = mb_strtolower(trim($value));
			}
		}

		return $names;
	}//end namesOf()

	/**
	 * A status row's uuid.
	 *
	 * @param array<string, mixed> $status The status row.
	 *
	 * @return string
	 */
	private function idOf(array $status): string {
		return trim((string)($status['id'] ?? ($status['uuid'] ?? '')));
	}//end idOf()
}//end class
