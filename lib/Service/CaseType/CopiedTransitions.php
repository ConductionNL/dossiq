<?php

/**
 * Dossiq Copied Transitions
 *
 * A workflow template's moves, carried onto a new version of its case type.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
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
 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

/**
 * Points a copied template's moves at the new version's statuses.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
 */
final class CopiedTransitions {

	/**
	 * A workflow template's moves, pointed at the new version's statuses and stored as the JSON string the schema holds.
	 *
	 * The read answers `transitions` decoded, and the schema stores a string,
	 * so a template copied as read was refused ("should be type 'string or
	 * null' but is 'array'") and the new version carried no lifecycle. Its
	 * moves also named the old version's statuses. A status the map does not
	 * know (a wildcard, a status of another type) is kept as it is.
	 *
	 * @param array<string, mixed>  $payload   The child payload.
	 * @param array<string, string> $statusMap Old status id to new status id.
	 *
	 * @return array<string, mixed> The payload, its transitions re-encoded when it has any.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
	 */
	public function onNewStatuses(array $payload, array $statusMap): array {
		$transitions = $this->decoded(transitions: ($payload['transitions'] ?? null));
		if ($transitions === null) {
			return $payload;
		}

		foreach ($transitions as $index => $transition) {
			if (is_array($transition) === true) {
				$transitions[$index] = $this->repointed(transition: $transition, statusMap: $statusMap);
			}
		}

		$payload['transitions'] = json_encode($transitions);

		return $payload;
	}//end onNewStatuses()

	/**
	 * The stored transitions as an array: decoded when the payload holds the JSON string, null when there are none.
	 *
	 * @param mixed $transitions The payload's `transitions`, decoded or as a JSON string.
	 *
	 * @return array<array-key, mixed>|null
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
	 */
	private function decoded(mixed $transitions): array|null {
		if (is_string($transitions) === true) {
			$transitions = json_decode($transitions, true);
		}

		if (is_array($transitions) === false) {
			return null;
		}

		return $transitions;
	}//end decoded()

	/**
	 * One move with both ends pointed at the new version's statuses; an end the map does not know is kept.
	 *
	 * @param array<array-key, mixed> $transition The move.
	 * @param array<string, string>   $statusMap  Old status id to new status id.
	 *
	 * @return array<array-key, mixed>
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
	 */
	private function repointed(array $transition, array $statusMap): array {
		foreach (['fromStatus', 'toStatus'] as $end) {
			$status = ($transition[$end] ?? null);
			if (is_string($status) === true && isset($statusMap[$status]) === true) {
				$transition[$end] = $statusMap[$status];
			}
		}

		return $transition;
	}//end repointed()
}//end class
