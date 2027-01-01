<?php

/**
 * Tests for ConsultationTaskReader.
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

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\ConsultationTaskReader;
use OCA\Dossiq\Service\Consultation\AdviceBodyTallies;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A case's consultations read from their tasks, each as the consultation row it stands for.
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
 */
#[CoversClass(\OCA\Dossiq\Service\Advice\ConsultationTaskReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceBodyTallies::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class ConsultationTaskReaderTest extends TestCase {

	/**
	 * A reader whose store writes tasks (or not) and whose engine lists the given tasks on case-1.
	 *
	 * @param boolean                               $writesTasks Whether advice_store is task.
	 * @param array<int, array<string, mixed>>|null $tasks       The rows the engine answers; null for not asked.
	 *
	 * @return ConsultationTaskReader
	 */
	private function reader(bool $writesTasks = true, ?array $tasks = []): ConsultationTaskReader {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn($writesTasks);
		$gateway = $this->createMock(EngineTaskKeyedGateway::class);
		$gateway->method('tasksOnObject')->with('case-1')->willReturn($tasks);

		return new ConsultationTaskReader(store: $store, tasks: $gateway);
	}//end reader()

	/**
	 * A consultation task in the given state.
	 *
	 * @param string               $state    The engine state.
	 * @param boolean              $terminal Whether the task is finished.
	 * @param array<string, mixed> $metadata Extra metadata.
	 *
	 * @return array<string, mixed>
	 */
	private function task(string $state, bool $terminal, array $metadata = []): array {
		return [
			'uuid'       => 'task-1',
			'title'      => 'Brandveiligheid',
			'description' => 'Is the escape route wide enough?',
			'kind'       => 'advice',
			'state'      => $state,
			'isTerminal' => $terminal,
			'outcome'    => null,
			'dueAt'      => '2026-11-20',
			'assignee'   => 'karin',
			'createdAt'  => '2026-11-01T09:00:00+00:00',
			'decidedAt'  => '',
			'metadata'   => $metadata + ['legacyRef' => 'consultation/row-1'],
		];
	}//end task()

	/**
	 * Every field the task carries lands where a reader of the consultation row looks for it.
	 *
	 * @return void
	 */
	public function testATaskReadsAsTheConsultationRow(): void {
		$row = $this->reader()->fromTask(
			task: $this->task(
				state: 'available',
				terminal: false,
				metadata: ['consultationNumber' => 'CN-7', 'adviceAuthority' => 'Brandweer', 'advisoryBodyId' => ' body-1 ', 'mandatory' => true]
			),
			caseId: 'case-1'
		);

		$this->assertSame(
			expected: [
				'id'                 => 'row-1',
				'task'               => 'task-1',
				'parentCase'         => 'case-1',
				'subject'            => 'Brandveiligheid',
				'questionFormulation' => 'Is the escape route wide enough?',
				'mandatory'          => true,
				'assignee'           => 'karin',
				'latestResponseDate' => '2026-11-20',
				'createdAt'          => '2026-11-01T09:00:00+00:00',
				'closedAt'           => null,
				'status'             => 'open',
				'consultationNumber' => 'CN-7',
				'adviceAuthority'    => 'Brandweer',
				'advisoryBodyId'     => 'body-1',
				'decisionRef'        => null,
				'extensionRequestedAt' => null,
				'extensionJustification' => null,
				'advice'             => null,
				'adviesDatum'        => null,
				'extensionApproved'  => false,
			],
			actual: $row
		);
	}//end testATaskReadsAsTheConsultationRow()

	/**
	 * The advice and its date stored on the task read back as the row's advice fields.
	 *
	 * @return void
	 */
	public function testTheStoredAdviceReadsBackOnTheRow(): void {
		$row = $this->reader()->fromTask(
			task: $this->task(state: 'completed', terminal: true, metadata: ['advice' => 'positive', 'adviesDatum' => '2026-12-31']),
			caseId: 'case-1'
		);

		$this->assertSame(expected: 'positive', actual: $row['advice']);
		$this->assertSame(expected: '2026-12-31', actual: $row['adviesDatum']);
	}//end testTheStoredAdviceReadsBackOnTheRow()

	/**
	 * A requested extension on the task's metadata reads as the row's extension fields.
	 *
	 * @return void
	 */
	public function testARequestedExtensionReadsFromTheTasksMetadata(): void {
		$row = $this->reader()->fromTask(
			task: $this->task(
				state: 'available',
				terminal: false,
				metadata: ['extensionRequestedAt' => '2026-12-29T10:00:00+00:00', 'extensionJustification' => 'Site visit needed', 'extensionApproved' => true]
			),
			caseId: 'case-1'
		);

		$this->assertSame(expected: '2026-12-29T10:00:00+00:00', actual: $row['extensionRequestedAt']);
		$this->assertSame(expected: 'Site visit needed', actual: $row['extensionJustification']);
		$this->assertTrue(condition: $row['extensionApproved']);
	}//end testARequestedExtensionReadsFromTheTasksMetadata()

	/**
	 * Missing metadata reads as empty: not mandatory, no number, no dates.
	 *
	 * @return void
	 */
	public function testMissingFieldsReadAsEmpty(): void {
		$task = $this->task(state: 'available', terminal: false);
		$task['dueAt'] = '';
		$task['createdAt'] = '';
		$task['assignee'] = null;
		$task['metadata']['mandatory'] = 'yes';

		$row = $this->reader()->fromTask(task: $task, caseId: 'case-1');

		$this->assertFalse(condition: $row['mandatory']);
		$this->assertSame(expected: '', actual: $row['assignee']);
		$this->assertNull(actual: $row['latestResponseDate']);
		$this->assertNull(actual: $row['createdAt']);
		$this->assertNull(actual: $row['consultationNumber']);
	}//end testMissingFieldsReadAsEmpty()

	/**
	 * Each engine state reads as the consultation status it stands for.
	 *
	 * @return void
	 */
	public function testEachStateReadsAsItsStatus(): void {
		$rows = $this->reader();
		$this->assertSame(expected: 'open', actual: $rows->fromTask(task: $this->task(state: 'available', terminal: false), caseId: 'c')['status']);
		$this->assertSame(expected: 'in_handling', actual: $rows->fromTask(task: $this->task(state: 'active', terminal: false), caseId: 'c')['status']);
		$answered = $rows->fromTask(task: $this->task(state: 'completed', terminal: true), caseId: 'c');
		$this->assertSame(expected: 'advice_given', actual: $answered['status']);
		$withdrawn = $rows->fromTask(task: $this->task(state: 'cancelled', terminal: true), caseId: 'c');
		$this->assertSame(expected: 'withdrawn', actual: $withdrawn['status']);

		$processed = $this->task(state: 'completed', terminal: true, metadata: ['processedAt' => '2026-11-12T10:00:00+00:00']);
		$closed = $rows->fromTask(task: $processed, caseId: 'c');
		$this->assertSame(expected: 'closed', actual: $closed['status']);
		$this->assertSame(expected: '2026-11-12T10:00:00+00:00', actual: $closed['closedAt']);

		$blank = $rows->fromTask(task: $this->task(state: 'completed', terminal: true, metadata: ['processedAt' => ' ']), caseId: 'c');
		$this->assertSame(expected: 'advice_given', actual: $blank['status']);
		$this->assertNull(actual: $blank['closedAt']);

		$openWithDate = $rows->fromTask(task: $this->task(state: 'available', terminal: false, metadata: ['processedAt' => '2026-11-12']), caseId: 'c');
		$this->assertNull(actual: $openWithDate['closedAt']);
	}//end testEachStateReadsAsItsStatus()

	/**
	 * A task-only consultation the case worker processed counts as answered in its body's tally.
	 *
	 * @return void
	 */
	public function testAProcessedConsultationCountsInTheBoardTally(): void {
		$closed = $this->task(state: 'completed', terminal: true, metadata: ['processedAt' => '2026-11-12T10:00:00+00:00', 'adviceAuthority' => 'Brandweer']);
		$answered = $this->task(state: 'completed', terminal: true, metadata: ['adviceAuthority' => 'Brandweer']);
		$rows = [
			$this->reader()->fromTask(task: $closed, caseId: 'c'),
			$this->reader()->fromTask(task: $answered, caseId: 'c'),
		];

		$tallies = (new AdviceBodyTallies())->tallies(recent: $rows, today: '2026-11-30');

		$this->assertSame(expected: ['Brandweer'], actual: array_keys($tallies));
		$this->assertSame(expected: 1, actual: $tallies['Brandweer']['count']);
		$this->assertSame(expected: 11, actual: $tallies['Brandweer']['days']);
	}//end testAProcessedConsultationCountsInTheBoardTally()

	/**
	 * Only the advice tasks whose legacyRef names a consultation row are the case's consultations.
	 *
	 * @return void
	 */
	public function testOnlyConsultationTasksAreTheCasesConsultations(): void {
		$task = function (string $id, ?string $kind, array $metadata): array {
			$row = $this->task(state: 'available', terminal: false);
			$row['uuid'] = $id;
			$row['kind'] = $kind;
			$row['metadata'] = $metadata;
			return $row;
		};

		$consultations = $this->reader(
			tasks: [
				$task('task-1', 'advice', ['legacyRef' => 'consultation/row-1', 'mandatory' => true]),
				$task('task-2', 'advice', ['legacyRef' => 'adviesAanvraag/row-2']),
				$task('task-3', null, ['legacyRef' => 'consultation/row-3']),
				$task('task-4', 'advice', ['legacyRef' => 'consultation/']),
				$task('task-5', 'advice', []),
			]
		)->consultationsOn(caseId: 'case-1');

		$this->assertSame(expected: ['row-1'], actual: array_column($consultations, 'id'));
		$this->assertSame(expected: 'case-1', actual: $consultations[0]['parentCase']);
		$this->assertTrue(condition: $consultations[0]['mandatory']);
	}//end testOnlyConsultationTasksAreTheCasesConsultations()

	/**
	 * Under the schema store, or when the engine cannot be asked, the answer is null: the caller reads the rows.
	 *
	 * @return void
	 */
	public function testNoConsultationsReadWhenNotAsked(): void {
		$this->assertNull(actual: $this->reader(writesTasks: false)->consultationsOn(caseId: 'case-1'));
		$this->assertNull(actual: $this->reader(tasks: null)->consultationsOn(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $this->reader()->consultationsOn(caseId: 'case-1'));
	}//end testNoConsultationsReadWhenNotAsked()

	/**
	 * A consultation's task completed by its portal party is answered in the portal; an expired one, a
	 * completed task of a user, another consultation's task or the schema store are not (REQ-ADV-TASK-08).
	 *
	 * @return void
	 */
	public function testAnsweredInPortalOnlyForACompletedPortalTask(): void {
		$portal = function (string $state, bool $terminal, string $assignee = 'party:welstand@example.org'): array {
			$row = $this->task(state: $state, terminal: $terminal);
			$row['assignee'] = $assignee;
			return $row;
		};

		$this->assertTrue(condition: $this->reader(tasks: [$portal('completed', true)])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$this->assertFalse(condition: $this->reader(tasks: [$portal('completed', true)])->answeredInPortal(caseId: 'case-1', consultationId: 'row-2'));
		$this->assertFalse(condition: $this->reader(tasks: [$portal('expired', true)])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$expiredByTimer            = $portal('completed', true);
		$expiredByTimer['outcome'] = 'expired';
		$this->assertFalse(condition: $this->reader(tasks: [$expiredByTimer])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$this->assertFalse(condition: $this->reader(tasks: [$portal('available', false)])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$this->assertFalse(condition: $this->reader(tasks: [$portal('completed', true, 'karin')])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$this->assertFalse(condition: $this->reader(writesTasks: false, tasks: [$portal('completed', true)])->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
		$this->assertFalse(condition: $this->reader(tasks: null)->answeredInPortal(caseId: 'case-1', consultationId: 'row-1'));
	}//end testAnsweredInPortalOnlyForACompletedPortalTask()

	/**
	 * A consultation filed only as a task is read by the id in its `legacyRef`, on the case the task hangs off.
	 *
	 * @return void
	 */
	public function testAConsultationIsReadByItsIdFromItsTask(): void {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn(true);
		$gateway = $this->createMock(EngineTaskKeyedGateway::class);
		$gateway->expects($this->once())->method('keyedTaskRow')->with('dossiq:consultation/row-1')
			->willReturn($this->task(state: 'available', terminal: false) + ['objectUuid' => 'case-9']);

		$row = (new ConsultationTaskReader(store: $store, tasks: $gateway))->consultationById(consultationId: ' row-1 ');

		$this->assertSame(expected: 'row-1', actual: $row['id']);
		$this->assertSame(expected: 'case-9', actual: $row['parentCase']);
		$this->assertSame(expected: 'open', actual: $row['status']);
	}//end testAConsultationIsReadByItsIdFromItsTask()

	/**
	 * No task, another kind of task, a blank id or a row store all read as no consultation.
	 *
	 * @return void
	 */
	public function testAConsultationWithoutAConsultationTaskReadsAsNull(): void {
		$read = function (bool $writesTasks, ?array $row, string $id = 'row-1'): ?array {
			$store = $this->createMock(AdviceTaskStore::class);
			$store->method('writesTasks')->willReturn($writesTasks);
			$gateway = $this->createMock(EngineTaskKeyedGateway::class);
			$gateway->method('keyedTaskRow')->willReturn($row);

			return (new ConsultationTaskReader(store: $store, tasks: $gateway))->consultationById(consultationId: $id);
		};

		$task = $this->task(state: 'available', terminal: false);
		$this->assertNull(actual: $read(true, null));
		$this->assertNull(actual: $read(false, $task));
		$this->assertNull(actual: $read(true, $task, ' '));
		$this->assertNull(actual: $read(true, ['kind' => 'approval'] + $task));
		$this->assertNull(actual: $read(true, ['metadata' => ['legacyRef' => 'adviceRequest/row-1']] + $task));
	}//end testAConsultationWithoutAConsultationTaskReadsAsNull()
}//end class
