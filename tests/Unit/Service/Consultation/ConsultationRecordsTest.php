<?php

/**
 * Unit tests for ConsultationRecords: which store a consultation's change is written to.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Obligations\ObligationService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A task-only consultation is written as its task alone; one that still has its row keeps that row current.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligationSettlement::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
class ConsultationRecordsTest extends TestCase {

	/**
	 * The row writes the repository was asked to make, as [id, changes].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $patches = [];

	/**
	 * A repository that holds the given row (or none) and records every patch it is asked to write.
	 *
	 * @param array<string, mixed>|null $row        The consultation's row, or null.
	 * @param string                    $taskStatus The status read for a consultation without a row.
	 *
	 * @return ConsultationRepository
	 */
	private function repositoryHolding(?array $row, string $taskStatus = 'open'): ConsultationRepository {
		$repository = $this->getMockBuilder(ConsultationRepository::class)->disableOriginalConstructor()->onlyMethods(['findRow', 'patchRow', 'getConsultation'])->getMock();
		$repository->method('findRow')->willReturn($row);
		$repository->method('getConsultation')->willReturn(($row ?? ['status' => $taskStatus]));
		$repository->method('patchRow')->willReturnCallback(
			function (string $consultationId, array $changes): void {
				$this->patches[] = [$consultationId, $changes];
			}
		);

		return $repository;
	}//end repositoryHolding()

	/**
	 * Records over a repository that holds the given row (or none) and a store that writes tasks or not.
	 *
	 * @param array<string, mixed>|null $row        The consultation's row, or null.
	 * @param boolean                   $writesTask Whether advice_store is `task`.
	 * @param string                    $taskStatus The status read for a consultation without a row.
	 *
	 * @return ConsultationRecords
	 */
	private function records(?array $row, bool $writesTask, string $taskStatus = 'open'): ConsultationRecords {
		$store = $this->createMock(AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn($writesTask);
		$graph = $this->createMock(ConsultationDependencyGraph::class);

		return new ConsultationRecords($this->repositoryHolding(row: $row, taskStatus: $taskStatus), $graph, $this->createMock(ObligationService::class), $store);
	}//end records()

	/**
	 * Under the schema store the row is written.
	 *
	 * @return void
	 */
	public function testTheSchemaStoreWritesTheRow(): void {
		$this->records(row: ['status' => 'open'], writesTask: false)->writeRow(consultationId: 'c-1', changes: ['status' => 'received']);

		$this->assertSame([['c-1', ['status' => 'received']]], $this->patches);
	}//end testTheSchemaStoreWritesTheRow()

	/**
	 * Under the task store a consultation without a row writes no row.
	 *
	 * @return void
	 */
	public function testATaskOnlyConsultationWritesNoRow(): void {
		$records = $this->records(row: null, writesTask: true);
		$records->writeRow(consultationId: 'c-1', changes: ['status' => 'received']);
		$records->writeAnswer(consultationId: 'c-1', changes: ['status' => 'advice_given']);

		$this->assertSame([], $this->patches);
	}//end testATaskOnlyConsultationWritesNoRow()

	/**
	 * Under the task store a consultation opened while its row was still written keeps that row current,
	 * because reads answer from the row first.
	 *
	 * @return void
	 */
	public function testAConsultationWithItsRowKeepsTheRowCurrentUnderTheTaskStore(): void {
		$this->records(row: ['status' => 'in_handling'], writesTask: true)->writeRow(consultationId: 'c-1', changes: ['status' => 'withdrawn']);

		$this->assertSame([['c-1', ['status' => 'withdrawn']]], $this->patches);
	}//end testAConsultationWithItsRowKeepsTheRowCurrentUnderTheTaskStore()

	/**
	 * An answer on such a row walks the declared steps from `open` first, then writes the answer.
	 *
	 * @return void
	 */
	public function testAnAnswerOnAnOldRowWalksTheStepsUnderTheTaskStore(): void {
		$this->records(row: ['status' => 'open'], writesTask: true)->writeAnswer(consultationId: 'c-1', changes: ['status' => 'advice_given']);

		$statuses = array_map(static fn (array $patch): string => (string)$patch[1]['status'], $this->patches);
		$this->assertSame('advice_given', end($statuses));
		$this->assertGreaterThan(1, count($statuses), 'an open request first walks to in_handling');
		$this->assertContains('in_handling', $statuses);
	}//end testAnAnswerOnAnOldRowWalksTheStepsUnderTheTaskStore()

	/**
	 * Under the task store a closed task-only consultation refuses an answer, as its row would.
	 *
	 * @return void
	 */
	public function testAClosedTaskOnlyConsultationRefusesAnAnswer(): void {
		$records = $this->records(row: null, writesTask: true, taskStatus: 'closed');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('no longer takes an answer');
		$records->writeAnswer(consultationId: 'c-1', changes: ['status' => 'advice_given']);
	}//end testAClosedTaskOnlyConsultationRefusesAnAnswer()

	/**
	 * A row is kept under the schema store, and under the task store only when the consultation still has one.
	 *
	 * @return void
	 */
	public function testARowIsKeptUnderTheSchemaStoreOrWhenItExists(): void {
		$this->assertTrue(condition: $this->records(row: null, writesTask: false)->keepsRow(consultationId: 'c-1'));
		$this->assertTrue(condition: $this->records(row: ['status' => 'open'], writesTask: true)->keepsRow(consultationId: 'c-1'));
		$this->assertFalse(condition: $this->records(row: null, writesTask: true)->keepsRow(consultationId: 'c-1'));
	}//end testARowIsKeptUnderTheSchemaStoreOrWhenItExists()
}//end class
