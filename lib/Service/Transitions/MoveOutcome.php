<?php

/**
 * Dossiq status transitions: what the caller is told a carried-out move did.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use Psr\Log\LoggerInterface;

/**
 * The answer of a carried-out move: `ok`, or `partial` with the actions that did not run.
 *
 * 🔴 A FAILED ACTION DOES NOT ROLL THE TRANSITION BACK, AND SHOULD NOT. The
 * status is committed and the status record written before any action runs
 * (REQ-STE-5-002), so by the time an action fails the case HAS moved and its
 * history says so. A 5xx would tell the handler the move did not happen, which
 * is false. `partial` is the honest third answer: the move happened, some of
 * the work it should have brought did not, and the caller is told which. The
 * HTTP status stays 200. Before this answer existed a day of refused
 * `createTask` actions answered `ok` while the handler got none of the work.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class MoveOutcome {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Notes a move whose actions did not all run
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The answer of a carried-out move.
	 *
	 * @param string                                                              $caseId   Case UUID, for the log line.
	 * @param array{0: array<string, mixed>, 1: array<int, array<string, mixed>>} $recorded The status record and the dispatched actions.
	 *
	 * @return array{
	 *     status: string,
	 *     statusRecord: array<string, mixed>,
	 *     dispatchedActions: array<int, array<string, mixed>>,
	 *     failedActions: array<int, array{type: string, error: string}>,
	 * }
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function answer(string $caseId, array $recorded): array {
		[$record, $dispatched] = $recorded;
		$failed = $this->failedActions(dispatched: $dispatched);

		$status = 'ok';
		if ($failed !== []) {
			$status = 'partial';
			$this->warnFailed(caseId: $caseId, failed: $failed);
		}

		return [
			'status' => $status,
			'statusRecord' => $record,
			'dispatchedActions' => $dispatched,
			'failedActions' => $failed,
		];
	}//end answer()

	/**
	 * Log that the status moved while some of its actions did not run.
	 *
	 * @param string            $caseId The case UUID.
	 * @param array<int, mixed> $failed The failed action rows.
	 *
	 * @return void
	 */
	private function warnFailed(string $caseId, array $failed): void {
		$this->logger->warning(
			'Dossiq status move: the status moved but {count} of its actions did not run',
			['count' => count($failed), 'case' => $caseId, 'failed' => $failed],
		);
	}//end warnFailed()

	/**
	 * The dispatched actions that did not run, in dispatch order.
	 *
	 * @param array<int, mixed> $dispatched The dispatcher's result rows.
	 *
	 * @return array<int, array{type: string, error: string}>
	 */
	private function failedActions(array $dispatched): array {
		$failed = [];
		foreach ($dispatched as $row) {
			// ABSENT reads as ok: the real dispatcher always sets it.
			if (is_array($row) === false || ($row['ok'] ?? true) !== false) {
				continue;
			}

			$failed[] = [
				'type' => (string)($row['type'] ?? ''),
				'error' => (string)($row['error'] ?? 'action_failed'),
			];
		}

		return $failed;
	}//end failedActions()
}//end class
