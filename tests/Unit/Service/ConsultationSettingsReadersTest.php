<?php

/**
 * The Adviseringsbeheer settings reach advice requests: the default term at
 * creation, the due-soon list and the bottleneck report, and the endpoints
 * that serve them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use DateTimeImmutable;
use OCA\Dossiq\Controller\ConsultationReportController;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Advice\ConsultationTaskReader;
use OCA\Dossiq\Service\Advice\ConsultationTaskFollower;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationReports;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\Obligations\ObligationDeclaration;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * An object store that keeps what is saved and answers searches by status.
 */
class SettingsReadersObjectStore {

	/**
	 * The stored rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * The last saved payload.
	 *
	 * @var array<string, mixed>
	 */
	public array $saved = [];

	/**
	 * Search rows; a `status` filter narrows them.
	 *
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $filters  The filters.
	 * @param bool                 $_rbac    Unused: the double has no read rules.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters, bool $_rbac = true): array {
		return array_values(array_filter($this->rows, static fn (array $row): bool => isset($filters['status']) === false || ($row['status'] ?? '') === $filters['status']));
	}//end searchObjectsBySlug()

	/**
	 * Save an object.
	 *
	 * @param array<string, mixed> $object   The payload.
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$register = $options->target->register;
		$schema = $options->target->schema;
		$this->saved = $object;

		return $object + ['id' => 'cn-new'];
	}//end saveObject()

	/**
	 * Find a stored row by id, or null.
	 *
	 * @param string $id      The id.
	 * @param mixed  $options The find options.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
		foreach ($this->rows as $row) {
			if (($row['id'] ?? null) === $id) {
				return $row;
			}
		}

		return null;
	}//end find()

	/**
	 * Patch an object.
	 *
	 * @param string               $objectId The id.
	 * @param array<string, mixed> $data     The changes.
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 *
	 * @return array<string, mixed>
	 */
	public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
		$objectId = $patch->objectId;
		$data = $patch->data;
		$register = $patch->target->register;
		$schema = $patch->target->schema;
		return $data + ['id' => $objectId];
	}//end patchObject()
}//end class

/**
 * Each Adviseringsbeheer setting has a reader that advice requests reach.
 */
class ConsultationSettingsReadersTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The service over a store, with these settings, on 24 October 2026.
	 *
	 * @param SettingsReadersObjectStore  $store      The object store.
	 * @param array<string, string>       $config     The settings.
	 * @param AdviceTaskStore|null        $taskStore  The advice_store gateway.
	 * @param ConsultationTaskReader|null $taskReader The case's consultations from their tasks.
	 *
	 * @return ConsultationService
	 */
	private function service(
		SettingsReadersObjectStore $store,
		array $config = [],
		?AdviceTaskStore $taskStore = null,
		?ConsultationTaskReader $taskReader = null
	): ConsultationService {
		$config += ['register' => 'dossiq', 'consultation_schema' => 'consultation'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$delegation = $this->createMock(AdviceDelegationService::class);
		$delegation->method('raiseAdviceDecision')->willReturn('decision-1');
		$repository = new ConsultationRepository(settingsService: $settings, logger: $logger, taskReader: $taskReader);

		return new ConsultationService(
			settingsService: $settings,
			logger: $logger,
			adviceDelegation: $delegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: new ObligationService(
					settingsService: $settings,
					declaration: new ObligationDeclaration(),
					dates: $this->caseDates(),
					logger: $logger
				),
				taskStore: $taskStore,
			),
			dates: $this->caseDates(),
			terms: new ConsultationTerms(settingsService: $settings, today: new DateTimeImmutable('2026-10-24')),
		);
	}//end service()

	/**
	 * The two reports over the given store.
	 *
	 * @param SettingsReadersObjectStore $store  The store.
	 * @param array<string, string>      $config The app config.
	 *
	 * @return ConsultationReports
	 */
	private function reports(SettingsReadersObjectStore $store, array $config = []): ConsultationReports {
		$config += ['register' => 'dossiq', 'consultation_schema' => 'consultation'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new ConsultationReports(
			repository: new ConsultationRepository($settings, $this->createMock(LoggerInterface::class)),
			terms: new ConsultationTerms(settingsService: $settings, today: new DateTimeImmutable('2026-10-24')),
		);
	}//end reports()

	/**
	 * An advice request created without a deadline gets the default term.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-an-advice-request-without-a-deadline-gets-the-default-term
	 *
	 * @return void
	 */
	public function testCreateGivesTheDefaultTerm(): void {
		$store = new SettingsReadersObjectStore();
		$this->service($store, ['consultation_default_deadline_days' => '21'])->createConsultation(data: [
			'parentCase' => 'case-1',
			'adviceAuthority' => 'Welstandscommissie',
			'questionFormulation' => 'Past de gevel?',
		]);

		self::assertSame('2026-11-14', $store->saved['latestResponseDate']);
	}//end testCreateGivesTheDefaultTerm()

	/**
	 * The due-soon list and the bottleneck report read the stored requests.
	 *
	 * @return void
	 */
	public function testDueSoonAndBottlenecksReadTheStoredRequests(): void {
		$store = new SettingsReadersObjectStore();
		$store->rows = [
			['id' => 'a', 'status' => 'open', 'latestResponseDate' => '2026-10-26', 'adviceAuthority' => 'Brandweer', 'createdAt' => date('Y-m-d') . 'T09:00:00+00:00'],
			['id' => 'b', 'status' => 'in_handling', 'latestResponseDate' => '2026-11-30', 'adviceAuthority' => 'Brandweer', 'createdAt' => date('Y-m-d') . 'T09:00:00+00:00'],
		];
		$service = $this->reports($store);

		$due = $service->getDueSoonConsultations();
		self::assertSame(['a'], array_column($due['results'], 'id'));
		self::assertSame(5, $due['warningOffsetDays']);
		self::assertSame(2, $service->getBottlenecks()['bodies'][0]['total']);

		$none = $service->getDueSoonConsultations(mayRead: static fn (array $consultation): bool => false);
		self::assertSame([], $none['results'], 'A filter that keeps nothing lists nothing');
	}//end testDueSoonAndBottlenecksReadTheStoredRequests()

	/**
	 * Both lists have an endpoint, routed before the `{id}` route.
	 *
	 * @return void
	 */
	public function testTheEndpointsAreRoutedBeforeTheIdRoute(): void {
		$routes = (string)file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		$show = strpos($routes, "'consultation#show'");
		foreach (['dueSoon' => '/api/consultations/due-soon', 'bottlenecks' => '/api/consultations/bottlenecks', 'board' => '/api/consultations/board'] as $method => $url) {
			$at = strpos($routes, "'consultationReport#" . $method . "'");
			self::assertNotFalse($at);
			self::assertLessThan($show, $at);
			self::assertStringContainsString($url, substr($routes, $at, 120));
			self::assertTrue(method_exists(ConsultationReportController::class, $method));
		}

		$overdue = strpos($routes, "'consultation#overdue'");
		self::assertNotFalse($overdue);
		self::assertLessThan($show, $overdue, 'GET /api/consultations/overdue would otherwise be read as the request with id "overdue"');
	}//end testTheEndpointsAreRoutedBeforeTheIdRoute()
	/**
	 * A created consultation reaches the advice_store gateway with its id and its deadline.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 *
	 * @return void
	 */
	public function testACreatedConsultationReachesTheTaskStore(): void {
		$handed = [];
		$taskStore = $this->createMock(originalClassName: AdviceTaskStore::class);
		$taskStore->expects($this->once())->method('fileConsultation')->willReturnCallback(
			function (array $consultation, string $rowId) use (&$handed): string {
				$handed = ['consultation' => $consultation, 'rowId' => $rowId];
				return 'task-1';
			}
		);

		$service = $this->service(
			store: new SettingsReadersObjectStore(),
			config: ['consultation_default_deadline_days' => '21'],
			taskStore: $taskStore
		);
		$service->createConsultation(data: [
			'parentCase' => 'case-1',
			'adviceAuthority' => 'Welstandscommissie',
			'questionFormulation' => 'Past de gevel?',
		]);

		self::assertSame(expected: 'cn-new', actual: $handed['rowId']);
		self::assertSame(expected: 'case-1', actual: $handed['consultation']['parentCase']);
		self::assertSame(expected: '2026-11-14', actual: $handed['consultation']['latestResponseDate']);
		self::assertSame(expected: 'open', actual: $handed['consultation']['status']);
	}//end testACreatedConsultationReachesTheTaskStore()

	/**
	 * An answer and a withdrawal reach the task follower with the row id and what was written.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 *
	 * @return void
	 */
	public function testAnAnswerAndAWithdrawalReachTheTaskStore(): void {
		$handed = [];
		$follower = $this->createMock(originalClassName: ConsultationTaskFollower::class);
		$follower->expects($this->exactly(count: 3))->method('follow')->willReturnCallback(
			function (string $rowId, array $update, array $response = []) use (&$handed): bool {
				$handed[] = ['rowId' => $rowId, 'status' => $update['status'], 'notes' => ($update['notes'] ?? null), 'outside' => (($response['answeredOutside'] ?? false) === true)];
				return true;
			}
		);

		$store = new SettingsReadersObjectStore();
		$store->rows = [['id' => 'cn-1', 'status' => 'open'], ['id' => 'cn-2', 'status' => 'open'], ['id' => 'cn-3', 'status' => 'open']];
		$taskStore = $this->createMock(originalClassName: AdviceTaskStore::class);
		$taskStore->method('consultationFollower')->willReturn($follower);
		$service = $this->service(store: $store, taskStore: $taskStore);
		$service->submitResponse(consultationId: 'cn-1', response: ['advice' => 'positive', 'notes' => 'Akkoord']);
		$service->updateStatus(consultationId: 'cn-2', newStatus: 'withdrawn');
		// 4.5: the case link's collect says the answer came in from outside; the key is not written on the row.
		$service->submitResponse(consultationId: 'cn-3', response: ['advice' => 'positive', 'notes' => 'Welstand: akkoord', 'answeredOutside' => true]);

		self::assertSame(
			expected: [
				['rowId' => 'cn-1', 'status' => 'advice_uitgebracht', 'notes' => 'Akkoord', 'outside' => false],
				['rowId' => 'cn-2', 'status' => 'withdrawn', 'notes' => null, 'outside' => false],
				['rowId' => 'cn-3', 'status' => 'advice_uitgebracht', 'notes' => 'Welstand: akkoord', 'outside' => true],
			],
			actual: $handed
		);
	}//end testAnAnswerAndAWithdrawalReachTheTaskStore()

	/**
	 * An answer settles the obligation behind its advice request, so the step it withheld is released.
	 *
	 * The live pass of case-type-advice-types 4.1 (7 Dec 2026) answered a
	 * mandatory Brandveiligheid advice and the step to Besluitvorming stayed
	 * withheld: only a status move settled the obligation, the answer did not.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 *
	 * @return void
	 */
	public function testAnAnswerSettlesTheAdviceObligation(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$store = new SettingsReadersObjectStore();
		$store->rows = [['id' => 'cn-1', 'status' => 'open']];
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'consultation_schema' => 'consultation'][$key] ?? $default)
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$obligations = $this->createMock(originalClassName: ObligationService::class);
		$obligations->method('idForSource')->willReturnMap([['cn-1', 'obligation-1']]);
		$obligations->expects($this->once())->method('meet')->with('obligation-1', $this->stringContains(string: 'advice_uitgebracht'))->willReturn(true);
		$obligations->expects($this->never())->method('withdraw');
		$repository = new ConsultationRepository(settingsService: $settings, logger: $logger);
		$service = new ConsultationService(
			settingsService: $settings,
			logger: $logger,
			adviceDelegation: $this->createMock(originalClassName: AdviceDelegationService::class),
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $obligations,
			),
			dates: $this->caseDates(),
		);

		$answer = $service->submitResponse(consultationId: 'cn-1', response: ['advice' => 'positive', 'notes' => 'Brandtrap voldoet']);

		self::assertSame(expected: 'advice_uitgebracht', actual: $answer['status']);
	}//end testAnAnswerSettlesTheAdviceObligation()
	/**
	 * Whether a consultation was answered in the portal is the task reader's answer; without one it never was.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 *
	 * @return void
	 */
	public function testAnsweredInPortalIsTheTaskReadersAnswer(): void {
		$store  = new SettingsReadersObjectStore();
		$reader = $this->createMock(originalClassName: ConsultationTaskReader::class);
		$reader->expects($this->once())->method('answeredInPortal')->with('case-1', 'cn-1')->willReturn(true);

		self::assertTrue($this->service(store: $store, taskReader: $reader)->isAnsweredInPortal(caseId: 'case-1', consultationId: 'cn-1'));
		self::assertFalse($this->service(store: $store)->isAnsweredInPortal(caseId: 'case-1', consultationId: 'cn-1'));
	}//end testAnsweredInPortalIsTheTaskReadersAnswer()

	/**
	 * Under the task store the case's consultations come from its tasks; the rows answer when it does not answer.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 *
	 * @return void
	 */
	public function testTheCasesConsultationsReadTheStoreTheSettingNames(): void {
		$store = new SettingsReadersObjectStore();
		$store->rows = [['id' => 'cn-row', 'mandatory' => true, 'status' => 'open']];
		$fromTasks = [['id' => 'cn-task', 'task' => 'task-1', 'mandatory' => true, 'status' => 'open']];

		$reader = $this->createMock(originalClassName: ConsultationTaskReader::class);
		$reader->method('consultationsOn')->with('case-1')->willReturn($fromTasks);
		self::assertSame(expected: $fromTasks, actual: $this->service(store: $store, taskReader: $reader)->getConsultationsForCase(caseId: 'case-1'));

		$notAsked = $this->createMock(originalClassName: ConsultationTaskReader::class);
		$notAsked->method('consultationsOn')->willReturn(null);
		$rows = $this->service(store: $store, taskReader: $notAsked)->getConsultationsForCase(caseId: 'case-1');
		self::assertSame(expected: ['cn-row'], actual: array_column($rows, 'id'));
		self::assertSame(expected: ['cn-row'], actual: array_column($this->service(store: $store)->getConsultationsForCase(caseId: 'case-1'), 'id'));
	}//end testTheCasesConsultationsReadTheStoreTheSettingNames()

	/**
	 * The blocking guard keeps reading the rows, whatever the task store answers.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 *
	 * @return void
	 */
	public function testTheBlockingGuardKeepsReadingTheRows(): void {
		$store = new SettingsReadersObjectStore();
		$store->rows = [['id' => 'cn-row', 'mandatory' => true, 'status' => 'open']];
		$reader = $this->createMock(originalClassName: ConsultationTaskReader::class);
		$reader->method('consultationsOn')->willReturn([['id' => 'cn-task', 'mandatory' => true, 'status' => 'in_handling']]);

		$blocking = $this->service(store: $store, taskReader: $reader)->getBlockingConsultations(caseId: 'case-1');
		self::assertSame(expected: ['cn-row'], actual: array_column($blocking, 'id'));
	}//end testTheBlockingGuardKeepsReadingTheRows()
}//end class
