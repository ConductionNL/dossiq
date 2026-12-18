<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use RuntimeException;

/**
 * A declared move on a loaded case: the ask, the case as read and the transition it takes.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class TransitionStep {
	/**
	 * Constructor.
	 *
	 * @param TransitionAsk        $ask        The move as asked.
	 * @param array<string, mixed> $caseData   The case.
	 * @param array<string, mixed> $transition The transition definition.
	 */
	public function __construct(
		public readonly TransitionAsk $ask,
		public readonly array $caseData,
		public readonly array $transition,
	) {
	}//end __construct()

	/**
	 * Refuse a transition that names no target status.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the transition names no target status.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function assertHasTarget(): void {
		if ($this->toStatus() === '') {
			throw new RuntimeException('transition_missing_to_status');
		}
	}//end assertHasTarget()

	/**
	 * The same move on another copy of the case, such as the one just saved.
	 *
	 * @param array<string, mixed> $caseData The case.
	 *
	 * @return self The move.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function withCaseData(array $caseData): self {
		return new self(ask: $this->ask, caseData: $caseData, transition: $this->transition);
	}//end withCaseData()

	/**
	 * The case's status: the statusType UUID the move starts from.
	 *
	 * @return string The status, or ''.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function currentId(): string {
		return (string)($this->caseData['status'] ?? '');
	}//end currentId()

	/**
	 * The status the transition enters.
	 *
	 * @return string The status, or ''.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function toStatus(): string {
		return (string)($this->transition['toStatus'] ?? '');
	}//end toStatus()

	/**
	 * The case's version as read, for the optimistic lock.
	 *
	 * @return int The `@self.version`, else the top-level version, else 0.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function readVersion(): int {
		return (int)(($this->caseData['@self']['version'] ?? ($this->caseData['version'] ?? 0)));
	}//end readVersion()

	/**
	 * What the status record of this move says.
	 *
	 * @param string|null                      $comment         The free-form comment.
	 * @param array<int, array<string, mixed>> $evaluatedGuards The guard evaluation results.
	 *
	 * @return array<string, mixed> The move as CaseMoveLedger records and dispatches it.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function move(?string $comment, array $evaluatedGuards): array {
		return [
			'fromStatus' => $this->currentId(),
			'toStatus' => $this->toStatus(),
			'label' => (string)($this->transition['label'] ?? ''),
			'comment' => $comment,
			'actor' => $this->ask->userId,
			'via' => $this->ask->via(),
			'evaluatedGuards' => $evaluatedGuards,
			'noWorkflowTemplate' => false,
		];
	}//end move()

	/**
	 * Refuse a move that does not start from the status the case is in.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the transition names another from-status.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function assertStartsFromCurrent(): void {
		$fromStatus = (string)($this->transition['fromStatus'] ?? '');
		if ($fromStatus !== '' && $fromStatus !== $this->currentId()) {
			throw new RefusedException(
				rule: 'transition-from-status-mismatch',
				sentence: 'This move does not start from the status the case is in.',
				status: RefusedException::STATUS_REFUSED,
			);
		}
	}//end assertStartsFromCurrent()
}//end class
