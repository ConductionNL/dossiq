<?php
/**
 * Dossiq case-flow seed: the pairs of statuses a template's transitions connect.
 *
 * Reads a template's stored transitions (JSON text or an array), keys each by
 * its from and to status ids, and adds the wanted edges that are missing
 * without touching the ones already there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

/**
 * Merges wanted status transitions into a template's stored ones, by status pair.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class TransitionPairs {

	/**
	 * The stored transitions plus every wanted one whose from/to pair is not there yet.
	 *
	 * @param array<int, array<string, mixed>> $existing The stored transitions
	 * @param array<int, array<string, mixed>> $wanted   The transitions the flow walks
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: int} The merged transitions and how many were added
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function withMissingEdges(array $existing, array $wanted): array {
		$present = $this->presentPairs(transitions: $existing);
		$added = 0;
		foreach ($wanted as $transition) {
			$key = $this->pairKey(from: $transition['fromStatus'], to: $transition['toStatus']);
			if (isset($present[$key]) === false) {
				$existing[] = $transition;
				$present[$key] = true;
				$added++;
			}
		}

		return [$existing, $added];
	}//end withMissingEdges()

	/**
	 * The from/to pairs the transitions already walk, as a set of keys.
	 *
	 * @param array<int, array<string, mixed>> $transitions The stored transitions
	 *
	 * @return array<string, bool>
	 */
	private function presentPairs(array $transitions): array {
		$present = [];
		foreach ($transitions as $transition) {
			$present[$this->pairKey(from: ($transition['fromStatus'] ?? ''), to: ($transition['toStatus'] ?? ''))] = true;
		}

		return $present;
	}//end presentPairs()

	/**
	 * A from/to pair as one key; a reference may be an id or an object carrying one.
	 *
	 * @param mixed $from The edge's source status
	 * @param mixed $to   The edge's target status
	 *
	 * @return string
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function pairKey(mixed $from, mixed $to): string {
		return $this->idOf(value: $from) . '>' . $this->idOf(value: $to);
	}//end pairKey()

	/**
	 * Transitions as a list, whether stored as JSON text or as an array.
	 *
	 * @param mixed $value The stored transitions
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function decoded(mixed $value): array {
		if (is_string($value) === true) {
			$value = json_decode($value, true);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_array'));
	}//end decoded()

	/**
	 * A reference or a saved object as its id.
	 *
	 * @param mixed $value The reference
	 *
	 * @return string
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function idOf(mixed $value): string {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ''));
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end idOf()
}//end class
