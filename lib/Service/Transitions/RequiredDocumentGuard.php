<?php

/**
 * Dossiq Required Document Guard evaluator.
 *
 * Guard config shape: `{type: 'requiredDocument', documentType: 'Besluit'}`.
 * Passes when at least one document linked to the case has the matching
 * documentType. Documents are read from `case.documents`, `case.files`, or
 * `case.relations` (whichever the case schema exposes for attachments).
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
use Override;

/**
 * Guard: verifies the case has at least one document of the required type.
 *
 * @spec openspec/changes/archive/2026-05-11-status-transition-engine/tasks.md#T05
 */
class RequiredDocumentGuard implements GuardEvaluatorInterface {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the refusal.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Evaluate the required-document guard.
	 *
	 * @param array<string, mixed> $guardConfig Guard configuration
	 * @param array<string, mixed> $case Case object
	 * @param string $userId Current user UID (unused)
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function evaluate(array $guardConfig, array $case, string $userId): GuardResult {
		$required = (string)($guardConfig['documentType'] ?? '');
		if ($required === '') {
			return new GuardResult(passed: false, failureMessage: 'Required-document guard missing documentType');
		}

		return $this->documentResult(case: $case, required: $required);
	}//end evaluate()

	/**
	 * Pass when the case lists a document of the required type.
	 *
	 * @param array<string, mixed> $case     Case object
	 * @param string               $required The required document type
	 *
	 * @return GuardResult
	 */
	private function documentResult(array $case, string $required): GuardResult {
		$candidates = $this->candidatesOf(caseData: $case);
		if ($this->holdsType(candidates: $candidates, required: $required) === true) {
			return new GuardResult(passed: true, details: ['documentType' => $required]);
		}

		return new GuardResult(
			passed: false,
			failureMessage: $this->l10n->t('Required document missing: %s', [$required]),
			details: ['documentType' => $required],
		);
	}//end documentResult()

	/**
	 * Every document the case lists under one of its document fields.
	 *
	 * @param array<string, mixed> $caseData Case object
	 *
	 * @return array<int|string, mixed> The candidate documents.
	 */
	private function candidatesOf(array $caseData): array {
		$candidates = [];
		foreach (['documents', 'files', 'caseDocuments', 'attachments'] as $field) {
			$value = $caseData[$field] ?? null;
			if (is_array($value) === true) {
				$candidates = array_merge($candidates, $value);
			}
		}

		return $candidates;
	}//end candidatesOf()

	/**
	 * Whether one of the candidates is of the required document type.
	 *
	 * @param array<int|string, mixed> $candidates The candidate documents.
	 * @param string $required The required document type.
	 *
	 * @return bool True when a candidate has the type.
	 */
	private function holdsType(array $candidates, string $required): bool {
		foreach ($candidates as $doc) {
			if (is_array($doc) === false) {
				continue;
			}

			$type = (string)($doc['documentType'] ?? ($doc['type'] ?? ''));
			if ($type === $required) {
				return true;
			}
		}

		return false;
	}//end holdsType()
}//end class
