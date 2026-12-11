<?php

/**
 * The case condition a term definition may declare (`whenCase`).
 *
 * One case type can carry two statutory terms that differ by a field of the
 * case, such as the regular and the extended procedure of a permit. The
 * definition names the field and the value it must have; this class reads
 * that declaration, tells whether a case meets it, and reads back the
 * condition a resolution recorded. Equality on named fields only: anything
 * richer belongs in a calculation the case already carries.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

/**
 * Reads and checks a term definition's case condition.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */
final class TermCaseCondition {
	/**
	 * A definition's case condition: case field to the value it must equal, trimmed.
	 *
	 * @param array<string, mixed> $definition A term definition.
	 *
	 * @return array<string, string> The condition, or [] when the definition declares none.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function declaredOn(array $definition): array {
		return $this->pairs(declared: ($definition['whenCase'] ?? null));
	}//end declaredOn()

	/**
	 * The condition a resolution recorded on a term instance.
	 *
	 * @param array<string, mixed> $instance A deadlineInstance row.
	 *
	 * @return array<string, string> The condition, or [] when none chose the definition.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function recordedOn(array $instance): array {
		$snapshot = ($instance['resolutionSnapshot'] ?? null);
		if (is_array($snapshot) === false) {
			return [];
		}

		return $this->pairs(declared: ($snapshot['whenCase'] ?? null));
	}//end recordedOn()

	/**
	 * The candidates whose condition holds for the case; a candidate without one always does.
	 *
	 * The case's fields are read from `case` in the context, else from the context itself.
	 *
	 * @param array<int, array<string, mixed>> $candidates The term definitions.
	 * @param array<string, mixed>             $context    The resolution context.
	 *
	 * @return array<int, array<string, mixed>> The candidates that remain, in order.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function holdingFor(array $candidates, array $context): array {
		$values = $context;
		if (is_array($context['case'] ?? null) === true) {
			$values = $context['case'];
		}

		return array_values(
			array_filter(
				$candidates,
				fn (array $candidate): bool => $this->holds(condition: $this->declaredOn(definition: $candidate), values: $values)
			)
		);
	}//end holdingFor()

	/**
	 * The candidates that declare a condition.
	 *
	 * @param array<int, array<string, mixed>> $candidates The term definitions.
	 *
	 * @return array<int, array<string, mixed>> Those with a non-empty `whenCase`, in order.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function conditioned(array $candidates): array {
		return array_values(
			array_filter($candidates, fn (array $candidate): bool => $this->declaredOn(definition: $candidate) !== [])
		);
	}//end conditioned()

	/**
	 * Whether every field of a condition has its value on the case.
	 *
	 * @param array<string, string> $condition The condition.
	 * @param array<string, mixed>  $values    The case's fields.
	 *
	 * @return bool True when all match; an empty condition always holds.
	 */
	private function holds(array $condition, array $values): bool {
		foreach ($condition as $field => $wanted) {
			$actual = ($values[$field] ?? null);
			if (is_scalar($actual) === false || trim((string)$actual) !== $wanted) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * A declared map as trimmed string pairs, dropping empty keys and non-scalar values.
	 *
	 * @param mixed $declared The declared map.
	 *
	 * @return array<string, string> The pairs.
	 */
	private function pairs(mixed $declared): array {
		if (is_array($declared) === false) {
			return [];
		}

		$pairs = [];
		foreach ($declared as $field => $value) {
			if (is_string($field) === true && trim($field) !== '' && is_scalar($value) === true) {
				$pairs[trim($field)] = trim((string)$value);
			}
		}

		return $pairs;
	}//end pairs()
}//end class
