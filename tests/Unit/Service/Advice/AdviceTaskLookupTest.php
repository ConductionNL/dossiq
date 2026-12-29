<?php

/**
 * AdviceTaskLookupTest: an advice request found by its id on its task.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceTaskLookup;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\TestCase;

/**
 * An advice request keeps its id on its task, so every reader of the id finds it.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
final class AdviceTaskLookupTest extends TestCase {

	/**
	 * A lookup over an engine holding one advice task on case-1.
	 *
	 * @param array<string, mixed> $metadata The task's metadata.
	 * @param array<int, string>   $keys     Collects the keys asked for.
	 *
	 * @return AdviceTaskLookup
	 */
	private function lookup(array $metadata, array &$keys = []): AdviceTaskLookup {
		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturnCallback(
			function (string $key) use (&$keys): string {
				$keys[] = $key;
				return $key === 'dossiq:adviesAanvraag/adv-1' ? 'task-1' : '';
			}
		);
		$tasks->method('find')->willReturnCallback(
			static fn (string $taskId): ?array => $taskId === 'task-1' ? ['id' => 'task-1', 'objectUuid' => 'case-1'] : null
		);
		$tasks->method('tasksOnObject')->willReturnCallback(
			static fn (string $objectUuid): ?array => $objectUuid !== 'case-1' ? null : [
				['uuid' => 'task-0', 'title' => 'Other', 'state' => 'available', 'isTerminal' => false, 'outcome' => null, 'dueAt' => '', 'assignee' => 'x', 'metadata' => []],
				[
					'uuid' => 'task-1', 'title' => 'Fire safety', 'state' => 'available', 'isTerminal' => false, 'outcome' => null,
					'dueAt' => '2027-01-31', 'assignee' => 'adviseur', 'createdAt' => '2026-12-28T10:00:00+00:00', 'metadata' => $metadata,
				],
			]
		);

		return new AdviceTaskLookup(tasks: $tasks);
	}//end lookup()

	/**
	 * The request is found under its own id, with the fields the guard and the notifier read.
	 *
	 * @return void
	 */
	public function testTheRequestIsReadFromTheTaskThatCarriesItsKey(): void {
		$keys = [];
		$row  = $this->lookup(metadata: ['legacyRef' => 'adviesAanvraag/adv-1', 'requestedBy' => 'handler', 'decisionRef' => 'dec-9'], keys: $keys)->find(adviceId: ' adv-1 ');

		$this->assertSame(['dossiq:adviesAanvraag/adv-1'], $keys);
		$this->assertSame('adv-1', $row['id']);
		$this->assertSame('task-1', $row['task']);
		$this->assertSame('case-1', $row['case']);
		$this->assertSame('Fire safety', $row['subject']);
		$this->assertSame('adviseur', $row['advisor']);
		$this->assertSame('intern', $row['type']);
		$this->assertSame('handler', $row['requestedBy']);
		$this->assertSame('dec-9', $row['decisionRef']);
		$this->assertSame('2027-01-31', $row['deadline']);
		$this->assertSame('requested', $row['status']);
	}//end testTheRequestIsReadFromTheTaskThatCarriesItsKey()

	/**
	 * An external advice reads as `extern`, with the party as its advisor.
	 *
	 * @return void
	 */
	public function testAnExternalPartyMakesTheRequestExternal(): void {
		$row = $this->lookup(metadata: ['externalParty' => 'Fire brigade'])->find(adviceId: 'adv-1');

		$this->assertSame('extern', $row['type']);
		$this->assertSame('Fire brigade', $row['advisor']);
		$this->assertSame('', $row['requestedBy']);
		$this->assertNull($row['decisionRef']);
	}//end testAnExternalPartyMakesTheRequestExternal()

	/**
	 * An id no task carries, or a blank one, is no request.
	 *
	 * @return void
	 */
	public function testAnUnknownOrBlankIdIsNoRequest(): void {
		$keys   = [];
		$lookup = $this->lookup(metadata: [], keys: $keys);

		$this->assertNull($lookup->find(adviceId: 'adv-2'));
		$this->assertNull($lookup->find(adviceId: '  '));
		$this->assertSame(['dossiq:adviesAanvraag/adv-2'], $keys);
	}//end testAnUnknownOrBlankIdIsNoRequest()

	/**
	 * A task the case does not list, or one on no case, is no request.
	 *
	 * @return void
	 */
	public function testATaskOffItsCaseIsNoRequest(): void {
		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('keyedTaskId')->willReturn('task-1');
		$tasks->method('find')->willReturn(['id' => 'task-1', 'objectUuid' => '']);
		$tasks->expects($this->never())->method('tasksOnObject');
		$this->assertNull((new AdviceTaskLookup(tasks: $tasks))->find(adviceId: 'adv-1'));

		$listed = $this->createMock(EngineTaskKeyedGateway::class);
		$listed->method('keyedTaskId')->willReturn('task-1');
		$listed->method('find')->willReturn(['id' => 'task-1', 'objectUuid' => 'case-1']);
		$listed->method('tasksOnObject')->willReturn(null);
		$this->assertNull((new AdviceTaskLookup(tasks: $listed))->find(adviceId: 'adv-1'));
	}//end testATaskOffItsCaseIsNoRequest()

	/**
	 * Every open advice task becomes a request row on the case it is on; a task on no case is left out.
	 *
	 * @return void
	 */
	public function testTheOpenRequestsAreReadFromTheOpenAdviceTasks(): void {
		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->expects($this->once())->method('openTasksOfKind')->with('advice')->willReturn(
			[
				['uuid' => 'task-1', 'title' => 'Fire safety', 'state' => 'available', 'isTerminal' => false, 'outcome' => null, 'dueAt' => '2027-01-31', 'assignee' => 'adviseur', 'metadata' => ['legacyRef' => 'adviesAanvraag/adv-1', 'requestedBy' => 'handler'], 'objectUuid' => 'case-1'],
				['uuid' => 'task-2', 'title' => 'Loose', 'state' => 'available', 'isTerminal' => false, 'outcome' => null, 'dueAt' => '', 'assignee' => 'x', 'metadata' => [], 'objectUuid' => ''],
			]
		);

		$rows = (new AdviceTaskLookup(tasks: $tasks))->findOpen();

		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertSame(expected: 'adv-1', actual: $rows[0]['id']);
		$this->assertSame(expected: 'case-1', actual: $rows[0]['case']);
		$this->assertSame(expected: 'requested', actual: $rows[0]['status']);
		$this->assertSame(expected: 'handler', actual: $rows[0]['requestedBy']);
	}//end testTheOpenRequestsAreReadFromTheOpenAdviceTasks()

	/**
	 * An engine that cannot be asked gives null, so the caller keeps reading its rows.
	 *
	 * @return void
	 */
	public function testNoOpenRequestsAreInventedWhenTheEngineCannotBeAsked(): void {
		$tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$tasks->method('openTasksOfKind')->willReturn(null);

		$this->assertNull((new AdviceTaskLookup(tasks: $tasks))->findOpen());
	}//end testNoOpenRequestsAreInventedWhenTheEngineCannotBeAsked()
}//end class
