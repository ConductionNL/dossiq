<?php

/**
 * Dossiq settled term marks.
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
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

/**
 * Per case uuid, the mark of the statutory instance the case was last found to agree with.
 *
 * Kept by CaseDeadlineMirror so the second follow of one saved instance can be skipped.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
class SettledTermMarks {

	/**
	 * The remembered mark per case uuid.
	 *
	 * @var array<string, string>
	 */
	private array $marks = [];

	/**
	 * Tell whether the case was already settled for this very mark.
	 *
	 * @param string      $caseId The case uuid, '' when the instance names none.
	 * @param string|null $mark   The instance's settled mark, null when it has none.
	 *
	 * @return bool True when there is nothing new to follow.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function has(string $caseId, ?string $mark): bool {
		return $mark !== null && ($this->marks[$caseId] ?? null) === $mark;
	}//end has()

	/**
	 * Remember a mark for a case. A case-less instance or a missing mark is not remembered.
	 *
	 * @param string      $caseId The case uuid, '' when the instance names none.
	 * @param string|null $mark   The instance's settled mark, null when it has none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function remember(string $caseId, ?string $mark): void {
		if ($caseId !== '' && $mark !== null) {
			$this->marks[$caseId] = $mark;
		}
	}//end remember()

	/**
	 * Forget what is remembered of a case.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function forget(string $caseId): void {
		unset($this->marks[$caseId]);
	}//end forget()
}//end class
