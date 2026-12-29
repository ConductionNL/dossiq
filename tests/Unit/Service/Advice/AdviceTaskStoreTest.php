<?php

/**
 * Tests for AdviceTaskStore.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The advice_store setting and the advice task written beside the schema row.
 *
 * @covers \OCA\Dossiq\Service\Advice\AdviceTaskStore
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advice-request-runs-as-an-openregister-task-req-adv-task-01
 * @uses \OCA\Dossiq\Service\Advice\AdviceTaskRow
 * @uses \OCA\Dossiq\Service\Advice\ConsultationTaskFollower
 * @uses \OCA\Dossiq\Service\Advice\AdvicePortalParty
 * @uses \OCA\Dossiq\Portal\PortalTaskSeam
 */
class AdviceTaskStoreTest extends TestCase {

	/**
	 * What the engine was handed, per call.
	 *
	 * @var list<array{task: array<string, mixed>, caseId: string, actor: ?string}>
	 */
	private array $written = [];

	/**
	 * A store on the given setting value, recording every engine write.
	 *
	 * @param string                                   $setting The advice_store value.
	 * @param array<string, array<string, mixed>>|null $bodies  The advisory bodies by uuid, or null for none wired.
	 *
	 * @return AdviceTaskStore
	 */
	private function store(string $setting, ?array $bodies = null): AdviceTaskStore {
		// SettingsService&MockObject $settings
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key, string $default = '') use ($setting): string {
				if ($key === AdviceTaskStore::SETTING) {
					return $setting;
				}

				return $default;
			}
		);

		// EngineTaskKeyedGateway&MockObject $tasks
		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('mirrorImport')->willReturnCallback(
			function (array $task, string $caseId, ?string $actor): string {
				$this->written[] = ['task' => $task, 'caseId' => $caseId, 'actor' => $actor];
				return 'task-' . count($this->written);
			}
		);

		$registry = null;
		if ($bodies !== null) {
			// AdvisoryBodyServiceInterface&MockObject $registry
			$registry = $this->createMock(AdvisoryBodyServiceInterface::class);
			$registry->method('findById')->willReturnCallback(static fn (string $id): ?array => ($bodies[$id] ?? null));
		}

		return new AdviceTaskStore(settings: $settings, tasks: $tasks, bodies: $registry);
	}//end store()

	/**
	 * An adviesAanvraag payload as AdviceService saves it.
	 *
	 * @param string $type intern or extern.
	 *
	 * @return array<string, mixed>
	 */
	private static function request(string $type = 'intern'): array {
		return [
			'case' => 'case-1',
			'requestedBy' => 'behandelaar',
			'advisor' => 'welstand',
			'type' => $type,
			'subject' => 'Gevelwijziging',
			'deadline' => '2026-11-20',
			'status' => 'requested',
			'questions' => 'Past de gevel?',
		];
	}//end request()

	/**
	 * `task` and an unset setting select the task store; `schema` and a typo keep the schemas.
	 *
	 * @return void
	 */
	public function testOnlyTaskSelectsTheTaskStore(): void {
		$this->assertSame(expected: 'task', actual: $this->store(setting: ' Task ')->store());
		$this->assertTrue(condition: $this->store(setting: 'task')->writesTasks());
		foreach (['schema', ' Schema ', 'tasks'] as $value) {
			$this->assertSame(expected: 'schema', actual: $this->store(setting: $value)->store(), message: $value);
			$this->assertFalse(condition: $this->store(setting: $value)->writesTasks(), message: $value);
		}
	}//end testOnlyTaskSelectsTheTaskStore()

	/**
	 * An instance that never set `advice_store` stores advice as tasks (the default since design decision 7).
	 *
	 * @return void
	 */
	public function testAnUnsetSettingSelectsTheTaskStore(): void {
		// SettingsService&MockObject $settings: the app config answers the default it is given.
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => $default
		);
		$store = new AdviceTaskStore(
			settings: $settings,
			tasks: $this->createMock(EngineTaskKeyedGateway::class)
		);

		$this->assertSame(expected: 'task', actual: $store->store());
		$this->assertTrue(condition: $store->writesTasks());
		$this->assertSame(expected: 'task', actual: $this->store(setting: '')->store());
	}//end testAnUnsetSettingSelectsTheTaskStore()

	/**
	 * With the schema store nothing reaches the engine.
	 *
	 * @return void
	 */
	public function testTheSchemaStoreWritesNoTask(): void {
		$store = $this->store(setting: 'schema');

		$this->assertSame(expected: '', actual: $store->fileAdviceRequest(request: self::request(), rowId: 'row-1'));
		$this->assertSame(expected: '', actual: $store->fileConsultation(consultation: ['parentCase' => 'case-1'], rowId: 'row-2'));
		$this->assertSame(expected: [], actual: $this->written);
	}//end testTheSchemaStoreWritesNoTask()

	/**
	 * A request is read from its task under `task` only; under `schema` the engine is not asked.
	 *
	 * @return void
	 */
	public function testAnAdviceRequestIsReadFromItsTaskUnderTheTaskStoreOnly(): void {
		foreach (['schema' => 0, 'task' => 1] as $setting => $asked) {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getConfigValue')->willReturn($setting);
			$tasks = $this->createMock(EngineTaskKeyedGateway::class);
			$tasks->expects($this->exactly($asked))->method('keyedTaskId')->with('dossiq:adviesAanvraag/row-1')->willReturn('task-1');
			$tasks->method('find')->willReturn(['id' => 'task-1', 'objectUuid' => 'case-1']);
			$tasks->method('tasksOnObject')->willReturn([['uuid' => 'task-1', 'title' => 'Gevel', 'state' => 'available', 'isTerminal' => false, 'outcome' => null, 'dueAt' => '', 'assignee' => 'welstand', 'metadata' => []]]);

			$row = (new AdviceTaskStore(settings: $settings, tasks: $tasks))->lookup()?->find(adviceId: 'row-1');
			if ($setting === 'schema') {
				$this->assertNull($row);
				continue;
			}

			$this->assertSame(expected: 'row-1', actual: $row['id']);
			$this->assertSame(expected: 'case-1', actual: $row['case']);
		}
	}//end testAnAdviceRequestIsReadFromItsTaskUnderTheTaskStoreOnly()

	/**
	 * Asking Welstand for advice writes one advice task on the case, assigned and due.
	 *
	 * @return void
	 */
	public function testAnInternalAdviceRequestIsAnAssignedAdviceTask(): void {
		$id = $this->store(setting: 'task')->fileAdviceRequest(request: self::request(), rowId: 'row-1');

		$this->assertSame(expected: 'task-1', actual: $id);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$this->assertSame(expected: 'case-1', actual: $this->written[0]['caseId']);
		$this->assertSame(expected: 'behandelaar', actual: $this->written[0]['actor']);
		$this->assertSame(
			expected: [
				'title' => 'Gevelwijziging',
				'description' => 'Past de gevel?',
				'dueDate' => '2026-11-20',
				'requester' => 'behandelaar',
				'performerType' => 'user',
				'assignee' => 'welstand',
				'status' => 'available',
				'kind' => 'advice',
				'onceKey' => 'dossiq:adviesAanvraag/row-1',
				'metadata' => ['route' => 'case', 'legacyRef' => 'adviesAanvraag/row-1'],
			],
			actual: $this->written[0]['task']
		);
	}//end testAnInternalAdviceRequestIsAnAssignedAdviceTask()

	/**
	 * A request the timer expired on its first save is written as an expired task, not an open one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testARequestExpiredOnItsFirstSaveIsWrittenExpired(): void {
		$this->store(setting: 'task')->fileAdviceRequest(request: array_merge(self::request(), ['status' => 'expired']), rowId: 'row-1');

		$this->assertSame(expected: 'done', actual: $this->written[0]['task']['status']);
		$this->assertSame(expected: 'expired', actual: $this->written[0]['task']['outcome']);
	}//end testARequestExpiredOnItsFirstSaveIsWrittenExpired()

	/**
	 * An external advisor is a party on the task, never its assignee.
	 *
	 * @return void
	 */
	public function testAnExternalAdvisorIsNotTheAssignee(): void {
		$this->store(setting: 'task')->fileAdviceRequest(request: ['advisor' => 'Veiligheidsregio'] + self::request(type: 'extern'), rowId: 'row-1');

		$task = $this->written[0]['task'];
		$this->assertSame(expected: 'external', actual: $task['performerType']);
		$this->assertArrayNotHasKey(key: 'assignee', array: $task);
		$this->assertSame(expected: 'Veiligheidsregio', actual: $task['metadata']['externalParty']);
	}//end testAnExternalAdvisorIsNotTheAssignee()

	/**
	 * A consultation writes its advice task with its number, body, urgency and mandate.
	 *
	 * @return void
	 */
	public function testAConsultationIsAnAdviceTaskOnItsParentCase(): void {
		$this->store(setting: 'task')->fileConsultation(
			consultation: [
				'parentCase' => 'case-9',
				'consultationNumber' => 'ADV-2026-0007',
				'adviceAuthority' => 'Brandweer',
				'subject' => 'Vluchtwegen',
				'questionFormulation' => 'Voldoen de vluchtwegen?',
				'latestResponseDate' => '2026-12-31',
				'priority' => 'spoed',
				'mandatory' => true,
				'applicant' => 'jan',
			],
			rowId: 'row-7'
		);

		$written = $this->written[0];
		$this->assertSame(expected: 'case-9', actual: $written['caseId']);
		$this->assertSame(expected: 'jan', actual: $written['actor']);
		$this->assertSame(expected: 'advice', actual: $written['task']['kind']);
		$this->assertSame(expected: 'high', actual: $written['task']['priority']);
		$this->assertSame(expected: '2026-12-31', actual: $written['task']['dueDate']);
		$this->assertSame(expected: 'Vluchtwegen', actual: $written['task']['title']);
		$this->assertSame(expected: 'Voldoen de vluchtwegen?', actual: $written['task']['description']);
		$this->assertSame(expected: 'dossiq:consultation/row-7', actual: $written['task']['onceKey']);
		$this->assertSame(
			expected: [
				'route' => 'consultation',
				'legacyRef' => 'consultation/row-7',
				'consultationNumber' => 'ADV-2026-0007',
				'adviceAuthority' => 'Brandweer',
				'mandatory' => true,
			],
			actual: $written['task']['metadata']
		);
	}//end testAConsultationIsAnAdviceTaskOnItsParentCase()

	/**
	 * An advisory body with a portal account gets the advice as its portal task (REQ-ADV-TASK-08).
	 *
	 * @return void
	 */
	public function testAnAdvisoryBodyWithAPortalAccountIsThePortalParty(): void {
		$body = ['name' => 'Welstandscommissie', 'active' => true, 'portalSubject' => 'welstand@example.org'];
		$this->store(setting: 'task', bodies: ['body-1' => $body])->fileConsultation(
			consultation: ['parentCase' => 'case-9', 'advisoryBodyId' => 'body-1', 'latestResponseDate' => '2026-11-20', 'assignee' => 'jan'],
			rowId: 'row-7'
		);

		$task = $this->written[0]['task'];
		$this->assertSame(expected: 'advice', actual: $task['kind']);
		$this->assertSame(expected: '2026-11-20', actual: $task['dueDate']);
		$this->assertSame(expected: 'external', actual: $task['performerType']);
		$this->assertSame(expected: 'party:welstand@example.org', actual: $task['assignee']);
		$this->assertSame(expected: ['app' => 'dossiq', 'action' => 'completeAdviceTask'], actual: $task['metadata']['completeVia']);
		$this->assertSame(expected: 'party:welstand@example.org', actual: $task['metadata']['partyReference']);
		$this->assertSame(
			expected: ['required' => false, 'maxFiles' => 1, 'acceptedTypes' => ['application/pdf'], 'maxSizeBytes' => 10485760],
			actual: $task['metadata']['upload']
		);
	}//end testAnAdvisoryBodyWithAPortalAccountIsThePortalParty()

	/**
	 * A body without a usable portal account, an inactive one or an unknown one keeps the case link.
	 *
	 * @return void
	 */
	public function testABodyWithoutAPortalAccountKeepsTheCaseLink(): void {
		$bodies = [
			'none' => ['name' => 'Veiligheidsregio', 'active' => true],
			'inactive' => ['name' => 'Oud', 'active' => false, 'portalSubject' => 'oud'],
			'spaced' => ['name' => 'Fout', 'portalSubject' => 'a b'],
		];
		$store = $this->store(setting: 'task', bodies: $bodies);
		foreach (['none', 'inactive', 'spaced', 'unknown'] as $i => $bodyId) {
			$store->fileConsultation(consultation: ['parentCase' => 'case-9', 'advisoryBodyId' => $bodyId, 'assignee' => 'jan'], rowId: 'row-' . $i);
		}

		foreach ($this->written as $written) {
			$this->assertSame(expected: 'jan', actual: $written['task']['assignee']);
			$this->assertArrayNotHasKey(key: 'completeVia', array: $written['task']['metadata']);
			$this->assertArrayNotHasKey(key: 'performerType', array: $written['task']);
		}

		$this->assertCount(expectedCount: 4, haystack: $this->written);
	}//end testABodyWithoutAPortalAccountKeepsTheCaseLink()

	/**
	 * Without the advisory body registry wired, a consultation keeps its assignee.
	 *
	 * @return void
	 */
	public function testNoRegistryKeepsTheAssignee(): void {
		$consultation = ['parentCase' => 'case-9', 'advisoryBodyId' => 'body-1', 'assignee' => 'jan'];
		$this->store(setting: 'task')->fileConsultation(consultation: $consultation, rowId: 'row-7');

		$this->assertSame(expected: 'jan', actual: $this->written[0]['task']['assignee']);
	}//end testNoRegistryKeepsTheAssignee()

	/**
	 * A normal consultation without a requester is written by the system at normal priority.
	 *
	 * @return void
	 */
	public function testANormalConsultationWithoutApplicantIsWrittenBySystem(): void {
		$this->store(setting: 'task')->fileConsultation(consultation: ['parentCase' => 'case-9', 'priority' => 'normaal'], rowId: 'row-7');

		$this->assertNull(actual: $this->written[0]['actor']);
		$this->assertSame(expected: 'normal', actual: $this->written[0]['task']['priority']);
		$this->assertFalse(condition: $this->written[0]['task']['metadata']['mandatory']);
	}//end testANormalConsultationWithoutApplicantIsWrittenBySystem()

	/**
	 * Without a case or a schema row there is nothing to key the task on: nothing is written.
	 *
	 * @return void
	 */
	public function testNoCaseOrNoRowWritesNothing(): void {
		$store = $this->store(setting: 'task');

		$this->assertSame(expected: '', actual: $store->fileAdviceRequest(request: ['case' => ''] + self::request(), rowId: 'row-1'));
		$this->assertSame(expected: '', actual: $store->fileAdviceRequest(request: self::request(), rowId: ' '));
		$this->assertSame(expected: [], actual: $this->written);
	}//end testNoCaseOrNoRowWritesNothing()
	/**
	 * A store over an engine that knows the given keys, recording the verbs it is asked for.
	 *
	 * @param string            $setting The advice_store value.
	 * @param array<string,string> $keys Key => task uuid.
	 * @param string|null       $uid     The acting user, or null for none.
	 *
	 * @return array{0: AdviceTaskStore, 1: \ArrayObject<int, array<string, mixed>>}
	 */
	private function following(string $setting, array $keys, ?string $uid = 'welstand'): array {
		$verbs = new \ArrayObject();

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			function (string $key, string $default = '') use ($setting): string {
				if ($key === AdviceTaskStore::SETTING) {
					return $setting;
				}

				return $default;
			}
		);

		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturnCallback(fn (string $key): string => ($keys[$key] ?? ''));
		$tasks->method('closeAsExpired')->willReturnCallback(
			function (string $taskId, string $reason) use ($verbs): bool {
				$verbs[] = ['closeAsExpired' => $taskId];
				return true;
			}
		);
		$tasks->method('completeWithResult')->willReturnCallback(
			function (string $taskId, string $outcome, ?string $resultText, ?string $actor) use ($verbs): bool {
				$verbs[] = ['complete' => compact('taskId', 'outcome', 'resultText', 'actor')];
				return true;
			}
		);
		$tasks->method('completeLateWithResult')->willReturnCallback(
			function (string $taskId, ?string $resultText, ?string $actor) use ($verbs): bool {
				$verbs[] = ['completeLate' => compact('taskId', 'resultText', 'actor')];
				return true;
			}
		);
		$tasks->method('closeBySystem')->willReturnCallback(
			function (string $taskId, string $outcome, string $reason) use ($verbs): bool {
				$verbs[] = ['closeBySystem' => compact('taskId', 'outcome')];
				return true;
			}
		);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return [new AdviceTaskStore(settings: $settings, tasks: $tasks, session: $session), $verbs];
	}//end following()

	/**
	 * A received advice completes its task as received, by the advisor, with the advice text as result.
	 *
	 * @return void
	 */
	public function testAReceivedAdviceCompletesItsTask(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);

		$followed = $store->followAdviceRequest(
			rowId: 'row-1',
			update: ['status' => 'received', 'conclusion' => 'positive', 'adviceText' => 'Akkoord', 'receivedAt' => 'now']
		);

		$this->assertTrue(condition: $followed);
		$this->assertSame(
			expected: [['complete' => ['taskId' => 'task-1', 'outcome' => 'received', 'resultText' => 'Akkoord', 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testAReceivedAdviceCompletesItsTask()

	/**
	 * An external advice recorded as received is completed by dossiq, since no engine party can (4.5).
	 *
	 * @return void
	 */
	public function testAReceivedExternalAdviceIsClosedByDossiq(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);

		$this->assertTrue(
			condition: $store->followAdviceRequest(
				rowId: 'row-1',
				update: ['status' => 'received', 'adviceText' => 'Akkoord'],
				row: ['type' => 'extern']
			)
		);
		$this->assertSame(expected: [['closeBySystem' => ['taskId' => 'task-1', 'outcome' => 'received']]], actual: $verbs->getArrayCopy());

		// Its deadline still closes it through the timer path.
		$store->followAdviceRequest(rowId: 'row-1', update: ['status' => 'expired'], row: ['type' => 'extern']);
		$this->assertSame(expected: ['closeAsExpired' => 'task-1'], actual: $verbs[1]);
	}//end testAReceivedExternalAdviceIsClosedByDossiq()

	/**
	 * Without advice text the result is empty; in a background job there is no actor.
	 *
	 * @return void
	 */
	public function testAReceivedAdviceWithoutTextOrUser(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1'], uid: null);

		$store->followAdviceRequest(rowId: 'row-1', update: ['status' => 'received', 'adviceText' => '  ']);

		$this->assertNull(actual: $verbs[0]['complete']['resultText']);
		$this->assertNull(actual: $verbs[0]['complete']['actor']);
	}//end testAReceivedAdviceWithoutTextOrUser()

	/**
	 * An expired advice closes its task on the deadline.
	 *
	 * @return void
	 */
	public function testAnExpiredAdviceClosesItsTask(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);

		$this->assertTrue(condition: $store->followAdviceRequest(rowId: ' row-1 ', update: ['status' => 'expired']));
		$this->assertSame(expected: [['closeAsExpired' => 'task-1']], actual: $verbs->getArrayCopy());
	}//end testAnExpiredAdviceClosesItsTask()

	/**
	 * Another status, the schema store, or a row without a task leaves the engine alone.
	 *
	 * @return void
	 */
	public function testNothingFollowsWithoutATaskOrAFollowingStatus(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);
		$this->assertFalse(condition: $store->followAdviceRequest(rowId: 'row-1', update: ['status' => 'requested']));
		$this->assertFalse(condition: $store->followAdviceRequest(rowId: 'row-1', update: ['deadline' => '2026-12-31']));
		$this->assertFalse(condition: $store->followAdviceRequest(rowId: 'row-2', update: ['status' => 'received']));

		[$schemaStore, $schemaVerbs] = $this->following(setting: 'schema', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);
		$this->assertFalse(condition: $schemaStore->followAdviceRequest(rowId: 'row-1', update: ['status' => 'expired']));

		$this->assertSame(expected: [], actual: $verbs->getArrayCopy());
		$this->assertSame(expected: [], actual: $schemaVerbs->getArrayCopy());
	}//end testNothingFollowsWithoutATaskOrAFollowingStatus()

	/**
	 * The consultation follower works through this store's engine seam and setting.
	 *
	 * @return void
	 */
	public function testTheConsultationFollowerUsesThisStore(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);
		$this->assertTrue(condition: $store->consultationFollower()->follow(rowId: 'cn-1', update: ['status' => 'advice_uitgebracht']));
		$this->assertSame(expected: 'task-1', actual: $verbs[0]['complete']['taskId']);
		$this->assertSame(expected: 'welstand', actual: $verbs[0]['complete']['actor']);

		[$schemaStore, $schemaVerbs] = $this->following(setting: 'schema', keys: ['dossiq:consultation/cn-1' => 'task-1']);
		$this->assertFalse(condition: $schemaStore->consultationFollower()->follow(rowId: 'cn-1', update: ['status' => 'advice_uitgebracht']));
		$this->assertSame(expected: [], actual: $schemaVerbs->getArrayCopy());
	}//end testTheConsultationFollowerUsesThisStore()
	/**
	 * A store whose engine knows the given keys and records every import.
	 *
	 * @param array<string, string> $keys Key => task uuid.
	 *
	 * @return AdviceTaskStore
	 */
	private function moving(array $keys): AdviceTaskStore {
		$settings = $this->createMock(SettingsService::class);
		$tasks    = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturnCallback(fn (string $key): string => ($keys[$key] ?? ''));
		$tasks->method('mirrorImport')->willReturnCallback(
			function (array $task, string $caseId, ?string $actor): string {
				$this->written[] = ['task' => $task, 'caseId' => $caseId, 'actor' => $actor];
				if ($caseId === 'case-refused') {
					return '';
				}

				return 'task-' . count($this->written);
			}
		);

		return new AdviceTaskStore(settings: $settings, tasks: $tasks);
	}//end moving()

	/**
	 * A row is moved in the state it is in, keyed on the row.
	 *
	 * @return void
	 */
	public function testARowIsMovedInItsState(): void {
		$store = $this->moving(keys: []);

		$received = ['id' => 'row-1', 'status' => 'received'] + self::request();
		$expired  = ['uuid' => 'row-2', 'status' => 'expired'] + self::request();
		$this->assertSame(expected: 'moved', actual: $store->move(slug: 'adviesAanvraag', row: $received));
		$this->assertSame(expected: 'moved', actual: $store->move(slug: 'adviesAanvraag', row: $expired));
		$this->assertSame(expected: 'moved', actual: $store->move(slug: 'adviesAanvraag', row: ['id' => 'row-3'] + self::request()));
		$this->assertSame(
			expected: 'moved',
			actual: $store->move(slug: 'consultation', row: ['id' => 'row-4', 'parentCase' => 'case-1', 'status' => 'closed', 'closedAt' => '2026-11-30'])
		);
		foreach (['row-5' => 'in_handling', 'row-6' => 'withdrawn'] as $id => $status) {
			$row = ['id' => $id, 'parentCase' => 'case-1', 'status' => $status];
			$this->assertSame(expected: 'moved', actual: $store->move(slug: 'consultation', row: $row));
		}

		$states = array_map(
			static fn (array $written): array => [
				$written['task']['onceKey'],
				$written['task']['status'],
				($written['task']['outcome'] ?? null),
			],
			$this->written
		);
		$this->assertSame(
			expected: [
				['dossiq:adviesAanvraag/row-1', 'done', 'received'],
				['dossiq:adviesAanvraag/row-2', 'done', 'expired'],
				['dossiq:adviesAanvraag/row-3', 'available', null],
				['dossiq:consultation/row-4', 'done', 'received'],
				['dossiq:consultation/row-5', 'active', null],
				['dossiq:consultation/row-6', 'cancelled', null],
			],
			actual: $states
		);
		$this->assertSame(expected: '2026-11-30', actual: $this->written[3]['task']['metadata']['processedAt']);
		$this->assertArrayNotHasKey(key: 'processedAt', array: $this->written[4]['task']['metadata']);
	}//end testARowIsMovedInItsState()

	/**
	 * A row with a task, without an id, without a case, of another schema, or refused.
	 *
	 * @return void
	 */
	public function testARowIsMovedOnce(): void {
		$store = $this->moving(keys: ['dossiq:adviesAanvraag/row-1' => 'task-9']);

		$this->assertSame(expected: 'present', actual: $store->move(slug: 'adviesAanvraag', row: ['id' => 'row-1'] + self::request()));
		$this->assertSame(expected: 'skipped', actual: $store->move(slug: 'adviesAanvraag', row: self::request()));
		$this->assertSame(expected: 'skipped', actual: $store->move(slug: 'adviesAanvraag', row: ['id' => 'row-2', 'case' => ''] + self::request()));
		$this->assertSame(expected: 'skipped', actual: $store->move(slug: 'adviceRequest', row: ['id' => 'row-3'] + self::request()));
		$this->assertSame(expected: [], actual: $this->written);

		$this->assertSame(expected: 'failed', actual: $store->move(slug: 'consultation', row: ['id' => 'row-4', 'parentCase' => 'case-refused']));
	}//end testARowIsMovedOnce()

	/**
	 * A store on the given setting whose engine lists the given tasks on case-1.
	 *
	 * @param string                                $setting The advice_store value.
	 * @param array<int, array<string, mixed>>|null $tasks   The rows the engine answers; null for not asked.
	 *
	 * @return AdviceTaskStore
	 */
	private function storeListing(string $setting, ?array $tasks): AdviceTaskStore {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturn($setting);
		$gateway = $this->createMock(EngineTaskKeyedGateway::class);
		$gateway->method('tasksOnObject')->with('case-1')->willReturn($tasks);

		return new AdviceTaskStore(settings: $settings, tasks: $gateway);
	}//end storeListing()

	/**
	 * The case's advice tasks read as advice requests, in the status a reader of adviesAanvraag knows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-overdue-advice-marker-reads-the-advice-the-case-holds-req-adv-task-03
	 */
	public function testAdviceTasksReadAsAdviceRequests(): void {
		$row = static fn (string $id, ?string $kind, string $state, bool $done, ?string $outcome = null): array => [
			'uuid' => $id, 'title' => 'T' . $id, 'kind' => $kind, 'state' => $state, 'isTerminal' => $done, 'outcome' => $outcome, 'dueAt' => '2026-11-20',
		];
		$store = $this->storeListing(
			setting: 'task',
			tasks: [
				$row('1', 'advice', 'available', false),
				$row('2', 'advice', 'completed', true, 'received'),
				$row('3', 'advice', 'completed', true, 'expired'),
				$row('4', 'advice', 'cancelled', true),
				$row('5', null, 'available', false),
			]
		);

		$requests = $store->lookup()?->onCase(caseId: 'case-1');

		$this->assertSame(expected: ['1', '2', '3', '4'], actual: array_column($requests, 'id'));
		$this->assertSame(expected: ['requested', 'received', 'expired', 'withdrawn'], actual: array_column($requests, 'status'));
		$this->assertSame(
			expected: [
				'id' => '1', 'task' => '1', 'subject' => 'T1', 'advisor' => '', 'requestedAt' => null,
				'deadline' => '2026-11-20', 'receivedAt' => null, 'status' => 'requested',
			],
			actual: $requests[0]
		);
	}//end testAdviceTasksReadAsAdviceRequests()

	/**
	 * An advice task reads as the row it stands for: that row's id, its advisor, when it was asked and when the answer came.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function testAnAdviceTaskReadsAsTheRowItStandsFor(): void {
		$task  = static fn (string $id, string $state, bool $done, array $metadata, ?string $assignee): array => [
			'uuid' => $id, 'title' => 'Welstand', 'kind' => 'advice', 'state' => $state, 'isTerminal' => $done,
			'outcome' => [true => 'received', false => null][$done],
			'dueAt' => '2026-11-20', 'assignee' => $assignee, 'createdAt' => '2026-11-01T09:00:00+00:00',
			'decidedAt' => [true => '2026-11-10T12:00:00+00:00', false => ''][$done],
			'metadata' => $metadata,
		];
		$store = $this->storeListing(
			setting: 'task',
			tasks: [
				$task('task-1', 'completed', true, ['legacyRef' => 'adviesAanvraag/row-1', 'route' => 'case'], 'lars'),
				$task('task-2', 'available', false, ['legacyRef' => 'adviesAanvraag/row-2', 'externalParty' => 'Welstandscommissie'], null),
				$task('task-3', 'available', false, ['legacyRef' => 'consultation/row-3'], 'karin'),
			]
		);

		$requests = $store->lookup()?->onCase(caseId: 'case-1');

		$this->assertSame(expected: ['row-1', 'row-2', 'task-3'], actual: array_column($requests, 'id'));
		$this->assertSame(expected: ['task-1', 'task-2', 'task-3'], actual: array_column($requests, 'task'));
		$this->assertSame(expected: ['lars', 'Welstandscommissie', 'karin'], actual: array_column($requests, 'advisor'));
		$this->assertSame(expected: '2026-11-01T09:00:00+00:00', actual: $requests[0]['requestedAt']);
		$this->assertSame(expected: '2026-11-10T12:00:00+00:00', actual: $requests[0]['receivedAt']);
		$this->assertNull(actual: $requests[1]['receivedAt']);
	}//end testAnAdviceTaskReadsAsTheRowItStandsFor()

	/**
	 * Under the schema store, or when the engine cannot be asked, the answer is null: not asked.
	 *
	 * @return void
	 */
	public function testNoAdviceRequestsReadWhenNotAsked(): void {
		$this->assertNull(actual: $this->storeListing(setting: 'schema', tasks: [])->lookup()?->onCase(caseId: 'case-1'));
		$this->assertNull(actual: $this->storeListing(setting: 'task', tasks: null)->lookup()?->onCase(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $this->storeListing(setting: 'task', tasks: [])->lookup()?->onCase(caseId: 'case-1'));
	}//end testNoAdviceRequestsReadWhenNotAsked()

	/**
	 * A committee referral is one advice task on the objection, offered to the committee and due with the referral.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-objections-awb-record-stays-on-dossiq-req-adv-task-02
	 */
	public function testAReferralIsAnAdviceTaskOnTheObjection(): void {
		$referral = ['bezwaar' => 'bezwaar-1', 'committee' => 'commissie-1', 'deadline' => '2027-03-01', 'status' => 'assigned'];

		$id = $this->store(setting: 'task')->fileObjectionReferral(request: $referral, rowId: 'bac-1');

		$this->assertSame(expected: 'task-1', actual: $id);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$this->assertSame(expected: 'bezwaar-1', actual: $this->written[0]['caseId']);
		$task = $this->written[0]['task'];
		$this->assertSame(expected: 'advice', actual: $task['kind']);
		$this->assertSame(expected: '2027-03-01', actual: $task['dueDate']);
		$this->assertSame(expected: 'bezwaarcommissie', actual: $task['assigneeGroup']);
		$this->assertArrayNotHasKey(key: 'assignee', array: $task);
		$this->assertSame(expected: 'dossiq:bacAdviceRequest/bac-1', actual: $task['onceKey']);
		$this->assertSame(
			expected: ['route' => 'objection', 'legacyRef' => 'bacAdviceRequest/bac-1', 'bezwaar' => 'bezwaar-1', 'committee' => 'commissie-1'],
			actual: $task['metadata']
		);
	}//end testAReferralIsAnAdviceTaskOnTheObjection()

	/**
	 * A referral writes no task under the schema store, nor without its objection.
	 *
	 * @return void
	 */
	public function testAReferralWritesNoTaskUnderTheSchemaStoreOrWithoutItsObjection(): void {
		$referral = ['bezwaar' => 'bezwaar-1', 'deadline' => '2027-03-01'];

		$this->assertSame(expected: '', actual: $this->store(setting: 'schema')->fileObjectionReferral(request: $referral, rowId: 'bac-1'));
		$noObjection = ['deadline' => '2027-03-01'];
		$this->assertSame(expected: '', actual: $this->store(setting: 'task')->fileObjectionReferral(request: $noObjection, rowId: 'bac-1'));
		$this->assertSame(expected: '', actual: $this->store(setting: 'task')->fileObjectionReferral(request: $referral, rowId: ''));
		$this->assertSame(expected: [], actual: $this->written);
	}//end testAReferralWritesNoTaskUnderTheSchemaStoreOrWithoutItsObjection()

	/**
	 * The open requests are read from the open advice tasks under `task` only; under `schema` the engine is not asked.
	 *
	 * @return void
	 */
	public function testTheOpenRequestsAreReadFromTasksUnderTheTaskStoreOnly(): void {
		foreach (['schema' => 0, 'task' => 1] as $setting => $asked) {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getConfigValue')->willReturn($setting);
			$tasks = $this->createMock(EngineTaskKeyedGateway::class);
			$tasks->expects($this->exactly($asked))->method('openTasksOfKind')->with('advice')->willReturn(
				[['uuid' => 'task-1', 'title' => 'Gevel', 'state' => 'available', 'isTerminal' => false, 'outcome' => null, 'dueAt' => '', 'assignee' => 'welstand', 'metadata' => ['legacyRef' => 'adviesAanvraag/row-1'], 'objectUuid' => 'case-1']]
			);

			$rows = (new AdviceTaskStore(settings: $settings, tasks: $tasks))->lookup()?->findOpen();
			if ($setting === 'schema') {
				$this->assertNull($rows);
				continue;
			}

			$this->assertSame(expected: ['row-1'], actual: array_column($rows, 'id'));
		}
	}//end testTheOpenRequestsAreReadFromTasksUnderTheTaskStoreOnly()

	/**
	 * An answer to a request whose task ended expired goes through the late-answer verb, not the plain completion.
	 *
	 * @return void
	 */
	public function testALateAnswerOnAnExpiredRequestReopensItsTask(): void {
		[$store, $verbs] = $this->following(setting: 'task', keys: ['dossiq:adviesAanvraag/row-1' => 'task-1']);

		$followed = $store->followAdviceRequest(
			rowId: 'row-1',
			update: ['status' => 'received', 'adviceText' => 'Akkoord'],
			row: ['status' => 'expired']
		);

		$this->assertTrue(condition: $followed);
		$this->assertSame(
			expected: [['completeLate' => ['taskId' => 'task-1', 'resultText' => 'Akkoord', 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testALateAnswerOnAnExpiredRequestReopensItsTask()
}//end class
