<?php

/**
 * One step of a sign-off route, shaped as the Parafen card reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

/**
 * A decidiq stage and the latest action at it, as one card row: who, in what
 * role, the state word, whether it counts as signed, when, and the remark.
 * Pure: it reads nothing, so {@see CaseApprovalRoute} does the reading.
 *
 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
 */
class CaseApprovalStep {

	/**
	 * The user at a step: who acted on a decided step, else the assigned person; '' for a role.
	 *
	 * @param array<string, mixed> $stage The stage.
	 * @param array<string, mixed> $last  The latest action at this step, or [].
	 *
	 * @return string
	 *
	 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	public function personOf(array $stage, array $last): string {
		$actor = trim((string)($last['actor'] ?? ''));
		if ($actor !== '' && (string)($stage['status'] ?? '') === 'decided') {
			return $actor;
		}

		return trim((string)($stage['assignedPerson'] ?? ''));
	}//end personOf()

	/**
	 * One step as the card reads it.
	 *
	 * @param array<string, mixed>                  $stage      The stage.
	 * @param array<string, mixed>                  $last       The latest action at this step, or [].
	 * @param array{person: string, reader: string} $names      The person's display name ('' for a role), the reader's uid.
	 * @param string                                $previousAt When the step before was completed, '' when none.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/voorbeeldzaken-nota-board/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	public function row(array $stage, array $last, array $names, string $previousAt): array {
		$label = trim((string)($stage['label'] ?? ''));
		$status = (string)($stage['status'] ?? 'pending');
		$state = $this->state(status: $status, stage: $stage, last: $last, mine: $this->isReaders(stage: $stage, last: $last, reader: $names['reader']));

		$row = [
			'sequence' => (int)($stage['sequence'] ?? 0),
			'name' => $names['person'],
			'role' => $label,
			'state' => $state,
			'signed' => 'no',
			'at' => '',
			'waitingSince' => '',
			'comment' => trim((string)($last['comment'] ?? ($last['advice'] ?? ''))),
		];
		if ($names['person'] === '') {
			$row['name'] = $label;
			$row['role'] = '';
		}

		if ($status === 'decided') {
			$row['at'] = (string)($last['recordedAt'] ?? ($stage['decidedAt'] ?? ''));
			if ($state !== 'returned') {
				$row['signed'] = 'yes';
			}
		}

		if ($status === 'active') {
			$row['waitingSince'] = $previousAt;
		}

		return $row;
	}//end row()

	/**
	 * Whether the step is the reader's own.
	 *
	 * @param array<string, mixed> $stage  The stage.
	 * @param array<string, mixed> $last   The latest action at this step, or [].
	 * @param string               $reader The reader's uid.
	 *
	 * @return bool
	 */
	private function isReaders(array $stage, array $last, string $reader): bool {
		$person = $this->personOf(stage: $stage, last: $last);

		return $person !== '' && $person === $reader;
	}//end isReaders()

	/**
	 * The step's state word: submitted, approved, approvedWithRemark, returned,
	 * skipped, yours (the reader's own open step), active or pending.
	 *
	 * @param string               $status The stage's status.
	 * @param array<string, mixed> $stage  The stage.
	 * @param array<string, mixed> $last   The latest action at this step, or [].
	 * @param bool                 $mine   Whether the step is the reader's.
	 *
	 * @return string
	 */
	private function state(string $status, array $stage, array $last, bool $mine): string {
		if ($status === 'decided') {
			return $this->decidedState(stage: $stage, last: $last);
		}

		if ($status === 'active') {
			return $this->activeState(mine: $mine);
		}

		if ($status === 'skipped') {
			return 'skipped';
		}

		return 'pending';
	}//end state()

	/**
	 * The state word of an open step: the reader's own, or someone else's.
	 *
	 * @param bool $mine Whether the step is the reader's.
	 *
	 * @return string
	 */
	private function activeState(bool $mine): string {
		if ($mine === true) {
			return 'yours';
		}

		return 'active';
	}//end activeState()

	/**
	 * The state word of a decided step: returned, submitted, approvedWithRemark or approved.
	 *
	 * @param array<string, mixed> $stage The stage.
	 * @param array<string, mixed> $last  The latest action at this step, or [].
	 *
	 * @return string
	 */
	private function decidedState(array $stage, array $last): string {
		if ((string)($last['action'] ?? '') === 'returned' || (string)($stage['outcome'] ?? '') === 'returned') {
			return 'returned';
		}

		if ((string)($stage['stageType'] ?? '') === 'preparatory') {
			return 'submitted';
		}

		if (trim((string)($last['comment'] ?? '')) !== '') {
			return 'approvedWithRemark';
		}

		return 'approved';
	}//end decidedState()
}//end class
