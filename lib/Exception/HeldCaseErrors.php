<?php

/**
 * Dossiq HeldCaseErrors.
 *
 * Reads a held-case refusal back from the error body a stopped delete event carried.
 *
 * @category Exception
 * @package  OCA\Dossiq\Exception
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Exception;

/**
 * Whether a stopped delete event's errors are the held-case refusal.
 *
 * The guard runs inside OpenRegister's event dispatcher, which wraps a
 * stopped event in its own `HookStoppedException` and carries the refusal
 * body through as that exception's errors. A controller that wants to answer
 * {@see CaseHeldException::STATUS} rather than the dispatcher's generic status
 * asks here whether the refusal was this one. A stateless reader: callers
 * build it with `new` where they ask.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class HeldCaseErrors {
	/**
	 * Rebuild the refusal from the body a stopped delete event carried.
	 *
	 * @param array<string, mixed> $errors The stopped event's error body.
	 *
	 * @return CaseHeldException|null The refusal, or null when the stop was something else.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function heldCase(array $errors): ?CaseHeldException {
		if (($errors['error'] ?? '') !== CaseHeldException::ERROR_CODE) {
			return null;
		}

		$rules = [];
		foreach ((array)($errors['blockedBy'] ?? []) as $rule) {
			if (in_array($rule, CaseHeldException::RULES, true) === true) {
				$rules[] = $rule;
			}
		}

		if ($rules === []) {
			return null;
		}

		return new CaseHeldException(rules: $rules, message: (string)($errors['message'] ?? ''));
	}//end heldCase()
}//end class
