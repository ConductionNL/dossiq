<?php

/**
 * AdviceRowTask: the advice task a schema row was moved onto.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;

/**
 * Finds the advice task that stands for a schema row while `advice_store` is `task`.
 *
 * The task carries the row's once-key (`dossiq:<slug>/<uuid>`). While the
 * schemas are the store there is no task, so a caller falls back to the row.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class AdviceRowTask {

	/**
	 * Constructor.
	 *
	 * @param AdviceTaskStore        $store The advice_store gateway.
	 * @param EngineTaskKeyedGateway $tasks The seam onto OpenRegister's task engine.
	 */
	public function __construct(
		private readonly AdviceTaskStore $store,
		private readonly EngineTaskKeyedGateway $tasks,
	) {
	}//end __construct()

	/**
	 * The task a row was moved onto, or '' when it has none.
	 *
	 * @param string $slug  The row's schema slug (`adviesAanvraag`, `consultation`).
	 * @param string $rowId The row's uuid.
	 *
	 * @return string The task uuid, or ''.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function idOf(string $slug, string $rowId): string {
		$row = trim($rowId);
		if ($row === '' || $this->store->writesTasks() === false) {
			return '';
		}

		return $this->tasks->keyedTaskId(key: 'dossiq:' . $slug . '/' . $row);
	}//end idOf()
}//end class
