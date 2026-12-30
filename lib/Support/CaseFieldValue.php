<?php

/**
 * Reads one field of a case: the case's own field, else its answered property.
 *
 * A case-type question is answered into the case's `properties` list as
 * `{name, value}`; a field the schema carries sits on the case itself. A
 * reader that does not care which asks here.
 *
 * @category Support
 * @package  OCA\Dossiq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Support;

/**
 * One field of a case, on the case or in its answered properties.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */
final class CaseFieldValue {

	/**
	 * The field's value on the case, or in its answered properties.
	 *
	 * @param array<string, mixed> $case  The case.
	 * @param string               $field The field name.
	 *
	 * @return mixed The value, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
	 */
	public function valueOf(array $case, string $field): mixed {
		if (isset($case[$field]) === true) {
			return $case[$field];
		}

		$entries = ($case['properties'] ?? null);

		if (is_array($entries) === true) {
			return $this->answerIn(entries: $entries, field: $field);
		}

		return null;
	}//end valueOf()

	/**
	 * The answer to a field among a case's answered properties, or null.
	 *
	 * @param array<int|string, mixed> $entries The case's `properties` list of `{name, value}`.
	 * @param string                   $field   The field name.
	 *
	 * @return mixed The value, or null.
	 */
	private function answerIn(array $entries, string $field): mixed {
		$named = array_filter(
			$entries,
			static fn (mixed $entry): bool => is_array($entry) === true && (string)($entry['name'] ?? '') === $field
		);
		$first = reset($named);

		if (is_array($first) === false) {
			return null;
		}

		return ($first['value'] ?? null);
	}//end answerIn()
}//end class
