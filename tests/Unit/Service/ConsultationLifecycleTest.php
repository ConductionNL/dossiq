<?php

/**
 * ConsultationService lifecycle tests
 *
 * Covers what the older suite leaves untested: deadline extensions, the
 * fail-closed decidesk raise, the mandatory request placing its obligation,
 * a withdrawal withdrawing (not meeting) that obligation, an answer carrying
 * its terms, and an object-shaped save naming the consultation by uuid.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationTerms;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for the ConsultationService lifecycle paths.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ConsultationService::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligationSettlement::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationRepository::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationTerms::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligations::class)]
class ConsultationLifecycleTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * Settings service, mocked.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * Logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Advice delegation, mocked.
	 *
	 * @var AdviceDelegationService&MockObject
	 */
	private AdviceDelegationService $delegation;

	/**
	 * Obligations, mocked.
	 *
	 * @var ObligationService&MockObject
	 */
	private ObligationService $obligations;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'consultation_schema' => 'consultation',
				default => $default,
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->delegation = $this->createMock(AdviceDelegationService::class);
		$this->obligations = $this->createMock(ObligationService::class);
	}//end setUp()

	/**
	 * An object service stub that stores, finds and records every patch.
	 *
	 * @param mixed  $saved  What saveObject answers.
	 * @param string $status The stored status find answers.
	 *
	 * @return object The stub.
	 */
	private function store(mixed $saved = null, string $status = 'legacy'): object {
		return new class($saved, $status) {
			/**
			 * Every patch written, as [id, data].
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * The last object saved.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $savedObject = null;

			/**
			 * Construct the stub.
			 *
			 * @param mixed  $saved  What saveObject answers.
			 * @param string $status The stored status.
			 */
			public function __construct(private mixed $saved, private string $status) {
			}//end __construct()

			/**
			 * Store a consultation.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param mixed                $options Ignored.
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true): mixed {
				$uuid = ($options instanceof ObjectSaveOptions) ? $options->uuid : null;
				if ($uuid !== null) {
					// A partial write past the caller's rules: the stored row saved whole.
					if (($object['status'] ?? null) === $this->status) {
						unset($object['status']);
					}

					$this->patches[] = [$uuid, $object];
					return ['id' => $uuid] + $object;
				}

				$this->savedObject = $object;
				return $this->saved;
			}//end saveObject()

			/**
			 * Find the stored consultation.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return ['id' => $id, 'status' => $this->status];
			}//end find()

			/**
			 * Record a partial write.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = [$patch->objectId, $patch->data];
				return ['id' => $patch->objectId] + $patch->data;
			}//end patchObject()
		};
	}//end store()

	/**
	 * Build the service over an object service and a repository.
	 *
	 * @param object                      $objectService The stub.
	 * @param ConsultationRepository|null $repository    A repository, real when null.
	 *
	 * @return ConsultationService The service.
	 */
	private function service(object $objectService, ?ConsultationRepository $repository = null): ConsultationService {
		$this->settings->method('getObjectService')->willReturn($objectService);
		$repository ??= new ConsultationRepository(settingsService: $this->settings, logger: $this->logger);

		return new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->delegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $this->obligations,
			),
			dates: $this->caseDates(),
		);
	}//end service()

	/**
	 * A repository that numbers consultations and declares what an advice obligation blocks.
	 *
	 * @param array<int, string> $blocks The declared blocks.
	 *
	 * @return ConsultationRepository&MockObject The repository.
	 */
	private function numberingRepository(array $blocks = []): ConsultationRepository {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->method('nextConsultationNumber')->willReturn('ADV-2026-007');
		$repository->method('declaredObligationBlocks')->willReturn($blocks);
		return $repository;
	}//end numberingRepository()

	/**
	 * A valid consultation as a form fills it in.
	 *
	 * @param array<string, mixed> $extra Fields to add or override.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function request(array $extra = []): array {
		return $extra + [
			'parentCase' => 'case-1',
			'adviceAuthority' => 'Brandweer',
			'questionFormulation' => 'Is het brandveilig?',
			'latestResponseDate' => '2026-07-01',
		];
	}//end request()

	/**
	 * Requesting an extension records when, why, and that it is not yet approved.
	 *
	 * @return void
	 */
	public function testRequestExtensionRecordsTheRequest(): void {
		$store = $this->store();
		$result = $this->service(objectService: $store)->requestExtension('con-1', 'Te weinig tijd');

		self::assertCount(1, $store->patches);
		[$id, $data] = $store->patches[0];
		self::assertSame('con-1', $id);
		self::assertSame('Te weinig tijd', $data['extensionJustification']);
		self::assertFalse($data['extensionApproved']);
		self::assertNotEmpty($data['extensionRequestedAt']);
		self::assertSame(
			['id' => 'con-1', 'extensionRequestedAt' => $data['extensionRequestedAt'], 'extensionJustification' => 'Te weinig tijd'],
			$result
		);
	}//end testRequestExtensionRecordsTheRequest()

	/**
	 * Approving an extension moves the deadline and marks it approved.
	 *
	 * @return void
	 */
	public function testApproveExtensionMovesTheDeadline(): void {
		$store = $this->store();
		$result = $this->service(objectService: $store)->approveExtension('con-1', '2026-08-15');

		self::assertSame([['con-1', ['latestResponseDate' => '2026-08-15', 'extensionApproved' => true]]], $store->patches);
		self::assertSame(['id' => 'con-1', 'latestResponseDate' => '2026-08-15', 'extensionApproved' => true], $result);
	}//end testApproveExtensionMovesTheDeadline()

	/**
	 * A date with trailing text is refused before anything is written.
	 *
	 * @return void
	 */
	public function testApproveExtensionRefusesATrailingDate(): void {
		$store = $this->store();
		try {
			$this->service(objectService: $store)->approveExtension('con-1', '2026-08-15T00:00');
			self::fail('A non Y-m-d deadline must be refused');
		} catch (RuntimeException $e) {
			self::assertSame('Invalid date format; expected Y-m-d', $e->getMessage());
		}

		self::assertSame([], $store->patches);
	}//end testApproveExtensionRefusesATrailingDate()

	/**
	 * When decidesk cannot raise the advice decision the create fails closed and says so.
	 *
	 * @return void
	 */
	public function testCreateFailsClosedWhenDecideskIsUnavailable(): void {
		$store = $this->store(saved: ['id' => 'con-5']);
		$this->delegation->method('raiseAdviceDecision')->willThrowException(new RuntimeException('decidesk down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('failing closed: decidesk down'));
		$this->obligations->expects($this->never())->method('place');

		try {
			$this->service(objectService: $store, repository: $this->numberingRepository())->createConsultation($this->request());
			self::fail('A failed decidesk raise must fail the create');
		} catch (RuntimeException $e) {
			self::assertSame('Decision service unavailable: decidesk down', $e->getMessage());
			self::assertSame('decidesk down', $e->getPrevious()?->getMessage());
		}

		self::assertSame([], $store->patches, 'no decisionRef is persisted');
	}//end testCreateFailsClosedWhenDecideskIsUnavailable()

	/**
	 * A mandatory request whose decidesk raise fails still holds the case: its
	 * obligation is placed before the raise, and the create still fails closed.
	 *
	 * @return void
	 */
	public function testAFailedRaiseStillHoldsTheCaseOnAMandatoryRequest(): void {
		$store = $this->store(saved: ['id' => 'con-6']);
		$this->delegation->method('raiseAdviceDecision')->willThrowException(new RuntimeException('decidesk down'));
		$this->obligations->expects($this->once())->method('place')->with($this->callback(
			static fn (array $obligation): bool => $obligation['case'] === 'case-1'
				&& $obligation['kind'] === ObligationService::KIND_ADVICE
				&& $obligation['source'] === 'con-6'
		));

		try {
			$this->service(objectService: $store, repository: $this->numberingRepository())
				->createConsultation($this->request(['mandatory' => true, 'subject' => 'Brandveiligheid']));
			self::fail('A failed decidesk raise must fail the create');
		} catch (RuntimeException $e) {
			self::assertSame('Decision service unavailable: decidesk down', $e->getMessage());
		}
	}//end testAFailedRaiseStillHoldsTheCaseOnAMandatoryRequest()

	/**
	 * A mandatory request places its obligation with the blocks the case type declares, and persists the decision ref.
	 *
	 * @return void
	 */
	public function testMandatoryRequestPlacesItsObligation(): void {
		$store = $this->store(saved: ['id' => 'con-5']);
		$this->delegation->expects($this->once())->method('raiseAdviceDecision')
			->with('consultation', 'con-5', [
				'subjectRegister' => 'dossiq',
				'externalReference' => 'case-1',
				'subjectLabel' => 'ADV-2026-007',
				'question' => 'Is het brandveilig?',
			])
			->willReturn('dec-9');
		$this->obligations->expects($this->once())->method('place')->with($this->callback(
			static fn (array $o): bool => $o['case'] === 'case-1'
				&& $o['source'] === 'con-5'
				&& $o['blocks'] === ['besluit']
				&& $o['dueAt'] === '2026-07-01'
		));

		$created = $this->service(objectService: $store, repository: $this->numberingRepository(blocks: ['besluit']))
			->createConsultation($this->request(extra: ['mandatory' => true]));

		self::assertSame(
			['id' => 'con-5', 'consultationNumber' => 'ADV-2026-007', 'status' => 'open', 'decisionRef' => 'dec-9'],
			$created
		);
		self::assertSame([['con-5', ['decisionRef' => 'dec-9']]], $store->patches);
		self::assertSame('open', $store->savedObject['status']);
	}//end testMandatoryRequestPlacesItsObligation()

	/**
	 * Without declared blocks the obligation is placed without a blocks key.
	 *
	 * @return void
	 */
	public function testMandatoryRequestWithoutDeclaredBlocks(): void {
		$this->delegation->method('raiseAdviceDecision')->willReturn('dec-1');
		$this->obligations->expects($this->once())->method('place')->with($this->callback(
			static fn (array $o): bool => array_key_exists('blocks', $o) === false
		));

		$this->service(objectService: $this->store(saved: ['id' => 'con-5']), repository: $this->numberingRepository())
			->createConsultation($this->request(extra: ['mandatory' => true]));
	}//end testMandatoryRequestWithoutDeclaredBlocks()

	/**
	 * A save that answers an object names the consultation by its uuid; a voluntary request places nothing.
	 *
	 * @return void
	 */
	public function testAnObjectSaveNamesTheConsultationByUuid(): void {
		$entity = new class {
			/**
			 * The stored uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'uuid-7';
			}//end getUuid()
		};
		$this->delegation->expects($this->once())->method('raiseAdviceDecision')
			->with('consultation', 'uuid-7', $this->anything())->willReturn('dec-2');
		$this->obligations->expects($this->never())->method('place');

		$created = $this->service(objectService: $this->store(saved: $entity), repository: $this->numberingRepository())
			->createConsultation($this->request());

		self::assertSame('uuid-7', $created['id']);
	}//end testAnObjectSaveNamesTheConsultationByUuid()

	/**
	 * Data: the required fields and the message each one's absence gives.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function requiredFields(): array {
		return [
			'authority' => ['adviceAuthority', 'adviceAuthority is required'],
			'question' => ['questionFormulation', 'questionFormulation is required'],
		];
	}//end requiredFields()

	/**
	 * A request without a required field is refused before it is numbered or saved.
	 *
	 * @param string $field   The field left empty.
	 * @param string $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('requiredFields')]
	public function testARequiredFieldIsEnforced(string $field, string $message): void {
		$store = $this->store(saved: ['id' => 'con-5']);
		$this->expectExceptionMessage($message);
		try {
			$this->service(objectService: $store, repository: $this->numberingRepository())
				->createConsultation($this->request(extra: [$field => '']));
		} finally {
			self::assertNull($store->savedObject);
		}
	}//end testARequiredFieldIsEnforced()

	/**
	 * A withdrawn request withdraws its obligation; it is never recorded as met.
	 *
	 * @return void
	 */
	public function testAWithdrawalWithdrawsTheObligation(): void {
		$this->obligations->method('idForSource')->with('con-1')->willReturn('obl-1');
		$this->obligations->expects($this->once())->method('withdraw')->with('obl-1', 'The advice request was withdrawn.');
		$this->obligations->expects($this->never())->method('meet');

		$result = $this->service(objectService: $this->store())->updateStatus('con-1', 'withdrawn');

		self::assertSame(['id' => 'con-1', 'status' => 'withdrawn'], $result);
	}//end testAWithdrawalWithdrawsTheObligation()

	/**
	 * Closing stamps closedAt; a status that still blocks leaves the obligation alone.
	 *
	 * @return void
	 */
	public function testClosingStampsAndBlockingStatusSettlesNothing(): void {
		$store = $this->store();
		$this->obligations->method('idForSource')->willReturn('obl-1');
		$this->obligations->expects($this->once())->method('meet')->with('obl-1', 'The advice request reached closed.');
		$service = $this->service(objectService: $store);

		$service->updateStatus('con-1', 'in_handling');
		$service->updateStatus('con-1', 'closed');

		self::assertSame(['status' => 'in_handling'], $store->patches[0][1]);
		self::assertSame('closed', $store->patches[1][1]['status']);
		self::assertArrayHasKey('closedAt', $store->patches[1][1]);
	}//end testClosingStampsAndBlockingStatusSettlesNothing()

	/**
	 * An answer with terms keeps them on the stored advice.
	 *
	 * @return void
	 */
	public function testAnAnswerKeepsItsTerms(): void {
		$store = $this->store();
		$result = $this->service(objectService: $store)->submitResponse(
			'con-1',
			['advice' => 'positief_with_terms', 'terms' => 'Rookmelders plaatsen', 'notes' => 'ok']
		);

		$last = end($store->patches)[1];
		self::assertSame('Rookmelders plaatsen', $last['terms']);
		self::assertSame('positief_with_terms', $last['advice']);
		self::assertSame('advice_given', $last['status']);
		self::assertSame(['id' => 'con-1', 'advice' => 'positief_with_terms', 'status' => 'advice_given'], $result);
	}//end testAnAnswerKeepsItsTerms()

	/**
	 * Deleting goes to the repository; the terms are the ones given.
	 *
	 * @return void
	 */
	public function testDeleteAndTerms(): void {
		$repository = $this->createMock(ConsultationRepository::class);
		$repository->expects($this->once())->method('deleteConsultation')->with('con-1')->willReturn(true);
		$terms = new ConsultationTerms(settingsService: $this->settings);
		$service = new ConsultationService(
			settingsService: $this->settings,
			logger: $this->logger,
			adviceDelegation: $this->delegation,
			records: new ConsultationRecords(
				repository: $repository,
				dependencyGraph: new ConsultationDependencyGraph(repository: $repository),
				obligations: $this->obligations,
			),
			dates: $this->caseDates(),
			terms: $terms,
		);

		self::assertTrue($service->deleteConsultation('con-1'));
		self::assertSame($terms, $service->terms());
	}//end testDeleteAndTerms()
}//end class
