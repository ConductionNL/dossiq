<?php

/**
 * Dossiq Advice Task Store.
 *
 * The one gateway between dossiq's advice requests and OpenRegister's task
 * engine during the dual-run of advice-onto-task. Both writers of an advice
 * request (`AdviceService` for an advice request on the case,
 * `ConsultationService` for a consultation) call it after they saved their
 * schema row, and it decides from the `advice_store` setting whether a task of
 * kind `advice` is written beside that row.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCP\IUserSession;

/**
 * Writes an advice request as an OpenRegister task when `advice_store` says so.
 *
 * DUAL-RUN: the schema row stays the store the reads use until task 4.3, and
 * is written first by the caller. The task is written second and a failure to
 * write it never fails the request: the gateway logs and answers ''.
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
class AdviceTaskStore {

	/**
	 * The app setting that names the store.
	 *
	 * @var string
	 */
	public const SETTING = 'advice_store';

	/**
	 * The schemas are the store (the default).
	 *
	 * @var string
	 */
	public const STORE_SCHEMA = 'schema';

	/**
	 * The task engine is the store; the schema row is still written alongside.
	 *
	 * @var string
	 */
	public const STORE_TASK = 'task';

	/**
	 * The task kind every advice request carries (design D1).
	 *
	 * @var string
	 */
	public const KIND = 'advice';

	/**
	 * The route an advice request on the case took (design D1).
	 *
	 * @var string
	 */
	public const ROUTE_CASE = 'case';

	/**
	 * The route a consultation took (design D1).
	 *
	 * @var string
	 */
	public const ROUTE_CONSULTATION = 'consultation';

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settings The dossiq settings.
	 * @param EngineTaskKeyedGateway $tasks    The seam onto OpenRegister's task engine.
	 * @param IUserSession|null $session  Who answers an advice; none in a background job.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly EngineTaskKeyedGateway $tasks,
		private readonly ?IUserSession $session = null,
	) {
	}//end __construct()

	/**
	 * Which store advice requests are written to: `schema` or `task`.
	 *
	 * Anything other than `task` reads as `schema`, so a typo keeps the store
	 * every reader still reads.
	 *
	 * @return string The store.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
	 */
	public function store(): string {
		$value = strtolower(trim($this->settings->getConfigValue(self::SETTING, self::STORE_SCHEMA)));
		if ($value === self::STORE_TASK) {
			return self::STORE_TASK;
		}

		return self::STORE_SCHEMA;
	}//end store()

	/**
	 * Whether advice requests are written as tasks.
	 *
	 * @return boolean True when `advice_store` is `task`.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
	 */
	public function writesTasks(): bool {
		return $this->store() === self::STORE_TASK;
	}//end writesTasks()

	/**
	 * Write the task for an advice request on the case (`adviesAanvraag`, design D2 stack A).
	 *
	 * @param array<string, mixed> $request The saved adviesAanvraag payload.
	 * @param string               $rowId   The saved row's uuid.
	 *
	 * @return string The task uuid, or '' when none was written.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
	 */
	public function fileAdviceRequest(array $request, string $rowId): string {
		if ($this->writesTasks() === false) {
			return '';
		}

		$advisor  = trim((string)($request['advisor'] ?? ''));
		$external = (($request['type'] ?? '') === 'extern');
		$metadata = $this->metadata(route: self::ROUTE_CASE, legacyRef: 'adviesAanvraag/' . $rowId);

		$task = [
			'title'         => (string)($request['subject'] ?? ''),
			'description'   => (string)($request['questions'] ?? ''),
			'dueDate'       => (string)($request['deadline'] ?? ''),
			'requester'     => (string)($request['requestedBy'] ?? ''),
			'performerType' => 'user',
			'assignee'      => $advisor,
		];
		if ($external === true) {
			// An organisation is never anybody's assignee: nobody is notified.
			unset($task['assignee']);
			$task['performerType']     = 'external';
			$metadata['externalParty'] = $advisor;
		}

		return $this->write(task: $task, metadata: $metadata, caseId: (string)($request['case'] ?? ''), rowId: $rowId);
	}//end fileAdviceRequest()

	/**
	 * Carry an advice request's transition onto its task (design D2 stack A, `status`).
	 *
	 * `received` completes the task with outcome `received` and the advice
	 * text as its result, by the acting user, which the engine allows the assignee
	 * only (an external advisor answers through the portal task, D7).
	 * `expired` closes it through the engine's timer path. Any other status,
	 * the schema store, or a row written before `advice_store` was `task`
	 * (no keyed task) leaves the engine alone.
	 *
	 * @param string               $rowId  The adviesAanvraag uuid.
	 * @param array<string, mixed> $update The patch the transition wrote on the row.
	 *
	 * @return boolean Whether a task followed.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function followAdviceRequest(string $rowId, array $update): bool {
		$status = (string)($update['status'] ?? '');
		if (in_array($status, ['received', 'expired'], true) === false || $this->writesTasks() === false) {
			return false;
		}

		$taskId = $this->tasks->keyedTaskId(key: 'dossiq:adviesAanvraag/' . trim($rowId));
		if ($taskId === '') {
			return false;
		}

		if ($status === 'expired') {
			return $this->tasks->closeAsExpired(taskId: $taskId, reason: 'The advice deadline passed.');
		}

		// The advice text is the answer's result. The conclusion and the
		// conditions are not sent: the engine refuses answer fields a task
		// does not declare, and an advice task declares no form yet.
		$resultText = null;
		if (is_string($update['adviceText'] ?? null) === true && trim($update['adviceText']) !== '') {
			$resultText = $update['adviceText'];
		}

		return $this->tasks->complete(
			taskId: $taskId,
			data: [],
			outcome: 'received',
			actor: $this->session?->getUser()?->getUID(),
			resultText: $resultText
		);
	}//end followAdviceRequest()

	/**
	 * Write the task for a consultation (design D2 stack B).
	 *
	 * @param array<string, mixed> $consultation The saved consultation data.
	 * @param string               $rowId        The saved row's uuid.
	 *
	 * @return string The task uuid, or '' when none was written.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
	 */
	public function fileConsultation(array $consultation, string $rowId): string {
		if ($this->writesTasks() === false) {
			return '';
		}

		$metadata = $this->metadata(route: self::ROUTE_CONSULTATION, legacyRef: 'consultation/' . $rowId);
		foreach (['consultationNumber', 'adviceAuthority', 'advisoryBodyId'] as $field) {
			$value = trim((string)($consultation[$field] ?? ''));
			if ($value !== '') {
				$metadata[$field] = $value;
			}
		}

		$metadata['mandatory'] = (($consultation['mandatory'] ?? false) === true);

		$priority = 'normal';
		if (($consultation['priority'] ?? '') === 'spoed') {
			$priority = 'high';
		}

		$task = [
			'title'       => (string)($consultation['subject'] ?? ''),
			'description' => (string)($consultation['questionFormulation'] ?? ''),
			'dueDate'     => (string)($consultation['latestResponseDate'] ?? ''),
			'priority'    => $priority,
			'assignee'    => (string)($consultation['assignee'] ?? ''),
			'requester'   => (string)($consultation['applicant'] ?? ''),
		];

		return $this->write(task: $task, metadata: $metadata, caseId: (string)($consultation['parentCase'] ?? ''), rowId: $rowId);
	}//end fileConsultation()

	/**
	 * The metadata every advice task carries.
	 *
	 * @param string $route     The route the request took.
	 * @param string $legacyRef `<slug>/<uuid>` of the schema row written alongside.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function metadata(string $route, string $legacyRef): array {
		return ['route' => $route, 'legacyRef' => $legacyRef];
	}//end metadata()

	/**
	 * Hand the task to the engine, keyed on its schema row so it is written once.
	 *
	 * @param array<string, mixed> $task     The task fields, in the shape EngineTaskGateway reads.
	 * @param array<string, mixed> $metadata The task metadata.
	 * @param string               $caseId   The case the advice is asked on.
	 * @param string               $rowId    The schema row's uuid.
	 *
	 * @return string The task uuid, or '' when none was written.
	 */
	private function write(array $task, array $metadata, string $caseId, string $rowId): string {
		if (trim($caseId) === '' || trim($rowId) === '') {
			return '';
		}

		$task['kind']     = self::KIND;
		$task['status']   = 'available';
		$task['onceKey']  = 'dossiq:' . $metadata['legacyRef'];
		$task['metadata'] = $metadata;

		// The requester acts; a request without one is written by the system.
		$actor = trim((string)($task['requester'] ?? ''));
		if ($actor === '') {
			$actor = null;
		}

		return $this->tasks->mirrorImport(task: $task, caseId: $caseId, actor: $actor);
	}//end write()
}//end class
