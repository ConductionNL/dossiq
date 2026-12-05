<?php

/**
 * Dossiq DeclaredRows.
 *
 * Looks up a declared portal collection or action by its id.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The declared collections or actions of a portal contribution, looked up by id.
 * A stateless reader: it reads no store, so callers build it with `new`.
 *
 * Moved off {@see PortalPages}, which was over its complexity ceiling
 * (method-decomposition 8pp1).
 *
 * @spec openspec/specs/portal-contribution/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DeclaredRows {
	/**
	 * Whether a declared row with this id is there.
	 *
	 * @param array<int, array<string, mixed>> $rows The collections or actions.
	 * @param string                           $id   The id to look for.
	 *
	 * @return bool True when it is declared.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function declares(array $rows, string $id): bool {
		foreach ($rows as $row) {
			if ((string)($row['id'] ?? '') === $id) {
				return true;
			}
		}

		return false;
	}//end declares()

	/**
	 * The schema one collection reads, or '' when it is not there.
	 *
	 * @param array<int, array<string, mixed>> $collections The collections.
	 * @param string                           $id          The collection id.
	 *
	 * @return string The schema.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function schemaOf(array $collections, string $id): string {
		foreach ($collections as $collection) {
			if ((string)($collection['id'] ?? '') === $id) {
				return (string)($collection['schema'] ?? '');
			}
		}

		return '';
	}//end schemaOf()
}//end class
