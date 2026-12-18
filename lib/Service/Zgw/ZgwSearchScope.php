<?php

/**
 * Dossiq ZGW search scope.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use InvalidArgumentException;

/**
 * Whether a ZGW mapping's register and schema can actually be searched.
 *
 * 🔴 A SEARCH SCOPE OPENREGISTER CANNOT RESOLVE ANSWERS EXACTLY LIKE AN EMPTY
 * REGISTER. `ObjectService::buildSearchQuery()` writes `@self.register` and
 * `@self.schema` with a hard `(int)` cast, so a slug, a uuid or the empty
 * string all become `0`. `MagicMapper::searchObjectsPaginated()` then takes the
 * single-schema branch (`0` is not null), fails to load register or schema `0`,
 * logs one warning and returns `['results' => [], 'total' => 0]`. The caller
 * gets a well-formed page saying there is nothing there.
 *
 * The same two values are slug-tolerant on the WRITE side: `saveObject()` and
 * `find()` take `Register|Schema|string|int`, resolve a slug, and throw when
 * they cannot. So one unresolved mapping makes writes fail loudly and reads
 * answer "none", which is the asymmetry that hides it.
 *
 * A dossiq ZGW mapping stores numeric ids ({@see \OCA\Dossiq\Service\Settings\SchemaKeyReconciler}),
 * but `sourceSchema` is written from the `<x>_schema` setting AT THE MOMENT the
 * mapping is first created, so a mapping written before its schema was imported
 * keeps an empty `sourceSchema` for the life of the instance
 * ({@see \OCA\Dossiq\Repair\LoadDefaultZgwMappings::healEmptySourceSchemas()}
 * heals only the ones whose default now resolves).
 *
 * {@see ZgwSearchScopes} is the one place that says whether a mapping's scope
 * is searchable; this value object is the scope it answers. Callers whose
 * "no rows" answer drives a deletion, a write or a permission decision ask it
 * first and refuse rather than act on a zero they cannot trust.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
final class ZgwSearchScope {
	/**
	 * Constructor.
	 *
	 * Read a scope off a stored mapping with {@see ZgwSearchScopes::ofMapping()},
	 * which refuses a mapping that cannot be searched. Built directly, the two
	 * ids must already be the positive ids a search will use.
	 *
	 * @param int $register The resolved register id.
	 * @param int $schema   The resolved schema id.
	 *
	 * @throws InvalidArgumentException When either id is not positive.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		public readonly int $register,
		public readonly int $schema,
	) {
		if ($register <= 0 || $schema <= 0) {
			throw new InvalidArgumentException('A ZGW search scope needs a positive register and schema id.');
		}
	}//end __construct()
}//end class
