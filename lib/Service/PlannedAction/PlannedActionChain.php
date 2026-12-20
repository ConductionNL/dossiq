<?php

/**
 * What is planned next on a case, and what follows that.
 *
 * Row 3.28 of the competitor gap register. A reminder fires at a date; a
 * planned next action is a different thing entirely: a typed piece of work,
 * with an owner, whose completion schedules the one that follows. It is how a
 * case with a long sequence of contacts is actually run, and it is the record
 * that answers "what happens next on this case" without reading the whole
 * file.
 *
 * THIS CLASS IS THE DECISION AND NOTHING ELSE. It reads no register and writes
 * none, so the chain can be tested against a table of types rather than against
 * an instance, and so the one question it answers, WHAT COMES NEXT, is in one
 * place rather than spread through a service that also fetches and saves.
 *
 * ONE STEP AT A TIME (D-6). Creating the whole chain up front produces a list
 * of future actions that are wrong the moment one of them is skipped, and worse
 * than wrong: it is a plan somebody reads and believes. Each completion plans
 * exactly the next one.
 *
 * A CANCELLED ACTION PLANS NOTHING, which is the difference between cancelling
 * and completing and the reason the state is an enum rather than a boolean. A
 * handler who drops a step is saying the chain stops here, not that the step
 * happened.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\PlannedAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\PlannedAction;

use DateTimeImmutable;
use OCA\Dossiq\Service\WorkingDayCalculator;

/**
 * Decides which action follows a completed one, and when.
 *
 * @spec openspec/specs/task-management/spec.md
 */
class PlannedActionChain {

	/**
	 * How many links a chain may have before it is treated as a loop.
	 *
	 * Only reached by {@see self::isCyclic()}: the chain is scheduled one step
	 * at a time, so a cycle in the TYPES does not hang anything at runtime, it
	 * simply plans forever, one completion at a time. That is worse than a
	 * hang in one way, because nobody notices, which is why the cycle is
	 * reported rather than waited for.
	 *
	 * @var int
	 */
	public const MAX_CHAIN_LENGTH = 100;

	/**
	 * Constructor.
	 *
	 * @param WorkingDayCalculator $workingDays Weekend and Dutch-holiday arithmetic.
	 */
	public function __construct(
		private readonly WorkingDayCalculator $workingDays,
	) {
	}//end __construct()

	/**
	 * The action to plan when this one is completed, or null when the chain ends.
	 *
	 * @param array<string, mixed> $completed The action being completed.
	 * @param array<string, array<string, mixed>> $types The action types, by identifier.
	 * @param DateTimeImmutable $completedOn The date it was completed.
	 * @param array<string, string> $roleHolders Who holds each role on this case, by role name.
	 *
	 * @return array<string, mixed>|null The action to write, or null.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function next(array $completed, array $types, DateTimeImmutable $completedOn, array $roleHolders = []): ?array {
		if ((string)($completed['state'] ?? 'planned') === 'cancelled') {
			return null;
		}

		$successorIdentifier = self::successorOf(completed: $completed, types: $types);
		if ($successorIdentifier === null) {
			return null;
		}

		return $this->plannedSuccessor(
			completed: $completed,
			plan: [
				'successor' => ['identifier' => $successorIdentifier, 'type' => $types[$successorIdentifier], 'roleHolders' => $roleHolders],
				'types' => $types,
				'completedOn' => $completedOn,
			]
		);
	}//end next()

	/**
	 * The successor action to write, planned from the completed one.
	 *
	 * @param array<string, mixed> $completed The action being completed.
	 * @param array<string, mixed> $plan      The successor (`identifier`, `type`, `roleHolders`), the action types
	 *                                        by identifier (`types`) and the completion date (`completedOn`).
	 *
	 * @return array<string, mixed> The action to write.
	 */
	private function plannedSuccessor(array $completed, array $plan): array {
		return $this->successorHead(completed: $completed, successor: $plan['successor']) + [
			'plannedFor' => $this->plannedFor(type: $plan['types'][(string)($completed['actionType'] ?? '')], completedOn: $plan['completedOn']),
			'state' => 'planned',
			'plannedFrom' => (string)($completed['id'] ?? ($completed['uuid'] ?? '')),
			'plannedByRule' => (string)($completed['plannedByRule'] ?? ''),
		];
	}//end plannedSuccessor()

	/**
	 * The successor action's case, type, label and owner.
	 *
	 * @param array<string, mixed> $completed The action being completed.
	 * @param array<string, mixed> $successor The successor's action type (`identifier`), that type (`type`) and who
	 *                                        holds each role on this case, by role name (`roleHolders`).
	 *
	 * @return array{case: string, actionType: string, label: string, owner: mixed} The leading fields.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function successorHead(array $completed, array $successor): array {
		$successorIdentifier = $successor['identifier'];

		return [
			'case' => (string)($completed['case'] ?? ''),
			'actionType' => $successorIdentifier,
			'label' => (string)($successor['type']['label'] ?? $successorIdentifier),
			'owner' => $this->ownerOf(type: $successor['type'], roleHolders: $successor['roleHolders']),
		];
	}//end successorHead()

	/**
	 * The date the successor is planned for: the completed action's offset in working days after completion.
	 *
	 * @param array<string, mixed> $type        The action type of the action being completed.
	 * @param DateTimeImmutable    $completedOn The date it was completed.
	 *
	 * @return string The date, Y-m-d.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function plannedFor(array $type, DateTimeImmutable $completedOn): string {
		$offset = max(0, (int)($type['successorOffsetWorkingDays'] ?? 0));

		return $this->workingDays
			->addWorkingDays(start: $completedOn, days: $offset)
			->format('Y-m-d');
	}//end plannedFor()

	/**
	 * The type of the action that follows a completed (not cancelled) one, or null when the chain ends.
	 *
	 * @param array<string, mixed>                $completed The completed action.
	 * @param array<string, array<string, mixed>> $types     The action types by identifier.
	 *
	 * @return string|null The successor's type identifier.
	 */
	private static function successorOf(array $completed, array $types): ?string {
		$type = ($types[(string)($completed['actionType'] ?? '')] ?? null);
		if ($type === null) {
			// The type this action was planned as is gone. Planning a successor
			// would mean guessing what an administrator deleted, so the chain
			// ends here and the action stays completed.
			return null;
		}

		$successorIdentifier = trim((string)($type['successor'] ?? ''));
		if ($successorIdentifier === '' || isset($types[$successorIdentifier]) === false) {
			// No successor, or one naming a type that does not exist. A broken
			// declaration's honest answer is no next action, not an action of
			// an unknown type that no list can label.
			return null;
		}

		return $successorIdentifier;
	}//end successorOf()

	/**
	 * Who owns an action of this type on this case.
	 *
	 * Resolved from a ROLE and never from a person, for the reason D-4 gives
	 * about the timeline: a plan that names people is wrong the first time
	 * somebody leaves. A type naming no role leaves the action unowned rather
	 * than assigning it to whoever completed the previous step, which would be
	 * a guess that reads exactly like a decision.
	 *
	 * @param array<string, mixed> $type The action type.
	 * @param array<string, string> $roleHolders Who holds each role on this case.
	 *
	 * @return string The owner's user id, or ''.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function ownerOf(array $type, array $roleHolders): string {
		$role = trim((string)($type['ownerRole'] ?? ''));
		if ($role === '') {
			return '';
		}

		return (string)($roleHolders[$role] ?? '');
	}//end ownerOf()

	/**
	 * Whether the successor declarations form a loop.
	 *
	 * @param array<string, array<string, mixed>> $types The action types, by identifier.
	 *
	 * @return string[] The identifiers on the loop, or [].
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function isCyclic(array $types): array {
		foreach (array_keys($types) as $start) {
			$loop = $this->loopFrom(types: $types, start: (string)$start);
			if ($loop !== []) {
				return $loop;
			}
		}

		return [];
	}//end isCyclic()

	/**
	 * The loop the successor chain from one action type runs into.
	 *
	 * @param array<string, array<string, mixed>> $types The action types, by identifier.
	 * @param string                              $start The identifier the chain starts at.
	 *
	 * @return string[] The identifiers walked until the loop closed, or [] when the chain ends.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	private function loopFrom(array $types, string $start): array {
		$seen    = [];
		$current = $start;
		for ($step = 0; $step < self::MAX_CHAIN_LENGTH; $step++) {
			if (isset($seen[$current]) === true) {
				return array_keys($seen);
			}

			$seen[$current] = true;
			$next = trim((string)($types[$current]['successor'] ?? ''));
			if ($next === '' || isset($types[$next]) === false) {
				return [];
			}

			$current = $next;
		}

		return [];
	}//end loopFrom()
}//end class
