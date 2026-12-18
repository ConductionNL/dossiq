<?php

/**
 * The declared case action a task runs when it is completed.
 *
 * A task's completion effect used to be a list of handler names
 * (`effects[]`), each answered by dossiq's own ActionHandlerRegistry. The
 * declared-actions model moves that work into OpenRegister: the case schema
 * declares an action (`x-openregister-action`) whose steps are the effect,
 * and the task names that action's key as `completionAction`. Completing the
 * task then runs the action on the case as the person who completed it, with
 * OpenRegister's right, `when` and input checks and its one audit line.
 *
 * 🔴 THE TASK IS ALREADY COMPLETED WHEN THIS RUNS, SO IT NEVER THROWS. The
 * engine fires the terminal event after the commit; a refused or failed
 * action cannot take the completion back. It is logged as an error with the
 * task, the case, the key and OpenRegister's answer, so it is seen rather
 * than silently lost.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Task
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

namespace OCA\Dossiq\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinitionsInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRequest;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunnerInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Reads a task's completion action and runs it on the case.
 *
 * @spec openspec/specs/task-management/spec.md
 */
class TaskCompletionAction {

	/**
	 * The key under the task's dossiq metadata naming the action.
	 *
	 * @var string
	 */
	public const DECLARATION = 'completionAction';

	/**
	 * OpenRegister's schema mapper, resolved through the container.
	 *
	 * @var string
	 */
	private const SCHEMA_MAPPER = 'OCA\\OpenRegister\\Db\\SchemaMapper';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's services, which may be absent.
	 * @param LoggerInterface    $logger    The logger.
	 * @param IAppManager|null   $appManager Tells whether OpenRegister is installed before it is asked.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?IAppManager $appManager = null,
	) {
	}//end __construct()

	/**
	 * The declared action key a task names as its completion effect, '' for none.
	 *
	 * @param array<string, mixed> $task The task, as the engine answers it.
	 *
	 * @return string The action key.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function declaredOn(array $task): string {
		$metadata = ($task['metadata'] ?? []);
		if (is_array($metadata) === false) {
			return '';
		}

		$mine = ($metadata[TaskEffects::METADATA_KEY] ?? []);
		if (is_array($mine) === false) {
			return '';
		}

		$key = ($mine[self::DECLARATION] ?? '');
		if (is_string($key) === false) {
			return '';
		}

		return trim($key);
	}//end declaredOn()

	/**
	 * Run the action on the case; answers whether it ran.
	 *
	 * @param string               $key     The declared action key.
	 * @param string               $caseId  The case.
	 * @param array<string, mixed> $context The task id, for the log.
	 *
	 * @return bool True when OpenRegister ran it (2xx).
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function run(string $key, string $caseId, array $context=[]): bool {
		$where = ['action' => $key, 'case' => $caseId, 'task' => (string)($context['taskId'] ?? '')];

		try {
			$target = $this->targetFor(caseId: $caseId);
			if ($target === null) {
				$this->logger->error('Dossiq: a completed task names a completion action, and its case could not be read', $where);
				return false;
			}

			$runner = $this->container->get(ObjectActionRunnerInterface::class);
			$answer = $runner->run($target, new ObjectActionRequest(key: $key, given: []));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: a completed task\'s completion action could not run: '.$e->getMessage(), $where + ['exception' => $e]);
			return false;
		}

		$status = (int)($answer['status'] ?? 500);
		if ($status >= 300) {
			$this->logger->error(
				'Dossiq: a completed task\'s completion action was refused',
				$where + ['status' => $status, 'body' => ($answer['body'] ?? [])]
			);
			return false;
		}

		return true;
	}//end run()

	/**
	 * Whether the case's schema declares the action: true, false, or null when the case is not found.
	 *
	 * Asked BEFORE a task is completed, so a declaration that stopped
	 * resolving refuses the completion instead of completing without its
	 * effect (ADR-102, as `TaskEffects::unresolved()` does for `effects[]`).
	 * A store that cannot be read refuses too (decision 224, guards refuse
	 * when unsure): the error is logged and thrown as `unresolvable_effect`.
	 *
	 * @param string $key    The declared action key.
	 * @param string $caseId The case.
	 *
	 * @return bool|null The answer.
	 *
	 * @throws RuntimeException `unresolvable_effect:<key>` when the declarations cannot be read.
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function isDeclared(string $key, string $caseId): ?bool {
		try {
			$target = $this->targetFor(caseId: $caseId);
			if ($target === null) {
				return null;
			}

			// The register from the object: the target keeps its own private.
			$definitions = $this->container->get(ObjectActionDefinitionsInterface::class)->forSchema(
				$target->schema,
				$target->object->getRegister()
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: could not read the case schema\'s declared actions: '.$e->getMessage(), ['case' => $caseId]);
			throw new RuntimeException('unresolvable_effect:'.$key, 0, $e);
		}

		return array_key_exists($key, $definitions);
	}//end isDeclared()

	/**
	 * The case as OpenRegister's action target, or null when it cannot be read.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return ObjectActionTarget|null The target.
	 */
	private function targetFor(string $caseId): ?ObjectActionTarget {
		// Without OpenRegister there is no case to act on.
		if ($this->appManager?->isInstalled('openregister') === false) {
			return null;
		}

		$object = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService')->find(
			id: $caseId,
			options: new ObjectFindOptions()
		);
		if ($object === null) {
			return null;
		}

		$schema = $this->container->get(self::SCHEMA_MAPPER)->find($object->getSchema());

		return new ObjectActionTarget(
			object: $object,
			schema: $schema,
			register: (string)$object->getRegister(),
			schemaRef: (string)$object->getSchema()
		);
	}//end targetFor()
}//end class
