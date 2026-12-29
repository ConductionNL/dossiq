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
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * ObjectService stub matching the named-arg signatures used in ConsultationService.
 */
interface ConsultationObjectServiceStub {

	/**
	 * Search objects by register/schema slug.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array $filters The query filters.
	 *
	 * @return array
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): array;

	/**
	 * Search objects by numeric @self query.
	 *
	 * @param array $query The query payload.
	 *
	 * @return array
	 */
	public function searchObjects(array $query): array;

	/**
	 * Find a single object by id.
	 *
	 * @param string $id The object id.
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return array
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Save or update an object.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array $data The object payload.
	 * @param string $id Optional id for update.
	 *
	 * @return object
	 */
	public function saveObject(string $register, string $schema, array $data, string $id = ''): object;

	/**
	 * Delete an object by id.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param string $id The object id.
	 *
	 * @return void
	 */
	public function deleteObject(string $register, string $schema, string $id): void;
}//end interface

/**
 * Unit tests for ConsultationService.
 *
 * @covers \OCA\Dossiq\Service\ConsultationService
 * @covers \OCA\Dossiq\Service\Consultation\ConsultationRecords
 * @covers \OCA\Dossiq\Service\Consultation\AdviceObligations
 * @covers \OCA\Dossiq\Service\Consultation\TaskConsultationFiling
 * @uses \OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph
 * @uses \OCA\Dossiq\Service\Consultation\ConsultationRepository
 * @uses \OCA\Dossiq\Service\CaseDateNormaliser
 * @uses \OCA\Dossiq\Service\Obligations\ObligationService
 * @uses   \OCA\Dossiq\Service\Obligations\ObligationDeclaration
 * @uses \OCA\Dossiq\Service\Consultation\ConsultationTerms
 * @uses \OCA\Dossiq\Service\Consultation\ConsultationStatusRules
 * @uses \OCA\Dossiq\Service\Support\ConfiguredSchemaRows
 * @uses \OCA\Dossiq\Service\Support\ObjectSearch
 */
class ConsultationServiceTest extends TestCase {
	use MakesCaseDateNormaliser;


	/**
	 * Mocked SettingsService.
	 *
	 * @var SettingsService|MockObject
	 */
	private SettingsService $settings;

	/**
	 * Mocked LoggerInterface.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Mocked AdviceDelegationService.
	 *
	 * @var AdviceDelegationService|MockObject
	 */
	private AdviceDelegationService $adviceDelegation;

	/**
	 * Service under test.
	 *
	 * @var ConsultationService
	 */
	private ConsultationService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->adviceDelegation = $this->createMock(AdviceDelegationService::class);
		// The repository and dependency graph are real collaborators, not
		// mocks: every assertion below is about behaviour they inherited
		// verbatim from ConsultationService, and the repository is still
		// driven entirely by the mocked SettingsService.
		$repository = new ConsultationRepository($this->settings, $this->logger);
		$this->service = new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				// A REAL ObligationService over the same mocked SettingsService,
				// not a double. Every assertion in this file is about behaviour
				// the advice request keeps now that the blocking is one declared
				// mechanism, and a double would let that behaviour be asserted
				// against a stub of itself.
				obligations: new ObligationService(
					settingsService: $this->settings,
					declaration: new ObligationDeclaration(),
					dates: $this->caseDates(),
					logger: $this->logger,
				),
			),
			dates: $this->caseDates(),
		);

	}//end setUp()

	/**
	 * createConsultation throws RuntimeException when ObjectService is unavailable.
	 *
	 * @return void
	 */
	public function testCreateConsultationFailsWithoutObjectService(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');

		$this->service->createConsultation(data: [
			'parentCase' => 'zaak-uuid',
			'adviceAuthority' => 'Brandweer',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '2026-07-01',
		]);

	}//end testCreateConsultationFailsWithoutObjectService()

	/**
	 * createConsultation throws RuntimeException when schema config is missing.
	 *
	 * @return void
	 */
	public function testCreateConsultationFailsWhenSchemaNotConfigured(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')
			->willReturnMap([
				['register', ''],
				['consultation_schema', ''],
			]);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Consultation schema not configured');

		$this->service->createConsultation(data: [
			'parentCase' => 'zaak-uuid',
			'adviceAuthority' => 'Brandweer',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '2026-07-01',
		]);

	}//end testCreateConsultationFailsWhenSchemaNotConfigured()

	/**
	 * createConsultation throws RuntimeException when parentZaak is missing.
	 *
	 * @return void
	 */
	public function testCreateConsultationFailsWhenParentZaakMissing(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('parentCase is required');

		$this->service->createConsultation(data: [
			'adviceAuthority' => 'Brandweer',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '2026-07-01',
		]);

	}//end testCreateConsultationFailsWhenParentZaakMissing()

	/**
	 * A consultation without its question is refused on the question (advice-onto-task 1.1 pin).
	 *
	 * @return void
	 */
	public function testCreateConsultationFailsWhenTheQuestionIsMissing(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'questionFormulation is required');

		$this->service->createConsultation(data: [
			'adviceAuthority' => 'Brandweer',
			'parentCase' => 'case-1',
			'latestResponseDate' => '2026-07-01',
		]);
	}//end testCreateConsultationFailsWhenTheQuestionIsMissing()

	/**
	 * A consultation whose latest response date is empty() after defaulting ("0") is refused on that date.
	 *
	 * @return void
	 */
	public function testCreateConsultationFailsWhenTheResponseDateIsEmpty(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$objectService->expects($this->never())->method('saveObject');
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'latestResponseDate is required');

		$this->service->createConsultation(data: [
			'adviceAuthority' => 'Brandweer',
			'parentCase' => 'case-1',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '0',
		]);
	}//end testCreateConsultationFailsWhenTheResponseDateIsEmpty()

	/**
	 * The overdue consultations a reader filter is given are only those it may read; without one, all (advice-onto-task 1.1 pin).
	 *
	 * @return void
	 */
	public function testTheOverdueReadKeepsOnlyWhatTheReaderMayRead(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('getOverdueConsultations')->willReturn([['id' => 'c-1'], ['id' => 'c-2']]);
		$service = new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $this->createMock(ObligationService::class),
			),
			dates: $this->caseDates(),
		);

		$mayRead = static fn (array $row): bool => $row['id'] === 'c-2';
		$this->assertSame(expected: [['id' => 'c-2']], actual: $service->getOverdueConsultations(mayRead: $mayRead));
		$this->assertSame(expected: ['c-1', 'c-2'], actual: array_column($service->getOverdueConsultations(), 'id'));
	}//end testTheOverdueReadKeepsOnlyWhatTheReaderMayRead()

	/**
	 * An answered request with no obligation behind it settles nothing; one with an obligation meets it (advice-onto-task 1.1 pin).
	 *
	 * @return void
	 */
	public function testOnlyAnObligationThatExistsIsSettled(): void {
		$objectService = new class {
			/**
			 * The stored consultation.
			 *
			 * @param string                 $id      The object id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return ['id' => $id, 'status' => 'legacy'];
			}

			/**
			 * Accept a partial write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				return ['id' => $patch->objectId] + $patch->data;
			}

			/**
			 * Accept a partial write made past the caller's rules.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options The target and uuid.
			 * @param bool                 $_rbac   Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true): array {
				return ['id' => (string)$options->uuid] + $object;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');
		$repository  = new ConsultationRepository(settingsService: $this->settings, logger: $this->logger);
		$obligations = $this->createMock(ObligationService::class);
		$obligations->method('idForSource')->willReturnMap([['con-none', ''], ['con-held', 'obl-1']]);
		$obligations->expects($this->once())->method('meet')->with('obl-1', $this->anything());
		$service = new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $obligations,
			),
			dates: $this->caseDates(),
		);

		$service->updateStatus(consultationId: 'con-none', newStatus: 'closed');
		$service->updateStatus(consultationId: 'con-held', newStatus: 'closed');
	}//end testOnlyAnObligationThatExistsIsSettled()

	/**
	 * A save that answers the stored array names the consultation by the id it was stored under (advice-onto-task 1.1 pin).
	 *
	 * @return void
	 */
	public function testASavedArrayNamesTheConsultation(): void {
		$objectService = new class {
			/**
			 * Store the consultation under a new id.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param mixed                $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true): array {
				return ['id' => 'con-9'] + $object;
			}

			/**
			 * Accept a partial write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				return ['id' => $patch->objectId] + $patch->data;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('nextConsultationNumber')->willReturn('CON-2026-001');
		$this->adviceDelegation->expects($this->once())->method('raiseAdviceDecision')
			->with('consultation', 'con-9', $this->anything())->willReturn('dec-1');
		$service = new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $this->createMock(ObligationService::class),
			),
			dates: $this->caseDates(),
		);

		$created = $service->createConsultation(
			data: [
				'parentCase' => 'case-1',
				'adviceAuthority' => 'Brandweer',
				'questionFormulation' => 'Is het brandveilig?',
				'latestResponseDate' => '2026-07-01',
			]
		);

		$this->assertSame(expected: 'con-9', actual: $created['id']);
	}//end testASavedArrayNamesTheConsultation()

	/**
	 * A consultation service over a stored row 'con-9', with the given repository, obligations and task store.
	 *
	 * @param ConsultationRepository $repository  The repository double.
	 * @param ObligationService      $obligations The obligations double.
	 * @param AdviceTaskStore        $taskStore   The task store double.
	 * @param string|null            $decisionRef The ref decidesk answers, or null when it refuses.
	 *
	 * @return ConsultationService
	 */
	private function serviceOverOneRow(
		ConsultationRepository $repository,
		ObligationService $obligations,
		AdviceTaskStore $taskStore,
		?string $decisionRef = null,
	): ConsultationService {
		$objectService = new class {
			/**
			 * Store the consultation under a new id.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param mixed                $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true): array {
				return ['id' => 'con-9'] + $object;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');
		$repository->method('nextConsultationNumber')->willReturn('CON-2026-001');
		if ($decisionRef === null) {
			$this->adviceDelegation->method('raiseAdviceDecision')
				->willThrowException(new \RuntimeException('decidesk is not installed'));
		} else {
			$this->adviceDelegation->method('raiseAdviceDecision')->willReturn($decisionRef);
		}

		return new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $obligations,
				taskStore: $taskStore,
			),
			dates: $this->caseDates(),
		);
	}//end serviceOverOneRow()

	/**
	 * A mandatory consultation decidesk refuses.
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
	 * A refused raise deletes the saved row and places no obligation and no task.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARefusedConsultationLeavesNoRowObligationOrTask(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->once())->method('withdrawRefused')->with('con-9')->willReturn(true);
		$obligations = $this->createMock(ObligationService::class);
		$obligations->expects($this->never())->method('place');
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->never())->method('fileConsultation');
		$service = $this->serviceOverOneRow(repository: $repository, obligations: $obligations, taskStore: $taskStore);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable: decidesk is not installed');

		$service->createConsultation(data: $this->mandatoryRequest());
	}//end testARefusedConsultationLeavesNoRowObligationOrTask()

	/**
	 * When the refused row cannot be deleted, its obligation still holds the case.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARowThatCannotBeTakenBackStillHoldsTheCase(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->once())->method('withdrawRefused')->with('con-9')->willReturn(false);
		$obligations = $this->createMock(ObligationService::class);
		$obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['source'] === 'con-9' && $o['case'] === 'case-1'));
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->never())->method('fileConsultation');
		$service = $this->serviceOverOneRow(repository: $repository, obligations: $obligations, taskStore: $taskStore);

		$this->expectException(\RuntimeException::class);

		$service->createConsultation(data: $this->mandatoryRequest());
	}//end testARowThatCannotBeTakenBackStillHoldsTheCase()

	/**
	 * When decidesk raised the Decision but its ref cannot be written, the row stays as its subject and the case is held.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARaisedDecisionWhoseRefCannotBeWrittenKeepsTheRowAndHoldsTheCase(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->never())->method('withdrawRefused');
		$obligations = $this->createMock(ObligationService::class);
		$obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['source'] === 'con-9' && $o['case'] === 'case-1'));
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->never())->method('fileConsultation');
		// The object service double can save but not patch, so writing the ref fails.
		$service = $this->serviceOverOneRow(repository: $repository, obligations: $obligations, taskStore: $taskStore, decisionRef: 'dec-1');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable: object_service_cannot_write_partially');

		$service->createConsultation(data: $this->mandatoryRequest());
	}//end testARaisedDecisionWhoseRefCannotBeWrittenKeepsTheRowAndHoldsTheCase()

	/**
	 * updateStatus throws RuntimeException for an unrecognized status.
	 *
	 * @return void
	 */
	public function testUpdateStatusRejectsInvalidStatus(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Invalid status: ongeldig');

		$this->service->updateStatus(consultationId: 'con-uuid', newStatus: 'ongeldig');

	}//end testUpdateStatusRejectsInvalidStatus()

	/**
	 * submitResponse throws RuntimeException for an unrecognized advice type.
	 *
	 * @return void
	 */
	public function testSubmitResponseRejectsInvalidAdvice(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Invalid advice type: unknown');

		$this->service->submitResponse(
			consultationId: 'con-uuid',
			response: ['advice' => 'unknown'],
		);

	}//end testSubmitResponseRejectsInvalidAdvice()

	/**
	 * getBlockingConsultations returns only mandatory non-terminal consultations.
	 *
	 * @return void
	 */
	public function testGetBlockingConsultationsReturnsOnlyMandatoryOpen(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);

		$consultations = [
			['id' => 'c1', 'mandatory' => true,  'status' => 'open'],
			['id' => 'c2', 'mandatory' => true,  'status' => 'advice_uitgebracht'],
			['id' => 'c3', 'mandatory' => false, 'status' => 'open'],
			['id' => 'c4', 'mandatory' => true,  'status' => 'closed'],
		];

		$objectService->method('searchObjectsBySlug')->willReturn($consultations);

		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$blocking = $this->service->getBlockingConsultations(caseId: 'zaak-uuid');

		$this->assertCount(1, $blocking);
		$this->assertSame('c1', $blocking[0]['id']);

	}//end testGetBlockingConsultationsReturnsOnlyMandatoryOpen()

	/**
	 * validateDependencyCycle returns true when the ID is a direct self-reference.
	 *
	 * @return void
	 */
	public function testValidateDependencyCycleDetectsSelfReference(): void {
		$result = $this->service->validateDependencyCycle(
			consultationId: 'con-uuid',
			dependsOn: ['con-uuid'],
		);

		$this->assertTrue($result);

	}//end testValidateDependencyCycleDetectsSelfReference()

	/**
	 * validateDependencyCycle returns false for an empty dependsOn list.
	 *
	 * @return void
	 */
	public function testValidateDependencyCycleReturnsFalseForEmptyList(): void {
		$result = $this->service->validateDependencyCycle(
			consultationId: 'con-uuid',
			dependsOn: [],
		);

		$this->assertFalse($result);

	}//end testValidateDependencyCycleReturnsFalseForEmptyList()

	/**
	 * approveExtension throws RuntimeException for an invalid date format.
	 *
	 * @return void
	 */
	public function testApproveExtensionRejectsInvalidDateFormat(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($objectService);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Invalid date format');

		$this->service->approveExtension(
			consultationId: 'con-uuid',
			newDeadline: '01-07-2026',
		);

	}//end testApproveExtensionRejectsInvalidDateFormat()

	/**
	 * A move the declared status graph does not allow is refused, naming both statuses.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAMoveTheStatusGraphDoesNotAllowIsRefused(): void {
		$objectService = $this->createMock(ConsultationObjectServiceStub::class);
		$objectService->method('find')->willReturn(['id' => 'con-uuid', 'status' => 'closed']);
		$objectService->expects($this->never())->method('saveObject');
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$this->expectException(exception: \RuntimeException::class);
		$this->expectExceptionMessage(message: 'Invalid status transition: closed -> open');

		$this->service->updateStatus(consultationId: 'con-uuid', newStatus: 'open');

	}//end testAMoveTheStatusGraphDoesNotAllowIsRefused()

	/**
	 * A stored status outside the graph does not constrain the move, and closing stamps closedAt.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAStoredStatusOutsideTheGraphDoesNotConstrainTheMove(): void {
		$objectService = new class {

			/**
			 * The patches written, in order.
			 *
			 * @var array<int, ObjectPatch>
			 */
			public array $patches = [];

			/**
			 * The stored consultation.
			 *
			 * @param string                 $id      The object id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return ['id' => $id, 'status' => 'legacy'];
			}

			/**
			 * Record a partial write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = $patch;
				return ['id' => $patch->objectId] + $patch->data;
			}

			/**
			 * Record a partial write made past the caller's rules (the stored row saved whole).
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options The target and uuid.
			 * @param bool                 $_rbac   Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true): array {
				return $this->patchObject(patch: new ObjectPatch(objectId: (string)$options->uuid, data: $object, target: $options->target));
			}

			/**
			 * No rows.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				return [];
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$result = $this->service->updateStatus(consultationId: 'con-uuid', newStatus: 'closed');

		$this->assertSame(expected: ['id' => 'con-uuid', 'status' => 'closed'], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $objectService->patches);
		$this->assertSame(expected: 'con-uuid', actual: $objectService->patches[0]->objectId);
		$this->assertSame(expected: 'closed', actual: $objectService->patches[0]->data['status']);
		$this->assertArrayHasKey(key: 'closedAt', array: $objectService->patches[0]->data);

	}//end testAStoredStatusOutsideTheGraphDoesNotConstrainTheMove()

	/**
	 * Answering a request still open first writes receipt and work, then the answer,
	 * so the declared lifecycle (answer from in_handling only) never refuses it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function testAnAnswerOnAnOpenRequestWalksTheDeclaredSteps(): void {
		$objectService = new class {

			/**
			 * The patches written, in order.
			 *
			 * @var array<int, ObjectPatch>
			 */
			public array $patches = [];

			/**
			 * The stored consultation, still open.
			 *
			 * @param string                 $id      The object id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return ['id' => $id, 'status' => 'open'];
			}

			/**
			 * Record a partial write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = $patch;
				return ['id' => $patch->objectId] + $patch->data;
			}

			/**
			 * Record a partial write made past the caller's rules (the stored row saved whole).
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options The target and uuid.
			 * @param bool                 $_rbac   Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true): array {
				return $this->patchObject(patch: new ObjectPatch(objectId: (string)$options->uuid, data: $object, target: $options->target));
			}

			/**
			 * No rows.
			 *
			 * @param array<string, mixed> $query    The query.
			 * @param mixed                ...$scope Ignored.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				return [];
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');

		$result = $this->service->submitResponse(consultationId: 'con-uuid', response: ['advice' => 'positive', 'notes' => 'No objection']);

		$this->assertSame(expected: 'advice_uitgebracht', actual: $result['status']);
		$this->assertSame(
			expected: ['received', 'in_handling', 'advice_uitgebracht'],
			actual: array_map(static fn (ObjectPatch $patch): string => (string)$patch->data['status'], $objectService->patches)
		);
		$this->assertSame(expected: ['status' => 'received'], actual: $objectService->patches[0]->data);
		$this->assertSame(expected: 'positive', actual: $objectService->patches[2]->data['advice']);
		$this->assertSame(expected: 'No objection', actual: $objectService->patches[2]->data['notes']);

	}//end testAnAnswerOnAnOpenRequestWalksTheDeclaredSteps()

	/**
	 * Only a request flagged mandatory with the boolean true, and not answered, closed or withdrawn, blocks.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testOnlyAnUnansweredMandatoryRequestBlocks(): void {
		$this->assertTrue(condition: $this->service->consultationBlocks(consultation: ['mandatory' => true, 'status' => 'received']));
		$this->assertTrue(condition: $this->service->consultationBlocks(consultation: ['mandatory' => true]));
		$this->assertFalse(condition: $this->service->consultationBlocks(consultation: ['mandatory' => true, 'status' => 'withdrawn']));
		$this->assertFalse(condition: $this->service->consultationBlocks(consultation: ['mandatory' => 'true', 'status' => 'open']));
		$this->assertFalse(condition: $this->service->consultationBlocks(consultation: ['status' => 'open']));

	}//end testOnlyAnUnansweredMandatoryRequestBlocks()

	/**
	 * A service under `advice_store: task`, whose object service counts every row it is asked to write.
	 *
	 * @param ConsultationRepository $repository  The repository double.
	 * @param ObligationService      $obligations The obligations double.
	 * @param AdviceTaskStore        $taskStore   The task store double.
	 * @param object                 $rows        Receives `$rows->writes` for each row write.
	 * @param string|null            $decisionRef The ref decidesk answers, or null when it refuses.
	 *
	 * @return ConsultationService
	 */
	private function taskOnlyService(
		ConsultationRepository $repository,
		ObligationService $obligations,
		AdviceTaskStore $taskStore,
		object $rows,
		?string $decisionRef = 'dec-1',
	): ConsultationService {
		$objectService = new class ($rows) {
			/**
			 * Constructor.
			 *
			 * @param object $rows The write counter.
			 */
			public function __construct(private readonly object $rows) {
			}

			/**
			 * Count a save.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param mixed                $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true): array {
				$this->rows->writes++;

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
				$this->rows->writes++;

				return ['id' => $patch->objectId] + $patch->data;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');
		$taskStore->method('writesTasks')->willReturn(true);
		$repository->method('nextConsultationNumber')->willReturn('CON-2026-001');
		if ($decisionRef === null) {
			$this->adviceDelegation->method('raiseAdviceDecision')->willThrowException(new \RuntimeException('decidesk is not installed'));
		} else {
			$this->adviceDelegation->method('raiseAdviceDecision')->willReturn($decisionRef);
		}

		return new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->adviceDelegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $obligations,
				taskStore: $taskStore,
			),
			dates: $this->caseDates(),
		);
	}//end taskOnlyService()

	/**
	 * Under `task`, opening a consultation files one task and writes no consultation row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function testOpeningAConsultationUnderTheTaskStoreWritesOnlyATask(): void {
		$rows = (object)['writes' => 0];
		$filed = [];
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->once())->method('fileConsultation')->willReturnCallback(
			static function (array $consultation, string $rowId) use (&$filed): string {
				$filed = ['consultation' => $consultation, 'rowId' => $rowId];

				return 'task-1';
			}
		);
		$service = $this->taskOnlyService(
			repository: $this->createMock(ConsultationRepository::class),
			obligations: $this->createMock(ObligationService::class),
			taskStore: $taskStore,
			rows: $rows
		);

		$created = $service->createConsultation(data: $this->mandatoryRequest());

		$this->assertSame(expected: 0, actual: $rows->writes);
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $created['id']);
		$this->assertSame(expected: $created['id'], actual: $filed['rowId']);
		$this->assertSame(expected: 'dec-1', actual: $filed['consultation']['decisionRef']);
		$this->assertSame(expected: 'CON-2026-001', actual: $filed['consultation']['consultationNumber']);
		$this->assertSame(expected: 'dec-1', actual: $created['decisionRef']);
	}//end testOpeningAConsultationUnderTheTaskStoreWritesOnlyATask()

	/**
	 * Under `task`, a refused Decision writes no task and places no obligation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARefusedDecisionUnderTheTaskStoreWritesNothing(): void {
		$rows = (object)['writes' => 0];
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->never())->method('fileConsultation');
		$obligations = $this->createMock(ObligationService::class);
		$obligations->expects($this->never())->method('place');
		$service = $this->taskOnlyService(
			repository: $this->createMock(ConsultationRepository::class),
			obligations: $obligations,
			taskStore: $taskStore,
			rows: $rows,
			decisionRef: null
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable: decidesk is not installed');

		try {
			$service->createConsultation(data: $this->mandatoryRequest());
		} finally {
			$this->assertSame(expected: 0, actual: $rows->writes);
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
		$rows = (object)['writes' => 0];
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->expects($this->once())->method('fileConsultation')->willReturn('');
		$obligations = $this->createMock(ObligationService::class);
		$obligations->expects($this->once())->method('place')
			->with($this->callback(static fn (array $o): bool => $o['case'] === 'case-1'));
		$service = $this->taskOnlyService(
			repository: $this->createMock(ConsultationRepository::class),
			obligations: $obligations,
			taskStore: $taskStore,
			rows: $rows
		);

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
		$rows = (object)['writes' => 0];
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('getConsultation')->willReturn(['id' => 'con-1', 'status' => 'open']);
		$follower = $this->createMock(\OCA\Dossiq\Service\Advice\ConsultationTaskFollower::class);
		$follower->expects($this->exactly(2))->method('follow')->willReturn(true);
		$taskStore = $this->createMock(AdviceTaskStore::class);
		$taskStore->method('consultationFollower')->willReturn($follower);
		$service = $this->taskOnlyService(
			repository: $repository,
			obligations: $this->createMock(ObligationService::class),
			taskStore: $taskStore,
			rows: $rows
		);

		$answered = $service->submitResponse(consultationId: 'con-1', response: ['advice' => 'positive', 'notes' => 'Akkoord']);
		$withdrawn = $service->updateStatus(consultationId: 'con-1', newStatus: 'withdrawn');

		$this->assertSame(expected: 0, actual: $rows->writes);
		$this->assertSame(expected: 'advice_uitgebracht', actual: $answered['status']);
		$this->assertSame(expected: 'withdrawn', actual: $withdrawn['status']);
	}//end testAResponseAndAStatusMoveUnderTheTaskStoreWriteOnlyTheTask()
}//end class
