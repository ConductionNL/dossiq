<?php

/**
 * Dossiq Required Field Guard evaluator.
 *
 * Guard config shape: `{type: 'requiredField', field: 'result'}`.
 * Passes when `case[field]` is non-null, non-empty-string, non-empty-array.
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

use OCP\IL10N;

/**
 * Guard: verifies a named case field is non-empty.
 *
 * @spec openspec/changes/status-transition-engine/tasks.md#T05
 */
class RequiredFieldGuard implements GuardEvaluatorInterface {
	/**
	 * Constructor.
	 *
	 * @param IL10N                     $l10n      Translates the refusal.
	 * @param SensitiveAnswerCheck|null $sensitive Whether a sensitive field is answered, read as the system.
	 * @param CaseFieldReader           $fields    Reads the field from the case or its case-type answers.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly ?SensitiveAnswerCheck $sensitive = null,
		private readonly CaseFieldReader $fields = new CaseFieldReader(),
	) {
	}//end __construct()

	/**
	 * Evaluate the required-field guard.
	 *
	 * @param array<string, mixed> $guardConfig Guard configuration
	 * @param array<string, mixed> $case Case object
	 * @param string $userId Current user UID (unused)
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function evaluate(array $guardConfig, array $case, string $userId): GuardResult {
		$field = (string)($guardConfig['field'] ?? '');
		if ($field === '') {
			return new GuardResult(passed: false, failureMessage: 'Required-field guard missing field');
		}

		$value = $this->fields->value(case: $case, field: $field);
		// A sensitive field's answer is not in the mover's read of the case;
		// it is checked as the system, and only its presence comes back.
		if ($value === null && $this->sensitive?->isAnswered(caseId: (string)($case['id'] ?? ''), name: $field) === true) {
			$value = true;
		}

		if ($value === null || $value === '' || (is_array($value) === true && count($value) === 0)) {
			return new GuardResult(
				passed: false,
				failureMessage: $this->l10n->t('Required field missing: %s', [$field]),
				details: ['field' => $field],
			);
		}

		return new GuardResult(passed: true, details: ['field' => $field]);
	}//end evaluate()
}//end class
