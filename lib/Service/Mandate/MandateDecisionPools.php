<?php

/**
 * Keeps the candidates of open mandate decisions with today's mandate holders.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Service\Task\EngineTaskPools;

/**
 * Re-asks decidiq who holds each open decision's act and offers the task to them.
 *
 * A claimed task stays with whoever claimed it; only an unclaimed decision
 * moves. A decision decidiq cannot answer for keeps its pool: not knowing is
 * not "nobody".
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */
class MandateDecisionPools {

	/**
	 * Constructor.
	 *
	 * @param EngineTaskPools $pools    Reads and re-offers the open decisions.
	 * @param DecidiqMandates $mandates Answers who holds an act.
	 */
	public function __construct(
		private readonly EngineTaskPools $pools,
		private readonly DecidiqMandates $mandates,
	) {
	}//end __construct()

	/**
	 * Refresh every open, unclaimed mandate decision whose holders changed.
	 *
	 * @return int|null How many decisions moved; null when the engine cannot list them.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
	 */
	public function refresh(): ?int {
		$open = $this->pools->openOfKind(kind: 'mandate-decision');
		if ($open === null) {
			return null;
		}

		$moved = 0;
		foreach ($open as $task) {
			$moved += (int)$this->refreshOne(task: $task);
		}

		return $moved;
	}//end refresh()

	/**
	 * Offer one decision to today's holders when they differ from its pool.
	 *
	 * @param array<string, mixed> $task The engine task.
	 *
	 * @return bool Whether it moved.
	 */
	private function refreshOne(array $task): bool {
		$mandate = (array)(((array)($task['metadata'] ?? []))['dossiq']['mandate'] ?? []);
		$act     = trim((string)($mandate['act'] ?? ''));
		if ($act === '' || trim((string)($task['assignee'] ?? '')) !== '') {
			return false;
		}

		$amount = $mandate['amountCents'] ?? null;
		if (is_int($amount) === false) {
			$amount = null;
		}

		$holders = $this->mandates->holdersOf(act: $act, amountCents: $amount);
		if ($holders === null || $this->samePool(task: $task, holders: $holders) === true) {
			return false;
		}

		return $this->pools->offerTo(taskId: (string)($task['id'] ?? ''), users: $holders['users'], groups: $holders['groups']);
	}//end refreshOne()

	/**
	 * Whether the task is already offered to exactly these holders.
	 *
	 * @param array<string, mixed>                                      $task    The engine task.
	 * @param array{users: array<int, string>, groups: array<int, string>} $holders Today's holders.
	 *
	 * @return bool
	 */
	private function samePool(array $task, array $holders): bool {
		return $this->sorted(list: (array)($task['candidateUsers'] ?? [])) === $this->sorted(list: $holders['users'])
			&& $this->sorted(list: (array)($task['candidateGroups'] ?? [])) === $this->sorted(list: $holders['groups']);
	}//end samePool()

	/**
	 * A list as sorted unique strings.
	 *
	 * @param array<int|string, mixed> $list The list.
	 *
	 * @return array<int, string>
	 */
	private function sorted(array $list): array {
		$strings = array_values(array_unique(array_map(strval(...), $list)));
		sort($strings);

		return $strings;
	}//end sorted()
}//end class
