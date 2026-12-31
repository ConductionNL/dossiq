<?php

/**
 * Dossiq Transition Spec Reader.
 *
 * Reads the shapes a workflowTemplate transition may legally take. Split out
 * of the former `StatusTransitionService` so that service keeps only the engine logic: the
 * knowledge that a transition may carry its guards as `guards: []` or as a
 * bare `allowedRoles: []` to be promoted into a roleGuard, that its actions
 * may be spelled `automaticActions` or `actions`, and that a silently-failing
 * roleGuard hides a transition rather than reporting it — all of that
 * tolerance for template dialects lives here and nowhere else.
 *
 * Stateless and dependency-free: every method is a pure function of the
 * transition (or guard-evaluation) array it is handed.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

/**
 * Normalises the guard, action and role-visibility shapes of a transition.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class TransitionSpecReader {
	/**
	 * Every guard a transition is subject to: its own, then the implicit ones.
	 *
	 * ONE LIST, READ BY BOTH SIDES OF THE ENGINE. The offer and the move each
	 * built the implicit half for themselves, and an implicit guard added to one
	 * copy and not the other is a button enabled over a write that refuses, or
	 * the reverse.
	 *
	 * The status checklist is appended to every transition: the list it
	 * enforces is authored on the status. The walked approval follows
	 * (REQ-DEC-01), because the case type, not the template, says which acts
	 * wait for decidiq. It is appended only when its evaluator is wired: an
	 * implicit guard nobody answers for is refused as unknown on every
	 * transition of every case, which is a broken engine and not a closed gate.
	 *
	 * @param array<string, mixed> $transition     The transition.
	 * @param bool                 $approvalsWired Whether the registry answers for the approval gate.
	 * @param bool                 $entryGuardWired Whether the registry answers for a status's entry requirements.
	 *
	 * @return array<int, array<string, mixed>> The guards to evaluate, in order.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	public function guardsWithImplicit(array $transition, bool $approvalsWired, bool $entryGuardWired): array {
		$guards = $this->extractGuards(transition: $transition);

		return array_merge($guards, $this->implicitGuards(transition: $transition, wired: ['approvals' => $approvalsWired, 'entry' => $entryGuardWired]));
	}//end guardsWithImplicit()

	/**
	 * The guards every transition carries beside its own: the checklist, the capacity of the status entered,
	 * its entry requirements and the approval gate, each of the last two only when its evaluator is wired.
	 *
	 * @param array<string, mixed>                $transition The transition.
	 * @param array{approvals: bool, entry: bool} $wired      Whether the registry answers for the approval gate, and for
	 *                                                        a status's entry requirements.
	 *
	 * @return array<int, array<string, mixed>> The implicit guards, in order.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function implicitGuards(array $transition, array $wired): array {
		$guards = [];
		$guards[] = ['type' => GuardRegistry::STATUS_CHECKLIST];

		// The capacity of the status being ENTERED, which is the one value the
		// capacity guard cannot read off the case: the case still carries the
		// status it is leaving. Implicit for the same reason the checklist is,
		// because a limit authored on a status must bind every road into it,
		// including a transition written before the limit existed.
		//
		// It lives HERE, in the one list the offer and the move both read,
		// rather than being appended at each call site. `status-capacity-limit`
		// and `approval-gate` were built in parallel and collided exactly here:
		// one appended the capacity guard in OfferedTransitions and in
		// `GuardedMove`, the other moved the implicit guards into this
		// method. Two lists that must agree is how the board offers a move the
		// engine then refuses.
		$guards[] = ['type' => GuardRegistry::STATUS_CAPACITY, 'toStatus' => (string)($transition['toStatus'] ?? '')];

		if ($wired['entry'] === true) {
			$guards[] = ['type' => GuardRegistry::STATUS_ENTRY_REQUIREMENTS, 'toStatus' => (string)($transition['toStatus'] ?? '')];
		}

		$act = trim((string)($transition['id'] ?? ''));
		if ($wired['approvals'] === true && $act !== '') {
			$guards[] = ['type' => GuardRegistry::APPROVAL_GATE, 'act' => $act];
		}

		return $guards;
	}//end implicitGuards()

	/**
	 * Extract the guards list from a transition definition (supports both
	 * `guards: []` and a single `guard: {...}` shape).
	 *
	 * @param array<string, mixed> $transition The transition.
	 *
	 * @return array<int, array<string, mixed>> The normalised guard list.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function extractGuards(array $transition): array {
		$guards = self::declaredGuards(transition: $transition);

		$list = [];
		foreach ($guards as $guard) {
			if (is_array($guard) === true) {
				$list[] = $this->normaliseGuard(guard: $guard);
			}
		}

		return $list;
	}//end extractGuards()

	/**
	 * The transition's guards as declared, with allowedRoles[] on the transition itself promoted into a roleGuard entry.
	 *
	 * @param array<string, mixed> $transition The transition definition.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function declaredGuards(array $transition): array {
		$guards = $transition['guards'] ?? [];
		if (is_array($guards) === false) {
			$guards = [];
		}

		$allowedRoles = $transition['allowedRoles'] ?? null;
		if (is_array($allowedRoles) === true && count($allowedRoles) > 0) {
			$guards[] = ['type' => 'roleGuard', 'allowedRoles' => $allowedRoles];
		}

		return $guards;
	}//end declaredGuards()

	/**
	 * Translate one guard entry into the spelling the evaluators read.
	 *
	 * Every evaluator reads its parameters from the TOP LEVEL of the guard
	 * entry, and that is the position the whole system already writes: the
	 * visual workflow editor stores `{type, fieldName}` flat on the
	 * transition, `extractGuards()` itself promotes `allowedRoles` into a flat
	 * roleGuard, and the frontend's own evaluator reads flat. What the editor
	 * does NOT share is the engine's spelling: it stores `fieldName`,
	 * `documentTypeName` and `roleTypeId` where the evaluators read `field`,
	 * `documentType` and `allowedRoles`. Those guards are stored data on
	 * existing installs, so the engine translates them here rather than asking
	 * administrators to re-author their workflows.
	 *
	 * A parameter block nested under `config` is NOT translated. The engine
	 * has one position for guard parameters; teaching it a second would make
	 * two files that look different behave the same, and the next author would
	 * have no way to tell which one the engine actually reads.
	 * {@see GuardRegistry::evaluateAll()} reports such an entry so the no-op is
	 * loud rather than silent.
	 *
	 * @param array<string, mixed> $guard One guard entry.
	 *
	 * @return array<string, mixed> The guard entry in the engine's spelling.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function normaliseGuard(array $guard): array {
		// The visual editor's spellings, mapped onto the engine's.
		foreach (['field' => 'fieldName', 'documentType' => 'documentTypeName'] as $canonical => $editorKey) {
			if (isset($guard[$canonical]) === false && isset($guard[$editorKey]) === true) {
				$guard[$canonical] = $guard[$editorKey];
			}
		}

		$allowed = ($guard['allowedRoles'] ?? null);
		if (is_array($allowed) === true && $allowed !== []) {
			return $guard;
		}

		return self::withSingleRole(guard: $guard);
	}//end normaliseGuard()

	/**
	 * The guard with its single role, however it is spelled, as a one-entry allow-list.
	 *
	 * @param array<string, mixed> $guard One guard entry without an allow-list.
	 *
	 * @return array<string, mixed>
	 */
	private static function withSingleRole(array $guard): array {
		foreach (['roleTypeId', 'roleName', 'role', 'requiredRole'] as $singleKey) {
			$single = trim((string)($guard[$singleKey] ?? ''));
			if ($single !== '') {
				$guard['allowedRoles'] = [$single];
				break;
			}
		}

		return $guard;
	}//end withSingleRole()

	/**
	 * Extract automaticActions[] from a transition definition.
	 *
	 * @param array<string, mixed> $transition The transition.
	 *
	 * @return array<int, array<string, mixed>> The normalised action list.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function extractActions(array $transition): array {
		$actions = $transition['automaticActions'] ?? ($transition['actions'] ?? []);
		if (is_array($actions) === false) {
			return [];
		}

		$list = [];
		foreach ($actions as $action) {
			if (is_array($action) === true) {
				$list[] = $action;
			}
		}

		return $list;
	}//end extractActions()

	/**
	 * Detect whether the role guard has hidden the transition silently.
	 *
	 * @param array<int, array<string, mixed>> $evalResults Guard evaluation snapshots.
	 *
	 * @return bool True when the transition must not be offered at all.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function isRoleHidden(array $evalResults): bool {
		foreach ($evalResults as $entry) {
			if (($entry['type'] ?? '') === 'roleGuard'
				&& $entry['passed'] === false
				&& (($entry['details']['silent'] ?? false) === true)
			) {
				return true;
			}
		}

		return false;
	}//end isRoleHidden()
}//end class
