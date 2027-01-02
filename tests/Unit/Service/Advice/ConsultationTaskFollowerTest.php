<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use ArrayObject;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\ConsultationTaskFollower;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A consultation's answer and withdrawal follow onto its advice task.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Advice\ConsultationTaskFollower::class)]
class ConsultationTaskFollowerTest extends TestCase {

	/**
	 * The extension keys a requested extension writes, as the row holds them.
	 *
	 * @var array<string, mixed>
	 */
	private const EXTENSION = [
		'extensionRequestedAt'   => '2026-12-29T10:00:00+00:00',
		'extensionJustification' => 'Site visit needed',
		'extensionApproved'      => false,
	];

	/**
	 * A follower on the given setting and engine keys, recording every engine verb.
	 *
	 * @param string               $setting The advice_store value.
	 * @param array<string,string> $keys    Key => task uuid.
	 * @param string|null          $uid     The acting user, or null for none.
	 *
	 * @return array{0: ConsultationTaskFollower, 1: ArrayObject<int, array<string, mixed>>}
	 */
	private function follower(string $setting, array $keys, ?string $uid = 'welstand'): array {
		$verbs = new ArrayObject();

		$store = $this->createMock(AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn($setting === 'task');

		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturnCallback(fn (string $key): string => ($keys[$key] ?? ''));
		$tasks->method('completeWithResult')->willReturnCallback(
			function (string $taskId, string $outcome, ?string $resultText, ?string $actor) use ($verbs): bool {
				$verbs[] = ['complete' => compact('taskId', 'outcome', 'resultText', 'actor')];
				return true;
			}
		);
		$tasks->method('cancel')->willReturnCallback(
			function (string $taskId, ?string $reason, ?string $actor) use ($verbs): bool {
				$verbs[] = ['cancel' => compact('taskId', 'reason', 'actor')];
				return true;
			}
		);
		self::recordEdits(tasks: $tasks, verbs: $verbs);
		$tasks->method('annotateMetadata')->willReturnCallback(
			function (TaskActorRef $task, array $metadata) use ($verbs): bool {
				$verbs[] = ['annotateMetadata' => ['taskId' => $task->uuid, 'metadata' => $metadata, 'actor' => $task->actor]];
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

		return [new ConsultationTaskFollower(store: $store, tasks: $tasks, session: $session), $verbs];
	}//end follower()

	/**
	 * Record the engine's two edit verbs, the due date and the metadata, by task, value and actor, and accept them.
	 *
	 * @param MockObject                             $tasks The gateway mock.
	 * @param ArrayObject<int, array<string, mixed>> $verbs The verbs asked for so far.
	 *
	 * @return void
	 */
	private static function recordEdits(MockObject $tasks, ArrayObject $verbs): void {
		foreach (['editDueDate' => 'dueDate', 'editMetadata' => 'metadata'] as $verb => $field) {
			$tasks->method($verb)->willReturnCallback(
				static function (TaskActorRef $task, mixed $value) use ($verbs, $verb, $field): bool {
					$verbs[] = [$verb => ['taskId' => $task->uuid, $field => $value, 'actor' => $task->actor]];
					return true;
				}
			);
		}
	}//end recordEdits()

	/**
	 * An answered consultation completes its task as received, by the acting user, with the notes as result.
	 *
	 * @return void
	 */
	public function testAnAnsweredConsultationCompletesItsTask(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$followed = $follower->follow(rowId: ' cn-1 ', update: ['advice' => 'positive', 'notes' => 'Akkoord', 'status' => 'advice_given']);

		$this->assertTrue(condition: $followed);
		$this->assertSame(
			expected: [
				['editMetadata' => ['taskId' => 'task-1', 'metadata' => ['advice' => 'positive'], 'actor' => 'welstand']],
				['complete' => ['taskId' => 'task-1', 'outcome' => 'received', 'resultText' => 'Akkoord', 'actor' => 'welstand']],
			],
			actual: $verbs->getArrayCopy()
		);
	}//end testAnAnsweredConsultationCompletesItsTask()

	/**
	 * The advice value and its date are stored on the task's metadata before the task completes.
	 *
	 * @return void
	 */
	public function testTheGivenAdviceAndItsDateAreStoredOnTheTaskBeforeItCompletes(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$follower->follow(rowId: 'cn-1', update: ['advice' => ' negative ', 'adviesDatum' => '2026-12-31', 'notes' => '', 'status' => 'advice_given']);

		$this->assertSame(
			expected: ['editMetadata' => ['taskId' => 'task-1', 'metadata' => ['advice' => 'negative', 'adviesDatum' => '2026-12-31'], 'actor' => 'welstand']],
			actual: $verbs[0]
		);
		$this->assertArrayHasKey(key: 'complete', array: $verbs[1]);
		$this->assertCount(expectedCount: 2, haystack: $verbs);
	}//end testTheGivenAdviceAndItsDateAreStoredOnTheTaskBeforeItCompletes()

	/**
	 * An answer collected from the case link is completed by dossiq, not by whoever collected it (4.5).
	 *
	 * @return void
	 */
	public function testAnAnswerFromTheCaseLinkIsClosedByDossiq(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$followed = $follower->follow(rowId: 'cn-1', update: ['notes' => 'Welstand: akkoord', 'status' => 'advice_given'], response: ['answeredOutside' => true]);

		$this->assertTrue(condition: $followed);
		$this->assertSame(expected: [['closeBySystem' => ['taskId' => 'task-1', 'outcome' => 'received']]], actual: $verbs->getArrayCopy());

		// A withdrawal is still a cancel by the acting user, wherever it was asked.
		$follower->follow(rowId: 'cn-1', update: ['status' => 'withdrawn'], response: ['answeredOutside' => true]);
		$this->assertArrayHasKey(key: 'cancel', array: $verbs[1]);
	}//end testAnAnswerFromTheCaseLinkIsClosedByDossiq()

	/**
	 * Without notes the result is empty; in a background job there is no actor.
	 *
	 * @return void
	 */
	public function testAnAnsweredConsultationWithoutNotesOrUser(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1'], uid: null);

		$follower->follow(rowId: 'cn-1', update: ['status' => 'advice_given', 'notes' => ' ']);

		$this->assertNull(actual: $verbs[0]['complete']['resultText']);
		$this->assertNull(actual: $verbs[0]['complete']['actor']);
	}//end testAnAnsweredConsultationWithoutNotesOrUser()

	/**
	 * A withdrawn consultation cancels its task, by the acting user, with a reason.
	 *
	 * @return void
	 */
	public function testAWithdrawnConsultationCancelsItsTask(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$this->assertTrue(condition: $follower->follow(rowId: 'cn-1', update: ['status' => 'withdrawn']));
		$this->assertSame(
			expected: [['cancel' => ['taskId' => 'task-1', 'reason' => 'The consultation was withdrawn.', 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testAWithdrawnConsultationCancelsItsTask()

	/**
	 * Received and in handling, the schema store, or a consultation without a task leave the engine alone; `closed` is the processed mark.
	 *
	 * @return void
	 */
	public function testOnlyAnAnswerOrAWithdrawalFollows(): void {
		$keys = ['dossiq:consultation/cn-1' => 'task-1', 'dossiq:adviesAanvraag/row-1' => 'task-2'];
		[$follower, $verbs] = $this->follower(setting: 'task', keys: $keys);
		foreach (['open', 'received', 'in_handling'] as $status) {
			$this->assertFalse(condition: $follower->follow(rowId: 'cn-1', update: ['status' => $status]), message: $status);
		}

		$this->assertFalse(condition: $follower->follow(rowId: 'cn-1', update: ['latestResponseDate' => '2026-12-31']));
		$this->assertFalse(condition: $follower->follow(rowId: 'cn-2', update: ['status' => 'withdrawn']));
		$this->assertFalse(
			condition: $follower->follow(rowId: 'row-1', update: ['status' => 'withdrawn']),
			message: 'An advice request key is not a consultation key'
		);

		[$schemaFollower, $schemaVerbs] = $this->follower(setting: 'schema', keys: $keys);
		$this->assertFalse(condition: $schemaFollower->follow(rowId: 'cn-1', update: ['status' => 'withdrawn']));
		$this->assertFalse(condition: $schemaFollower->follow(rowId: 'cn-1', update: ['status' => 'closed', 'closedAt' => '2026-12-31']));

		$this->assertSame(expected: [], actual: $verbs->getArrayCopy());
		$this->assertSame(expected: [], actual: $schemaVerbs->getArrayCopy());
	}//end testOnlyAnAnswerOrAWithdrawalFollows()

	/**
	 * An approved extension moves the task's due date to the new deadline, by the acting user.
	 *
	 * @return void
	 */
	public function testAnApprovedExtensionMovesTheTasksDueDate(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$this->assertTrue(condition: $follower->extend(rowId: ' cn-1 ', newDeadline: '2027-02-01'));
		$this->assertSame(
			expected: [['editDueDate' => ['taskId' => 'task-1', 'dueDate' => '2027-02-01', 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testAnApprovedExtensionMovesTheTasksDueDate()

	/**
	 * An extension touches no task while advice is still written as rows, or when no task carries the key.
	 *
	 * @return void
	 */
	public function testAnExtensionLeavesTasksAloneWithoutATaskStoreOrATask(): void {
		[$schema, $schemaVerbs] = $this->follower(setting: 'schema', keys: ['dossiq:consultation/cn-1' => 'task-1']);
		[$task, $taskVerbs] = $this->follower(setting: 'task', keys: []);

		$this->assertFalse(condition: $schema->extend(rowId: 'cn-1', newDeadline: '2027-02-01'));
		$this->assertFalse(condition: $task->extend(rowId: 'cn-1', newDeadline: '2027-02-01'));
		$this->assertSame(expected: [], actual: array_merge($schemaVerbs->getArrayCopy(), $taskVerbs->getArrayCopy()));
	}//end testAnExtensionLeavesTasksAloneWithoutATaskStoreOrATask()

	/**
	 * A requested extension is recorded on the task's metadata under the keys the row holds, by the acting user.
	 *
	 * @return void
	 */
	public function testARequestedExtensionIsRecordedOnTheTasksMetadata(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$this->assertTrue(condition: $follower->requestExtension(rowId: ' cn-1 ', request: self::EXTENSION));
		$expected = [['editMetadata' => ['taskId' => 'task-1', 'metadata' => self::EXTENSION, 'actor' => 'welstand']]];
		$this->assertSame(expected: $expected, actual: $verbs->getArrayCopy());
	}//end testARequestedExtensionIsRecordedOnTheTasksMetadata()

	/**
	 * A requested extension touches no task while advice is still written as rows, or when no task carries the key.
	 *
	 * @return void
	 */
	public function testARequestedExtensionLeavesTasksAloneWithoutATaskStoreOrATask(): void {
		[$schema, $schemaVerbs] = $this->follower(setting: 'schema', keys: ['dossiq:consultation/cn-1' => 'task-1']);
		[$task, $taskVerbs] = $this->follower(setting: 'task', keys: []);

		$this->assertFalse(condition: $schema->requestExtension(rowId: 'cn-1', request: self::EXTENSION));
		$this->assertFalse(condition: $task->requestExtension(rowId: 'cn-1', request: self::EXTENSION));
		$this->assertSame(expected: [], actual: array_merge($schemaVerbs->getArrayCopy(), $taskVerbs->getArrayCopy()));
	}//end testARequestedExtensionLeavesTasksAloneWithoutATaskStoreOrATask()

	/**
	 * Processing the advice annotates the completed task with `processedAt`, by the acting user.
	 *
	 * @return void
	 */
	public function testAProcessedConsultationAnnotatesItsTask(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$this->assertTrue(condition: $follower->markProcessed(rowId: ' cn-1 ', processedAt: '2026-12-31T10:00:00+00:00'));
		$this->assertSame(
			expected: [['annotateMetadata' => ['taskId' => 'task-1', 'metadata' => ['processedAt' => '2026-12-31T10:00:00+00:00'], 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testAProcessedConsultationAnnotatesItsTask()

	/**
	 * A move to `closed` follows onto the task as the processed mark, at the close time.
	 *
	 * @return void
	 */
	public function testAClosedStatusFollowsAsTheProcessedMark(): void {
		[$follower, $verbs] = $this->follower(setting: 'task', keys: ['dossiq:consultation/cn-1' => 'task-1']);

		$this->assertTrue(condition: $follower->follow(rowId: 'cn-1', update: ['status' => 'closed', 'closedAt' => '2026-12-31T10:00:00+00:00']));
		$this->assertSame(
			expected: [['annotateMetadata' => ['taskId' => 'task-1', 'metadata' => ['processedAt' => '2026-12-31T10:00:00+00:00'], 'actor' => 'welstand']]],
			actual: $verbs->getArrayCopy()
		);
	}//end testAClosedStatusFollowsAsTheProcessedMark()

	/**
	 * The processed mark touches no task under the `schema` store, or when no task carries the key.
	 *
	 * @return void
	 */
	public function testAProcessedMarkLeavesTasksAloneWithoutATaskStoreOrATask(): void {
		[$schema, $schemaVerbs] = $this->follower(setting: 'schema', keys: ['dossiq:consultation/cn-1' => 'task-1']);
		[$task, $taskVerbs]     = $this->follower(setting: 'task', keys: []);

		$this->assertFalse(condition: $schema->markProcessed(rowId: 'cn-1', processedAt: '2026-12-31T10:00:00+00:00'));
		$this->assertFalse(condition: $task->markProcessed(rowId: 'cn-1', processedAt: '2026-12-31T10:00:00+00:00'));
		$this->assertSame(expected: [], actual: array_merge($schemaVerbs->getArrayCopy(), $taskVerbs->getArrayCopy()));
	}//end testAProcessedMarkLeavesTasksAloneWithoutATaskStoreOrATask()
}//end class
