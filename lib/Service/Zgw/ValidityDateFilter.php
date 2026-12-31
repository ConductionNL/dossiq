<?php

/**
 * Dossiq ZGW validity date filter
 *
 * The Catalogi API lists only the types valid on a date when a client asks
 * with `datumGeldigheid`. Split out of ZtcController (method-decomposition 8i).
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
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

/**
 * Keeps the results that are valid on a date.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
class ValidityDateFilter {
	/**
	 * Filter a list of ZTC results by datumGeldigheid (date validity).
	 *
	 * Returns only items where beginGeldigheid <= datumGeldigheid and
	 * (eindeGeldigheid >= datumGeldigheid or eindeGeldigheid is absent).
	 *
	 * @param array $results The array of outbound-mapped result items.
	 * @param string $date The validity date in Y-m-d format.
	 *
	 * @return array The filtered results (re-indexed).
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function keep(array $results, string $date): array {
		$filtered = [];
		foreach ($results as $item) {
			if ($this->isValidOn(item: $item, date: $date) === true) {
				$filtered[] = $item;
			}
		}

		return $filtered;
	}//end keep()

	/**
	 * Whether one item is valid on the date: begun on or before it and not ended before it.
	 *
	 * The outbound-mapped item speaks ZGW (ZgwWireNames); a mapping stored before that
	 * fix still says startValidity / endValidity until the repair runs.
	 *
	 * @param array  $item The outbound-mapped result item.
	 * @param string $date The validity date in Y-m-d format.
	 *
	 * @return bool True when the item is valid on the date.
	 */
	private function isValidOn(array $item, string $date): bool {
		$start = $item['beginGeldigheid'] ?? ($item['startValidity'] ?? null);
		$end = $item['eindeGeldigheid'] ?? ($item['endValidity'] ?? null);

		// BeginGeldigheid, if set, must be <= datumGeldigheid; eindeGeldigheid, if set, >= it.
		return ($this->isGiven(value: $start) === false || $start <= $date)
			&& ($this->isGiven(value: $end) === false || $end >= $date);
	}//end isValidOn()

	/**
	 * Whether a date value is present and not empty.
	 *
	 * @param mixed $value The date value.
	 *
	 * @return bool True when the value is set.
	 */
	private function isGiven(mixed $value): bool {
		return $value !== null && $value !== '';
	}//end isGiven()
}//end class
