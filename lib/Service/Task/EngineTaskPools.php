<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the open engine tasks of one kind and offers a task to a new pool.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Task
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use Throwable;

/**
 * The pool half of the engine seam: which open tasks of a kind exist, and who may take one.
 *
 * Both calls go to OpenRegister's task service through the same resolution
 * as {@see EngineTaskGateway}. An engine without `findOpenByKind` answers null,
 * not an empty list: "cannot ask" is not "nothing open".
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */
class EngineTaskPools extends EngineTaskGateway {

	/**
	 * The open tasks of one kind, in the register's vocabulary; null when the engine cannot be asked.
	 *
	 * @param string $kind  The task kind.
	 * @param int    $limit The most tasks to read.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
	 */
	public function openOfKind(string $kind, int $limit=500): ?array {
		$service = $this->resolveService();
		if ($service === null || method_exists($service, 'findOpenByKind') === false) {
			return null;
		}

		$row  = new EngineTaskRow();
		$open = [];
		foreach ($service->findOpenByKind($kind, $limit) as $task) {
			$open[] = (array)$row->toArray(task: $task);
		}

		return $open;
	}//end openOfKind()

	/**
	 * Offer a task to a new candidate pool; true when the engine took it.
	 *
	 * @param string             $taskId The engine task uuid.
	 * @param array<int, string> $users  The candidate users.
	 * @param array<int, string> $groups The candidate groups.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
	 */
	public function offerTo(string $taskId, array $users, array $groups): bool {
		$service = $this->resolveService();
		if ($service === null) {
			return false;
		}

		try {
			$service->offer(new TaskActorRef(uuid: $taskId, actor: null), ['candidateUsers' => $users, 'candidateGroups' => $groups]);

			return true;
		} catch (Throwable $e) {
			return $this->engineRefused(
				sentence: 'Dossiq: the engine refused a new candidate pool',
				context: ['exception' => $e->getMessage(), 'task' => $taskId]
			);
		}
	}//end offerTo()
}//end class
