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

use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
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
	 * The route a committee referral of an objection took (design D1, D5).
	 *
	 * @var string
	 */
	public const ROUTE_OBJECTION = 'objection';

	/**
	 * The group a committee referral is offered to, as the Bezwaar advies flow's human steps are.
	 *
	 * @var string
	 */
	public const OBJECTION_GROUP = 'bezwaarcommissie';

	/**
	 * A moved row's state and outcome, per schema and row status (design D2, D4).
	 *
	 * An expired request ends `completed` with outcome `expired`, as the
	 * engine's timer path leaves one that expires while both stores run.
	 * `received` and `in_handling` are both taken (D4); `closed` is a
	 * completed advice the case worker processed.
	 *
	 * @var array<string, array<string, array{0: string, 1: string|null}>>
	 */
	private const MOVED_STATES = [
		'adviceRequestRecord' => [
			'requested' => ['available', null],
			'received' => ['done', 'received'],
			'expired' => ['done', 'expired'],
		],
		'consultation' => [
			'open' => ['available', null],
			'received' => ['active', null],
			'in_handling' => ['active', null],
			'advice_given' => ['done', 'received'],
			'closed' => ['done', 'received'],
			'withdrawn' => ['cancelled', null],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService   $settings The dossiq settings.
	 * @param EngineTaskKeyedGateway $tasks    The seam onto OpenRegister's task engine.
	 * @param IUserSession|null $session  Who answers an advice; none in a background job.
	 * @param AdvisoryBodyServiceInterface|null $bodies The advisory bodies, to find a body's portal account.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly EngineTaskKeyedGateway $tasks,
		private readonly ?IUserSession $session = null,
		private readonly ?AdvisoryBodyServiceInterface $bodies = null,
	) {
	}//end __construct()

	/**
	 * Which store advice requests are written to: `schema` or `task`.
	 *
	 * Only an explicit `task` selects the task store. An unset or empty setting
	 * reads as `schema` until a consultation keeps its question, extension and
	 * response on its task (dossiq#10899); any other value keeps the schemas
	 * too, so a typo keeps the store every reader still reads.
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
	 * The advice requests on a case, read from its advice tasks (advice-onto-task 4.3).
	 *
	 * Rows in the shape a reader of `adviceRequestRecord` knows: `id`, `subject`,
	 * `deadline` and `status` (`requested` while open; once finished
	 * `expired`, `withdrawn` for a cancelled task, else `received`). Null
	 * when the schemas are the store or the engine cannot be asked: the
	 * caller then knows nothing, which is not the same as no advice.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>|null The advice requests, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-overdue-advice-marker-reads-the-advice-the-case-holds-req-adv-task-03
	 */
	public function adviceRequestsOn(string $caseId): ?array {
		if ($this->writesTasks() === false) {
			return null;
		}

		$tasks = $this->tasks->tasksOnObject(objectUuid: $caseId);
		if ($tasks === null) {
			return null;
		}

		return self::adviceRequestsIn(tasks: $tasks);
	}//end adviceRequestsOn()

	/**
	 * The advice requests among a case's tasks, as rows.
	 *
	 * @param array<int, array<string, mixed>> $tasks The tasks on the case.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function adviceRequestsIn(array $tasks): array {
		$requests = [];
		$rows     = new AdviceTaskRow();
		foreach ($tasks as $task) {
			if (($task['kind'] ?? null) !== self::KIND) {
				continue;
			}

			$requests[] = $rows->fromTask(task: $task);
		}

		return $requests;
	}//end adviceRequestsIn()

	/**
	 * Write the task for an advice request on the case (`adviceRequestRecord`, design D2 stack A).
	 *
	 * @param array<string, mixed> $request The saved adviceRequestRecord payload.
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

		// In the row's state: a request whose deadline had already passed was expired on its first save.
		$built = $this->adviceRequestTask(request: $request, rowId: $rowId);
		return $this->write(...$this->inRowState(slug: 'adviceRequestRecord', built: $built, row: $request));
	}//end fileAdviceRequest()

	/**
	 * Carry an advice request's transition onto its task (design D2 stack A, `status`).
	 *
	 * `received` completes the task with outcome `received` and the advice
	 * text as its result, by the acting user, which the engine allows the assignee
	 * only. An external advice has no engine party who could complete it: its
	 * advisor answers through the case link or to the handler, so its task is
	 * completed by dossiq as the system actor (advice-onto-task 4.5, option B;
	 * the portal task path waits for eHerkenning). `expired` closes it through
	 * the engine's timer path. Any other status,
	 * the schema store, or a row written before `advice_store` was `task`
	 * (no keyed task) leaves the engine alone.
	 *
	 * @param string               $rowId  The adviceRequestRecord uuid.
	 * @param array<string, mixed> $update The patch the transition wrote on the row.
	 * @param array<string, mixed> $row    The row as saved; `type: extern` asks an external advisor.
	 *
	 * @return boolean Whether a task followed.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-external-advice-answered-outside-closes-its-task-req-adv-task-07
	 */
	public function followAdviceRequest(string $rowId, array $update, array $row = []): bool {
		$follower = new AdviceRequestTaskFollower(tasks: $this->tasks, store: $this, actor: $this->session?->getUser()?->getUID());

		return $follower->follow(rowId: $rowId, transition: ['update' => $update, 'row' => $row]);
	}//end followAdviceRequest()

	/**
	 * The advice request with this id, read from its task, or null when the schemas answer.
	 *
	 * Null under `schema`, and when no task carries the request's key or the
	 * engine cannot be asked, so the caller reads the row instead
	 * (advice-onto-task 4.10a).
	 *
	 * @param string $adviceId The advice request id.
	 *
	 * @return array<string, mixed>|null The request row, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function adviceRequest(string $adviceId): ?array {
		if ($this->writesTasks() === false) {
			return null;
		}

		return (new AdviceTaskLookup(tasks: $this->tasks))->find(adviceId: $adviceId);
	}//end adviceRequest()

	/**
	 * The follower that ends a consultation's task as its row ends (advice-onto-task 4.3).
	 *
	 * @return ConsultationTaskFollower
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function consultationFollower(): ConsultationTaskFollower {
		return new ConsultationTaskFollower(store: $this, tasks: $this->tasks, session: $this->session);
	}//end consultationFollower()

	/**
	 * Write the task for a consultation (design D2 stack B).
	 *
	 * A consultation of an active advisory body that holds a portal account
	 * becomes that account's portal task (design D7, REQ-ADV-TASK-08); any
	 * other keeps its assignee and the case link.
	 *
	 * @param array<string, mixed> $consultation The saved consultation data.
	 * @param string               $rowId        The saved row's uuid.
	 *
	 * @return string The task uuid, or '' when none was written.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function fileConsultation(array $consultation, string $rowId): string {
		if ($this->writesTasks() === false) {
			return '';
		}

		$built = (new AdvicePortalParty(bodies: $this->bodies))->address(
			built: $this->consultationTask(consultation: $consultation, rowId: $rowId),
			bodyId: (string)($consultation['advisoryBodyId'] ?? '')
		);

		return $this->write(...$built);
	}//end fileConsultation()

	/**
	 * Write the task for a committee referral of an objection (design D2 stack C, D5).
	 *
	 * The `bacAdviceRequest` keeps the Awb record; the task carries the
	 * referral's deadline and is offered to the committee's group. Its object
	 * is the objection the referral is on.
	 *
	 * @param array<string, mixed> $request The saved bacAdviceRequest.
	 * @param string               $rowId   The saved row's uuid.
	 *
	 * @return string The task uuid, or '' when none was written.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-objections-awb-record-stays-on-dossiq-req-adv-task-02
	 */
	public function fileObjectionReferral(array $request, string $rowId): string {
		if ($this->writesTasks() === false) {
			return '';
		}

		$metadata = $this->objectionMetadata(request: $request, rowId: $rowId);
		$task     = [
			'title'         => 'Advies van de bezwaaradviescommissie',
			'description'   => 'Het advies van de commissie over dit bezwaar (Awb art. 7:13).',
			'dueDate'       => (string)($request['deadline'] ?? ''),
			'assigneeGroup' => self::OBJECTION_GROUP,
			'requester'     => (string)($this->session?->getUser()?->getUID() ?? ''),
		];

		return $this->write(task: $task, metadata: $metadata, caseId: (string)($request['bezwaar'] ?? ''), rowId: $rowId);
	}//end fileObjectionReferral()

	/**
	 * The metadata of an objection referral: its route and legacy row, and the objection and committee it names.
	 *
	 * @param array<string, mixed> $request The referral.
	 * @param string               $rowId   The legacy row id.
	 *
	 * @return array<string, mixed>
	 */
	private function objectionMetadata(array $request, string $rowId): array {
		$metadata = $this->metadata(route: self::ROUTE_OBJECTION, legacyRef: 'bacAdviceRequest/' . $rowId);
		foreach (['bezwaar', 'committee'] as $field) {
			$value = trim((string)($request[$field] ?? ''));
			if ($value !== '') {
				$metadata[$field] = $value;
			}
		}

		return $metadata;
	}//end objectionMetadata()

	/**
	 * Move one existing row to its advice task, once (advice-onto-task 4.6).
	 *
	 * Idempotent on the row: a row whose keyed task exists is `present`. The
	 * task is written in the state the row is in, through the engine's
	 * trusted import, which accepts a task born completed.
	 *
	 * @param string               $slug `adviceRequestRecord` or `consultation`.
	 * @param array<string, mixed> $row  The stored row.
	 *
	 * @return string `moved`, `present`, `failed`, or `skipped` (unknown slug, no id or no case).
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function move(string $slug, array $row): string {
		$rowId = self::rowIdOf(row: $row);
		if (isset(self::MOVED_STATES[$slug]) === false || $rowId === '') {
			return 'skipped';
		}

		if ($this->tasks->keyedTaskId(key: 'dossiq:' . self::keyedName(slug: $slug) . '/' . $rowId) !== '') {
			return 'present';
		}

		$built = $this->builtFromRow(slug: $slug, row: $row);
		if (trim($built['caseId']) === '') {
			return 'skipped';
		}

		if ($this->write(...$built) === '') {
			return 'failed';
		}

		return 'moved';
	}//end move()

	/**
	 * A stored row's uuid.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return string The uuid, or an empty string.
	 */
	private static function rowIdOf(array $row): string {
		return trim((string)($row['id'] ?? ($row['uuid'] ?? '')));
	}//end rowIdOf()

	/**
	 * The name a moved row's task is keyed by: the schema's old Dutch name, which is stored data.
	 *
	 * @param string $slug `adviceRequestRecord` or `consultation`.
	 *
	 * @return string The key name.
	 */
	private static function keyedName(string $slug): string {
		if ($slug === 'adviceRequestRecord') {
			return 'adviesAanvraag';
		}

		return $slug;
	}//end keyedName()

	/**
	 * The task a stored row becomes, in the state the row is in.
	 *
	 * @param string               $slug `adviceRequestRecord` or `consultation`.
	 * @param array<string, mixed> $row  The stored row.
	 *
	 * @return array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string}
	 */
	private function builtFromRow(string $slug, array $row): array {
		$rowId = self::rowIdOf(row: $row);
		$built = $this->consultationTask(consultation: $row, rowId: $rowId);
		if ($slug === 'adviceRequestRecord') {
			$built = $this->adviceRequestTask(request: $row, rowId: $rowId);
		}

		$built = $this->inRowState(slug: $slug, built: $built, row: $row);
		if (($row['status'] ?? '') === 'closed') {
			$built['metadata']['processedAt'] = (string)($row['closedAt'] ?? '');
		}

		return $built;
	}//end builtFromRow()

	/**
	 * A built task set to the state and outcome its row's status maps to (design D2, D4).
	 *
	 * @param string $slug  `adviceRequestRecord` or `consultation`.
	 * @param array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string} $built The built task.
	 * @param array<string, mixed>                                                                           $row   The row, with its status.
	 *
	 * @return array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string}
	 */
	private function inRowState(string $slug, array $built, array $row): array {
		[$state, $outcome] = (self::MOVED_STATES[$slug][(string)($row['status'] ?? '')] ?? ['available', null]);
		$built['task']['status'] = $state;
		if ($outcome !== null) {
			$built['task']['outcome'] = $outcome;
		}

		return $built;
	}//end inRowState()

	/**
	 * The task an adviceRequestRecord row becomes (design D2 stack A), its metadata and its case.
	 *
	 * @param array<string, mixed> $request The adviceRequestRecord row or payload.
	 * @param string               $rowId   The row's uuid.
	 *
	 * @return array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string}
	 */
	private function adviceRequestTask(array $request, string $rowId): array {
		$advisor  = trim((string)($request['advisor'] ?? ''));
		$external = (($request['type'] ?? '') === 'extern');
		$metadata = $this->metadata(route: self::ROUTE_CASE, legacyRef: 'adviesAanvraag/' . $rowId);

		$task = self::requestedTask(request: $request, advisor: $advisor);
		if ($external === true) {
			// An organisation is never anybody's assignee: nobody is notified.
			unset($task['assignee']);
			$task['performerType']     = 'external';
			$metadata['externalParty'] = $advisor;
		}

		return ['task' => $task, 'metadata' => $metadata, 'caseId' => (string)($request['case'] ?? ''), 'rowId' => $rowId];
	}//end adviceRequestTask()

	/**
	 * The task an advice request asks of a user advisor.
	 *
	 * @param array<string, mixed> $request The advice request.
	 * @param string               $advisor The advisor, trimmed.
	 *
	 * @return array<string, string>
	 */
	private static function requestedTask(array $request, string $advisor): array {
		return [
			'title'         => (string)($request['subject'] ?? ''),
			'description'   => (string)($request['questions'] ?? ''),
			'dueDate'       => (string)($request['deadline'] ?? ''),
			'requester'     => (string)($request['requestedBy'] ?? ''),
			'performerType' => 'user',
			'assignee'      => $advisor,
		];
	}//end requestedTask()

	/**
	 * The task a consultation row becomes (design D2 stack B), its metadata and its case.
	 *
	 * @param array<string, mixed> $consultation The consultation row or data.
	 * @param string               $rowId        The row's uuid.
	 *
	 * @return array{task: array<string, mixed>, metadata: array<string, mixed>, caseId: string, rowId: string}
	 */
	private function consultationTask(array $consultation, string $rowId): array {
		$metadata = $this->metadata(route: self::ROUTE_CONSULTATION, legacyRef: 'consultation/' . $rowId);
		foreach (['consultationNumber', 'adviceAuthority', 'advisoryBodyId', 'decisionRef'] as $field) {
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

		return ['task' => $task, 'metadata' => $metadata, 'caseId' => (string)($consultation['parentCase'] ?? ''), 'rowId' => $rowId];
	}//end consultationTask()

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
		$task['status']   = ($task['status'] ?? 'available');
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
