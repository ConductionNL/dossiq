<?php

/**
 * Files a new consultation as its advice task only.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use Closure;
use RuntimeException;

/**
 * Files a new consultation as its advice task only (advice-onto-task 4.10d).
 *
 * The id is made here and is the uuid in the task's `legacyRef`. The decidesk
 * Decision is raised first, so a refused raise leaves nothing to take back;
 * its reference is filed in the task's metadata. When the task cannot be
 * written after the raise, the obligation is placed so the case stays held.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
final class TaskConsultationFiling {

	/**
	 * Constructor.
	 *
	 * @param ConsultationRecords     $records The task store and the obligations.
	 * @param ConsultationStatusRules $rules   Builds the obligation a consultation mirrors.
	 */
	public function __construct(
		private readonly ConsultationRecords $records,
		private readonly ConsultationStatusRules $rules,
	) {
	}//end __construct()

	/**
	 * Raise the Decision, file the task and place the obligation.
	 *
	 * @param array<string, mixed> $data  The validated consultation data, with number and defaults.
	 * @param array{raise: Closure, refuse: Closure} $hooks `raise` raises the advice Decision for a consultation id and answers
	 *                                                      its reference, throwing when refused; `refuse` turns that
	 *                                                      refusal into the exception to throw.
	 *
	 * @return array{id: string, decisionRef: string} The new consultation's id and Decision reference.
	 *
	 * @throws RuntimeException When the raise is refused or the task cannot be written.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function file(array $data, array $hooks): array {
		$consultationId = $this->newId();
		try {
			$decisionRef = (string)$hooks['raise']($consultationId);
		} catch (RuntimeException $error) {
			throw $hooks['refuse']($error);
		}

		$taskId = $this->records->taskStore?->fileConsultation(consultation: $data + ['decisionRef' => $decisionRef], rowId: $consultationId);

		// Placed whether or not the task was written: the Decision exists, so the case is held until the advice is settled.
		$this->records->adviceObligations(rules: $this->rules)->place(consultationId: $consultationId, data: $data);

		if ($taskId === null || $taskId === '') {
			throw new RuntimeException('The advice task could not be written');
		}

		return ['id' => $consultationId, 'decisionRef' => $decisionRef];
	}//end file()

	/**
	 * A new consultation id: a random version 4 uuid.
	 *
	 * @return string The uuid.
	 */
	private function newId(): string {
		$hex = bin2hex(random_bytes(16));
		$variant = dechex((hexdec($hex[16]) & 3) | 8);

		return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), '4' . substr($hex, 13, 3), $variant . substr($hex, 17, 3), substr($hex, 20, 12)]);
	}//end newId()
}//end class
