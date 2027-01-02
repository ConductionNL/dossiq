<?php

/**
 * ConsultationService Unit Tests
 *
 * Tests for the Dossiq ConsultationService covering CRUD, status machine,
 * dependency cycle validation, blocking consultations, and extension requests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/consultation-management/tasks.md#TASK-CN-02
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\ConsultationTaskFollower;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Counts the rows it is asked to write.
 */
class RowWriteCounter {

	/**
	 * Rows saved or patched.
	 *
	 * @var integer
	 */
	public int $writes = 0;

	/**
	 * Count a save.
	 *
	 * @param array<string, mixed> $object  The data.
	 * @param mixed                $options Ignored.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, mixed $options = null): array {
		$this->writes++;

		return ['id' => 'row'] + $object;
	}

	/**
	 * Count a patch.
	 *
	 * @param ObjectPatch $patch The patch.
	 *
	 * @return array<string, mixed>
	 */
	public function patchObject(ObjectPatch $patch): array {
		$this->writes++;

		return ['id' => $patch->objectId] + $patch->data;
	}
}

/**
 * A consultation is opened, answered and moved as its advice task only under `advice_store: task`.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\ConsultationService::class)]
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationRecords::class)]
#[CoversClass(\OCA\Dossiq\Service\Consultation\AdviceObligations::class)]
#[CoversClass(\OCA\Dossiq\Service\Consultation\TaskConsultationFiling::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligationSettlement::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationRepository::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationTerms::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
class ConsultationServiceTaskStoreTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * Counts row writes.
	 *
	 * @var RowWriteCounter
	 */
	private RowWriteCounter $rows;

	/**
	 * The repository double.
	 *
	 * @var ConsultationRepository&MockObject
	 */
	private ConsultationRepository $repository;

	/**
	 * The obligations double.
	 *
	 * @var ObligationService&MockObject
	 */
	private ObligationService $obligations;

	/**
	 * The task store double, writing tasks.
	 *
	 * @var AdviceTaskStore&MockObject
	 */
	private AdviceTaskStore $taskStore;

	/**
	 * The decidesk delegation double.
	 *
	 * @var AdviceDelegationService&MockObject
	 */
	private AdviceDelegationService $adviceDelegation;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = new RowWriteCounter();
		$this->repository = $this->createMock(ConsultationRepository::class);
		$this->repository->method('nextConsultationNumber')->willReturn('CON-2026-001');
		$this->obligations = $this->createMock(ObligationService::class);
		$this->taskStore = $this->createMock(AdviceTaskStore::class);
		$this->taskStore->method('writesTasks')->willReturn(true);
		$this->adviceDelegation = $this->createMock(AdviceDelegationService::class);
		$this->adviceDelegation->method('raiseAdviceDecision')->willReturn('dec-1');
	}//end setUp()

	/**
	 * A service over the doubles, whose settings hand out the row counter.
	 *
	 * @return ConsultationService
	 */
	private function service(): ConsultationService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->rows);
		$settings->method('getConfigValue')->willReturn('some-id');
		$records = new ConsultationRecords(
			$this->repository,
			new ConsultationDependencyGraph(repository: $this->repository),
			$this->obligations,
			$this->taskStore
		);

		return new ConsultationService($settings, $this->createMock(LoggerInterface::class), $this->adviceDelegation, $records, $this->caseDates());
	}//end service()

	/**
	 * A mandatory consultation request.
	 *
	 * @return array<string, mixed>
	 */
	private function mandatoryRequest(): array {
		return [
			'parentCase' => 'case-1',
			'adviceAuthority' => 'Brandweer',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '2026-07-01',
			'mandatory' => true,
		];
	}//end mandatoryRequest()

	/**
	 * Under `task`, opening a consultation files one task and writes no consultation row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testOpeningAConsultationUnderTheTaskStoreWritesOnlyATask(): void {
		$filed = [];
		$this->taskStore->expects($this->once())->method('fileConsultation')->willReturnCallback(
			static function (array $consultation, string $rowId) use (&$filed): string {
				$filed = ['consultation' => $consultation, 'rowId' => $rowId];

				return 'task-1';
			}
		);
		$service = $this->service();

		$created = $service->createConsultation(data: $this->mandatoryRequest());

		$this->assertSame(expected: 0, actual: $this->rows->writes);
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $created['id']);
		$this->assertSame(expected: $created['id'], actual: $filed['rowId']);
		$this->assertSame(expected: 'dec-1', actual: $filed['consultation']['decisionRef']);
	}//end testOpeningAConsultationUnderTheTaskStoreWritesOnlyATask()

	/**
	 * Under `task`, a refused Decision writes no task and places no obligation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARefusedDecisionUnderTheTaskStoreWritesNothing(): void {
		$this->adviceDelegation = $this->createMock(AdviceDelegationService::class);
		$this->adviceDelegation->method('raiseAdviceDecision')->willThrowException(new \RuntimeException('decidesk is not installed'));
		$this->taskStore->expects($this->never())->method('fileConsultation');
		$this->obligations->expects($this->never())->method('place');
		$service = $this->service();

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable: decidesk is not installed');

		try {
			$service->createConsultation(data: $this->mandatoryRequest());
		} finally {
			$this->assertSame(expected: 0, actual: $this->rows->writes);
		}
	}//end testARefusedDecisionUnderTheTaskStoreWritesNothing()

	/**
	 * Under `task`, a Decision raised but a task that cannot be written holds the case and fails.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testATaskThatCannotBeWrittenHoldsTheCase(): void {
		$this->taskStore->expects($this->once())->method('fileConsultation')->willReturn('');
		$this->obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['case'] === 'case-1'));
		$service = $this->service();

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The advice task could not be written');

		$service->createConsultation(data: $this->mandatoryRequest());
	}//end testATaskThatCannotBeWrittenHoldsTheCase()

	/**
	 * Under `task`, a response completes the task and a status move follows it, and neither writes a row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAResponseAndAStatusMoveUnderTheTaskStoreWriteOnlyTheTask(): void {
		$this->repository->method('getConsultation')->willReturn(['id' => 'con-1', 'status' => 'open']);
		$follower = $this->createMock(ConsultationTaskFollower::class);
		$follower->expects($this->exactly(2))->method('follow')->willReturn(true);
		$this->taskStore->method('consultationFollower')->willReturn($follower);
		$service = $this->service();

		$answered = $service->submitResponse(consultationId: 'con-1', response: ['advice' => 'positive', 'notes' => 'Akkoord']);
		$withdrawn = $service->updateStatus(consultationId: 'con-1', newStatus: 'withdrawn');

		$this->assertSame(expected: 0, actual: $this->rows->writes);
		$this->assertSame(expected: 'advice_given', actual: $answered['status']);
		$this->assertSame(expected: 'withdrawn', actual: $withdrawn['status']);
	}//end testAResponseAndAStatusMoveUnderTheTaskStoreWriteOnlyTheTask()

	/**
	 * Under `task`, deleting a task-only consultation cancels its task and succeeds without a row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testDeletingATaskOnlyConsultationCancelsItsTask(): void {
		$follower = $this->createMock(ConsultationTaskFollower::class);
		$follower->expects($this->once())->method('follow')->with('con-1', ['status' => 'withdrawn'])->willReturn(true);
		$this->taskStore->method('consultationFollower')->willReturn($follower);
		$this->repository->method('deleteConsultation')->willThrowException(new \RuntimeException('no row'));

		$this->assertTrue($this->service()->deleteConsultation(consultationId: 'con-1'));
	}//end testDeletingATaskOnlyConsultationCancelsItsTask()

	/**
	 * Under `task`, deleting a task-only consultation that was withdrawn already succeeds without a second cancel or a row delete.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testDeletingAWithdrawnTaskOnlyConsultationSucceeds(): void {
		$this->repository->method('findRow')->willReturn(null);
		$this->repository->method('getConsultation')->willReturn(['id' => 'con-1', 'status' => 'withdrawn']);
		$this->repository->expects($this->never())->method('deleteConsultation');
		$follower = $this->createMock(type: ConsultationTaskFollower::class);
		$follower->method('follow')->willReturn(false);
		$this->taskStore->method('consultationFollower')->willReturn($follower);

		$this->assertTrue($this->service()->deleteConsultation(consultationId: 'con-1'));
	}//end testDeletingAWithdrawnTaskOnlyConsultationSucceeds()

	/**
	 * Under `task`, an extension request on a task-only consultation is recorded on the task and writes no row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAnExtensionRequestOnATaskOnlyConsultationWritesOnlyTheTask(): void {
		$this->repository->method('findRow')->willReturn(null);
		$follower = $this->createMock(type: ConsultationTaskFollower::class);
		$follower->expects($this->once())->method('requestExtension')
			->with('con-1', $this->callback(callback: static fn (array $request): bool => $request['extensionJustification'] === 'Site visit needed'))
			->willReturn(true);
		$this->taskStore->method('consultationFollower')->willReturn($follower);

		$result = $this->service()->requestExtension(consultationId: 'con-1', justification: 'Site visit needed');

		$this->assertSame(expected: 0, actual: $this->rows->writes);
		$this->assertSame(expected: 'Site visit needed', actual: $result['extensionJustification']);
		$this->assertNotSame(expected: '', actual: $result['extensionRequestedAt']);
	}//end testAnExtensionRequestOnATaskOnlyConsultationWritesOnlyTheTask()

	/**
	 * Under `task`, closing a consultation whose advice was given hands the close and its time to the task follower.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testClosingATaskOnlyConsultationMarksItsTaskProcessed(): void {
		$this->repository->method('getConsultation')->willReturn(['id' => 'con-1', 'status' => 'advice_given']);
		$this->repository->method('findRow')->willReturn(null);
		$follower = $this->createMock(type: ConsultationTaskFollower::class);
		$follower->expects($this->once())->method('follow')
			->with('con-1', $this->callback(static fn (array $update): bool => $update['status'] === 'closed' && is_string($update['closedAt'])))
			->willReturn(true);
		$this->taskStore->method('consultationFollower')->willReturn($follower);

		$closed = $this->service()->updateStatus(consultationId: 'con-1', newStatus: 'closed');

		$this->assertSame(expected: 0, actual: $this->rows->writes);
		$this->assertSame(expected: 'closed', actual: $closed['status']);
	}//end testClosingATaskOnlyConsultationMarksItsTaskProcessed()

	/**
	 * Under `task`, a close whose processed mark the engine refuses is refused, not answered as closed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testClosingATaskOnlyConsultationTheTaskRefusesIsRefused(): void {
		$this->repository->method('getConsultation')->willReturn(['id' => 'con-1', 'status' => 'advice_given']);
		$this->repository->method('findRow')->willReturn(null);
		$follower = $this->createMock(type: ConsultationTaskFollower::class);
		$follower->method('follow')->willReturn(false);
		$this->taskStore->method('consultationFollower')->willReturn($follower);

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'did not record that the advice was processed');

		try {
			$this->service()->updateStatus(consultationId: 'con-1', newStatus: 'closed');
		} finally {
			$this->assertSame(expected: 0, actual: $this->rows->writes);
		}
	}//end testClosingATaskOnlyConsultationTheTaskRefusesIsRefused()

	/**
	 * Under `task`, an extension request that neither a row nor the task records is refused, not answered as done.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testAnExtensionRequestTheTaskRefusesIsRefused(): void {
		$this->repository->method('findRow')->willReturn(null);
		$follower = $this->createMock(type: ConsultationTaskFollower::class);
		$follower->method('requestExtension')->willReturn(false);
		$this->taskStore->method('consultationFollower')->willReturn($follower);

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'could not be recorded');
		$this->service()->requestExtension(consultationId: 'con-1', justification: 'Site visit needed');
	}//end testAnExtensionRequestTheTaskRefusesIsRefused()

	/**
	 * Under `task` the blocking guard reads the consultations from their tasks, not the rows.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testTheBlockingConsultationsAreReadFromTheTasks(): void {
		$this->repository->expects($this->never())->method('getConsultationsForCase');
		$this->repository->method('consultationsOnCase')->with('case-1')->willReturn(
			[
				['id' => 'open-mandatory', 'mandatory' => true, 'status' => 'open'],
				['id' => 'answered', 'mandatory' => true, 'status' => 'advice_given'],
				['id' => 'optional', 'mandatory' => false, 'status' => 'open'],
			]
		);

		$blocking = $this->service()->getBlockingConsultations(caseId: 'case-1');

		$this->assertSame(['open-mandatory'], array_column($blocking, 'id'));
	}//end testTheBlockingConsultationsAreReadFromTheTasks()

	/**
	 * A consultation with no task is deleted as a row, and a failing row delete still surfaces.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testDeletingAConsultationWithoutATaskDeletesTheRow(): void {
		$follower = $this->createMock(ConsultationTaskFollower::class);
		$follower->method('follow')->willReturn(false);
		$this->taskStore->method('consultationFollower')->willReturn($follower);
		$this->repository->method('deleteConsultation')->willThrowException(new \RuntimeException('Consultation schema not configured'));

		$this->expectException(\RuntimeException::class);
		$this->service()->deleteConsultation(consultationId: 'con-2');
	}//end testDeletingAConsultationWithoutATaskDeletesTheRow()
}//end class
