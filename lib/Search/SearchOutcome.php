<?php

/**
 * Nextcloud's search results, asked of an instance.
 *
 * @category Search
 * @package  OCA\Dossiq\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Search;

use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * Builds the result a unified search provider answers.
 *
 * Nextcloud's `SearchResult` has a private constructor and static named
 * constructors, so the case search provider carried a class-level StaticAccess
 * suppression to call them. It asks this instance instead, and the static
 * calls live here, behind the one suppression left. Each method hands its
 * arguments through unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `SearchResult::complete()` and `::paginated()` are the only way Nextcloud's
 * search API builds a result; this class is the single place dossiq calls them.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class SearchOutcome {

	/**
	 * A result with no further page.
	 *
	 * @param string                   $name    The heading over the results.
	 * @param array<SearchResultEntry> $entries The results.
	 *
	 * @return SearchResult
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function complete(string $name, array $entries): SearchResult {
		return SearchResult::complete(name: $name, entries: $entries);
	}//end complete()

	/**
	 * A result the reader may ask the next page of, from the cursor on.
	 *
	 * @param string                   $name    The heading over the results.
	 * @param array<SearchResultEntry> $entries The results.
	 * @param int|string               $cursor  Where the next page starts.
	 *
	 * @return SearchResult
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function paginated(string $name, array $entries, int|string $cursor): SearchResult {
		return SearchResult::paginated(name: $name, entries: $entries, cursor: $cursor);
	}//end paginated()
}//end class
