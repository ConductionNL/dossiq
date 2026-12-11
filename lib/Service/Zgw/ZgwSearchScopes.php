<?php

/**
 * Dossiq ZGW search scopes: reads the scope off a ZGW mapping.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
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

namespace OCA\Dossiq\Service\Zgw;

/**
 * Reads a searchable {@see ZgwSearchScope} off a stored ZGW mapping.
 *
 * A stateless reader: it holds nothing, so callers build it with `new` where
 * they ask. It is the one place that says whether a mapping's register and
 * schema survive `ObjectService::buildSearchQuery()`'s `(int)` cast; see
 * {@see ZgwSearchScope} for why a scope that does not must never be searched.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class ZgwSearchScopes {
	/**
	 * Read a searchable scope off a ZGW mapping configuration.
	 *
	 * @param array<string, mixed>|null $mappingConfig The stored ZGW mapping, or null.
	 *
	 * @return ZgwSearchScope|null The scope, or null when it cannot be searched.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function ofMapping(?array $mappingConfig): ?ZgwSearchScope {
		if ($mappingConfig === null) {
			return null;
		}

		$register = $this->toObjectStoreId(reference: ($mappingConfig['sourceRegister'] ?? null));
		$schema = $this->toObjectStoreId(reference: ($mappingConfig['sourceSchema'] ?? null));
		if ($register === null || $schema === null) {
			return null;
		}

		return new ZgwSearchScope(register: $register, schema: $schema);
	}//end ofMapping()

	/**
	 * Whether a ZGW mapping can be searched at all.
	 *
	 * @param array<string, mixed>|null $mappingConfig The stored ZGW mapping, or null.
	 *
	 * @return bool True when both references survive `buildSearchQuery()`'s int cast.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function isSearchable(?array $mappingConfig): bool {
		return $this->ofMapping(mappingConfig: $mappingConfig) !== null;
	}//end isSearchable()

	/**
	 * Coerce one register/schema reference to the id a search will really use.
	 *
	 * Only a positive-integer reference survives `buildSearchQuery()`. A slug,
	 * a uuid, the empty string, `null` and `"0"` all arrive at the mapper as
	 * `0`, which resolves to no register and no schema.
	 *
	 * @param mixed $reference The stored reference.
	 *
	 * @return int|null The id, or null when the reference is not searchable.
	 */
	private function toObjectStoreId(mixed $reference): ?int {
		if (is_int($reference) === true) {
			if ($reference > 0) {
				return $reference;
			}

			return null;
		}

		if (is_string($reference) === false) {
			return null;
		}

		$trimmed = trim($reference);
		if ($trimmed === '' || ctype_digit($trimmed) === false) {
			return null;
		}

		$id = (int)$trimmed;
		if ($id <= 0) {
			return null;
		}

		return $id;
	}//end toObjectStoreId()
}//end class
