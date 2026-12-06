<?php

/**
 * Tests for ConsultationTaskRow.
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

use OCA\Dossiq\Service\Advice\ConsultationTaskRow;
use PHPUnit\Framework\TestCase;

/**
 * A consultation's task read as the consultation row it stands for.
 *
 * @covers \OCA\Dossiq\Service\Advice\ConsultationTaskRow
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
 */
class ConsultationTaskRowTest extends TestCase {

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
		$row = (new ConsultationTaskRow())->fromTask(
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
				'mandatory'          => true,
				'assignee'           => 'karin',
				'latestResponseDate' => '2026-11-20',
				'createdAt'          => '2026-11-01T09:00:00+00:00',
				'closedAt'           => null,
				'status'             => 'open',
				'consultationNumber' => 'CN-7',
				'adviceAuthority'    => 'Brandweer',
				'advisoryBodyId'     => 'body-1',
			],
			actual: $row
		);
	}//end testATaskReadsAsTheConsultationRow()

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

		$row = (new ConsultationTaskRow())->fromTask(task: $task, caseId: 'case-1');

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
		$rows = new ConsultationTaskRow();
		$this->assertSame(expected: 'open', actual: $rows->fromTask(task: $this->task(state: 'available', terminal: false), caseId: 'c')['status']);
		$this->assertSame(expected: 'in_handling', actual: $rows->fromTask(task: $this->task(state: 'active', terminal: false), caseId: 'c')['status']);
		$this->assertSame(expected: 'advice_uitgebracht', actual: $rows->fromTask(task: $this->task(state: 'completed', terminal: true), caseId: 'c')['status']);
		$this->assertSame(expected: 'withdrawn', actual: $rows->fromTask(task: $this->task(state: 'cancelled', terminal: true), caseId: 'c')['status']);

		$closed = $rows->fromTask(task: $this->task(state: 'completed', terminal: true, metadata: ['processedAt' => '2026-11-12T10:00:00+00:00']), caseId: 'c');
		$this->assertSame(expected: 'closed', actual: $closed['status']);
		$this->assertSame(expected: '2026-11-12T10:00:00+00:00', actual: $closed['closedAt']);

		$blank = $rows->fromTask(task: $this->task(state: 'completed', terminal: true, metadata: ['processedAt' => ' ']), caseId: 'c');
		$this->assertSame(expected: 'advice_uitgebracht', actual: $blank['status']);
		$this->assertNull(actual: $blank['closedAt']);

		$openWithDate = $rows->fromTask(task: $this->task(state: 'available', terminal: false, metadata: ['processedAt' => '2026-11-12']), caseId: 'c');
		$this->assertNull(actual: $openWithDate['closedAt']);
	}//end testEachStateReadsAsItsStatus()

	/**
	 * Only a task whose legacyRef names a consultation row stands for one.
	 *
	 * @return void
	 */
	public function testOnlyAConsultationLegacyRefStandsForAConsultation(): void {
		$rows = new ConsultationTaskRow();
		$this->assertTrue(condition: $rows->standsForConsultation(task: ['metadata' => ['legacyRef' => 'consultation/row-1']]));
		$this->assertFalse(condition: $rows->standsForConsultation(task: ['metadata' => ['legacyRef' => 'consultation/']]));
		$this->assertFalse(condition: $rows->standsForConsultation(task: ['metadata' => ['legacyRef' => 'adviesAanvraag/row-1']]));
		$this->assertFalse(condition: $rows->standsForConsultation(task: ['metadata' => []]));
		$this->assertFalse(condition: $rows->standsForConsultation(task: []));
	}//end testOnlyAConsultationLegacyRefStandsForAConsultation()
}//end class
