<?php

/**
 * Reads a field a guard names from a case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Service\Transitions;

/**
 * A case field, read from the case itself or from the answers its case type asks for.
 *
 * A case type declares its own extra fields as propertyDefinitions, and a
 * case answers them in `properties[]` as `{propertyDefinition, name, value}`,
 * not as columns on the case. A guard on a case-type field only means what
 * its author wrote when it looks in both places.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class CaseFieldReader {

	/**
	 * The value of a field: the case column, else the case-type answer of that name.
	 *
	 * @param array<string, mixed> $case  The case object.
	 * @param string               $field The field name.
	 *
	 * @return mixed The value, or null when the case does not answer it.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function value(array $case, string $field): mixed {
		return ($case[$field] ?? $this->answeredProperty(case: $case, field: $field));
	}//end value()

	/**
	 * Read a case-type property the case answers in its `properties` array.
	 *
	 * @param array<string, mixed> $case  The case object.
	 * @param string               $field The property name.
	 *
	 * @return string|null The answer, or null when the case does not answer it.
	 */
	private function answeredProperty(array $case, string $field): ?string {
		$entries = ($case['properties'] ?? null);
		if (is_array($entries) === false) {
			return null;
		}

		foreach ($entries as $entry) {
			if (is_array($entry) === false || (string)($entry['name'] ?? '') !== $field) {
				continue;
			}

			$value = trim((string)($entry['value'] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		return null;
	}//end answeredProperty()
}//end class
