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

namespace OCA\Dossiq\Service\Task;

/**
 * What a task is completed with: which task, the form answers, the outcome word and the reason for it.
 *
 * @spec openspec/specs/task-management/spec.md
 */
final class EngineTaskCompletion {
	/**
	 * Constructor.
	 *
	 * @param string               $taskId  The task to complete.
	 * @param array<string, mixed> $data    The form answers, keyed by field.
	 * @param string               $outcome The outcome word the engine records.
	 * @param string|null          $comment Why, for an outcome that rejects or returns the work.
	 */
	public function __construct(
		public readonly string $taskId,
		public readonly array $data,
		public readonly string $outcome,
		public readonly ?string $comment = null,
	) {
	}//end __construct()
}//end class
