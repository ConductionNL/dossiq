<?php

/**
 * DsoCaseService Unit Tests
 *
 * Tests for the DSO Omgevingsloket case management service, covering
 * deadline computation, procedure type determination, zaak creation,
 * and status transition logic.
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Dso\DsoCaseSteps;
use OCA\Dossiq\Service\CaseType\CaseTypeReferenceResolver;
use OCA\Dossiq\Service\Dso\DsoIntakeCasePayload;
use OCA\Dossiq\Service\Dso\DsoStatusChangeNotifier;
use OCA\Dossiq\Service\Dso\DsoTriageNotice;
use OCA\Dossiq\Service\DsoCaseService;
use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for DsoCaseService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DsoCaseService::class)]
#[CoversClass(\OCA\Dossiq\Service\Dso\DsoCaseSteps::class)]
#[UsesClass(\OCA\Dossiq\Service\Dso\DsoStatusChangeNotifier::class)]
#[UsesClass(\OCA\Dossiq\Service\Dso\DsoIntakeCasePayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\CaseJournal::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\IntakeSourceRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\AssigneeOrAdminGuard::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
#[UsesClass(\OCA\Dossiq\Service\Dso\DsoUnmappedActivities::class)]
class DsoCaseServiceTest extends TestCase {

	/**
	 * The IAppConfig mock.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The ContainerInterface mock.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The IEventDispatcher mock.
	 *
	 * @var IEventDispatcher|MockObject
	 */
	private IEventDispatcher $eventDispatcher;

	/**
	 * The LoggerInterface mock.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var DsoCaseService
	 */
	private DsoCaseService $service;

	/**
	 * Set up the test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// A REAL notifier over the same mocked dispatcher, so an assertion on
		// $this->eventDispatcher still observes the event the service emits.
		$this->service = new DsoCaseService(
			appConfig: $this->appConfig,
			container: $this->container,
			steps: new DsoCaseSteps(
				notifier: new DsoStatusChangeNotifier(eventDispatcher: $this->eventDispatcher),
				intakeCases: new DsoIntakeCasePayload(
					caseTypes: $this->caseTypes(),
					journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class))
				),
				journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class)),
			),
			logger: $this->logger,
			// ADR-084: mock the published CONTRACT. The concrete ObjectService
			// does not load in this app's test environment — that is the whole
			// reason the interface exists.
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
	}//end setUp()

	/**
	 * Test that createZaakFromVergunningaanvraag calls ObjectService::saveObject.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T02
	 */
	public function testCreateZaakFromVergunningaanvraagCallsObjectService(): void {
		// ADR-084: mock the published contract, and return what it promises.
		// find() and saveObject() hand back an ObjectEntityInterface; the
		// service normalises via jsonSerialize(). The old local stub returned
		// raw arrays, which is what the untyped container lookup allowed and
		// what hid the production mismatch fixed alongside this.
		$objectServiceMock = $this->createMock(ObjectServiceInterface::class);

		$request = [
			'id' => 'aanvraag-uuid-1',
			'title' => 'Bouwen van een aanbouw',
			'indieningsdatum' => '2026-03-01',
			'mappedCaseTypes' => ['OMGEVINGSVERGUNNING'],
			'activiteiten' => [
				['name' => 'bouwen', 'regelkwalificatie' => 'reguliere'],
			],
		];

		$requestEntity = $this->createMock(ObjectEntityInterface::class);
		$requestEntity->method('jsonSerialize')->willReturn($request);

		$objectServiceMock
			->expects($this->once())
			->method('find')
			->willReturn($requestEntity);

		$savedCase = ['id' => 'zaak-uuid-1', 'status' => 'submitted'];

		$savedEntity = $this->createMock(ObjectEntityInterface::class);
		$savedEntity->method('jsonSerialize')->willReturn($savedCase);

		$objectServiceMock
			->expects($this->once())
			->method('saveObject')
			->willReturn($savedEntity);

		$this->container
			->method('get')
			->willReturnCallback(
				function (string $id) use ($objectServiceMock) {
					if ($id === 'OCA\OpenRegister\Service\ObjectService') {
						return $objectServiceMock;
					}

					return null;
				}
			);

		$this->appConfig
			->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default = '') {
					$map = [
						'dso_vergunningaanvraag_schema' => 'vergunningaanvraag-schema-id',
						'register' => 'dossiq-register-id',
						'case_schema' => 'case-schema-id',
					];
					return $map[$key] ?? $default;
				}
			);

		$this->logger->expects($this->once())->method('info');

		// Rebuild with this test's double: the service takes the contract in its
		// constructor now, so the container path setUp() configured is dead.
		$service = new DsoCaseService(
			appConfig: $this->appConfig,
			container: $this->container,
			steps: new DsoCaseSteps(
				notifier: new DsoStatusChangeNotifier(eventDispatcher: $this->eventDispatcher),
				intakeCases: new DsoIntakeCasePayload(
					caseTypes: $this->caseTypes(),
					journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class))
				),
				journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class)),
			),
			logger: $this->logger,
			objectService: $objectServiceMock,
		);

		$result = $service->createZaakFromVergunningaanvraag(
			permitApplicationId: 'aanvraag-uuid-1'
		);

		$this->assertSame('zaak-uuid-1', $result['id']);
	}//end testCreateZaakFromVergunningaanvraagCallsObjectService()

	/**
	 * A resolver that answers one case type for any reference.
	 *
	 * @return CaseTypeReferenceResolver
	 */
	private function caseTypes(): CaseTypeReferenceResolver {
		$resolver = $this->createMock(CaseTypeReferenceResolver::class);
		$resolver->method('resolve')->willReturn(['id' => '3562629e-bf38-4ce2-9c42-25dbfac308ca']);
		$resolver->method('idOf')->willReturn('3562629e-bf38-4ce2-9c42-25dbfac308ca');
		$resolver->method('initialStatusOf')->willReturn('c49063df-4484-4bc6-a92f-fe7442b11f9a');
		return $resolver;
	}//end caseTypes()

	/**
	 * A verzoek with an activity no case type answers to tells the triage desk,
	 * naming the case just made, the verzoek and the unmapped activity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 */
	public function testAnUnmappedActivityIsToldToTheTriageDesk(): void {
		$savedEntity = $this->createMock(ObjectEntityInterface::class);
		$savedEntity->method('jsonSerialize')->willReturn(['id' => 'zaak-uuid-9']);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturn([]);
		$objectService->method('saveObject')->willReturn($savedEntity);

		$triage = $this->createMock(DsoTriageNotice::class);
		$triage->expects($this->once())->method('tell')->with('zaak-uuid-9', 'aanvraag-uuid-2', ['kappen']);

		$service = new DsoCaseService(
			appConfig: $this->appConfig,
			container: $this->container,
			steps: new DsoCaseSteps(
				notifier: new DsoStatusChangeNotifier(eventDispatcher: $this->eventDispatcher),
				intakeCases: new DsoIntakeCasePayload(
					caseTypes: $this->caseTypes(),
					journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class))
				),
				journal: new CaseJournal(userSession: $this->createMock(originalClassName: IUserSession::class)),
				triage: $triage,
			),
			logger: $this->logger,
			objectService: $objectService,
		);

		$created = $service->createZaakFromVergunningaanvraag(
			permitApplicationId: 'aanvraag-uuid-2',
			permitApplication: [
				'id' => 'aanvraag-uuid-2',
				'title' => 'Kappen van een boom',
				'mappedCaseTypes' => ['OMGEVINGSVERGUNNING'],
				'mappedActivities' => [
					['activityName' => 'bouwen', 'mapped' => true],
					['activityName' => 'kappen', 'mapped' => false],
				],
			]
		);

		$this->assertSame('zaak-uuid-9', $created['id']);
	}//end testAnUnmappedActivityIsToldToTheTriageDesk()
}//end class
