<?php

/**
 * Dossiq status edge mover.
 *
 * Moves a case to a status along an edge of its own workflow template, as the
 * system (change case-status-on-the-openregister-edges-lifecycle, D-8, task
 * 4.6). The `setStatus` automatic action and the flow node over it name a
 * target status, not an edge; this picks the edge out of the case's current
 * status that leads there and has OpenRegister perform it. With no such edge
 * it refuses: a move a flow makes is checked against the edges like any other,
 * and never falls back to a free write.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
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

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Service\WorkflowTemplateLoader;

/**
 * Moves a case to a target status along the edge that leads there.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class StatusEdgeMover {

	/**
	 * The refusal when the case is not at a status from which an edge leads to the target.
	 */
	public const NO_EDGE = 'no_edge_to_status';

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader         $templates The template a case runs on, and its edges
	 * @param OpenRegisterCaseMovesInterface $moves     OpenRegister's moves along the case's edges
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templates,
		private readonly OpenRegisterCaseMovesInterface $moves,
	) {
	}//end __construct()

	/**
	 * Move the case to the status, as the system; null when it moved or was already there.
	 *
	 * @param array<string, mixed> $case     The case (its id, case type, template pin and status are read)
	 * @param string               $statusId The target statusType id
	 *
	 * @return string|null `no_edge_to_status` when no edge of the case's template leads there
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function moveTo(array $case, string $statusId): ?string {
		$current = self::reference(value: ($case['status'] ?? ''));
		if ($current === $statusId) {
			return null;
		}

		$edgeId = $this->edgeTo(case: $case, from: $current, to: $statusId);
		if ($edgeId === null) {
			return self::NO_EDGE;
		}

		$this->moves->moveAsSystem(caseId: self::reference(value: ($case['id'] ?? '')), edgeId: $edgeId);

		return null;
	}//end moveTo()

	/**
	 * The id of the edge from the current status to the target, or null.
	 *
	 * @param array<string, mixed> $case The case
	 * @param string               $from The case's current status id
	 * @param string               $to   The target status id
	 *
	 * @return string|null
	 */
	private function edgeTo(array $case, string $from, string $to): ?string {
		$template = ($this->templates->getTemplateForCase(case: $case) ?? []);
		foreach ((array)($template['transitions'] ?? []) as $edge) {
			if (is_array($edge) === false || self::reference(value: ($edge['toStatus'] ?? '')) !== $to) {
				continue;
			}

			if (self::reference(value: ($edge['fromStatus'] ?? '')) === $from && (string)($edge['id'] ?? '') !== '') {
				return (string)$edge['id'];
			}
		}

		return null;
	}//end edgeTo()

	/**
	 * A reference as its id: a plain id, or an object carrying `id` or `uuid`.
	 *
	 * @param mixed $value The reference
	 *
	 * @return string
	 */
	private static function reference(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ''));
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end reference()
}//end class
