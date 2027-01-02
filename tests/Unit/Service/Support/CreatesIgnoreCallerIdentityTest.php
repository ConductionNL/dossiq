<?php

/**
 * Every create built from caller fields drops the fields that name a stored object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\AppointmentService;
use OCA\Dossiq\Tests\Unit\Service\AppointmentBackend\AppointmentProviderDouble;
use OCA\Dossiq\Service\BezwaarDecisionDelegationService;
use OCA\Dossiq\Service\Objection\DecisionService;
use OCA\Dossiq\Service\Objection\DecisionValidator;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\SubCase\SubCaseDeriver;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\GuardedMove;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCA\Dossiq\Service\Grant\BewijsstukService;
use OCA\Dossiq\Service\Grant\GrantService;
use OCA\Dossiq\Service\Grant\TussenrapportageService;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A store that writes to the object a payload names, as OpenRegister's saveObject() does.
 */
class ObjectNamingStore {

	/**
	 * Stored rows, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * Every payload saved, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Uuids of stored rows a save wrote over.
	 *
	 * @var array<int, string>
	 */
	public array $overwritten = [];

	/**
	 * Save one object: to the uuid given, else to `@self.id` or `id`, else to a new one.
	 *
	 * @param array<string, mixed> $object The payload.
	 * @param mixed                ...$rest Register, schema, uuid and flags, by name.
	 *
	 * @return ObjectEntity The stored object.
	 */
	public function saveObject(array $object, mixed ...$rest): ObjectEntity {
		$rest = LegacyObjectArgs::flatten(args: $rest);
		$this->saved[] = $object;
		$uuid = (string)($rest['uuid'] ?? ($object['@self']['id'] ?? ($object['id'] ?? '')));
		if ($uuid !== '' && isset($this->rows[$uuid]) === true) {
			$this->overwritten[] = $uuid;
		}

		if ($uuid === '') {
			$uuid = 'new-' . count($this->saved);
		}

		$this->rows[$uuid] = $object;
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($object + ['id' => $uuid]);

		return $entity;
	}//end saveObject()

	/**
	 * Find one stored object.
	 *
	 * @param int|string $id      The uuid.
	 * @param mixed      ...$rest Ignored.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	public function find(int|string $id, mixed ...$rest): ?ObjectEntity {
		$rest = LegacyObjectArgs::flatten(args: $rest);
		if (isset($this->rows[(string)$id]) === false) {
			return null;
		}

		$entity = new ObjectEntity();
		$entity->setUuid((string)$id);
		$entity->setObject($this->rows[(string)$id] + ['id' => (string)$id]);

		return $entity;
	}//end find()
}//end class

/**
 * A caller who sends `id`, `uuid` or `@self` on a create gets a new object,
 * and the object those fields name is left as it was.
 *
 */
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredDecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PackageDecisionKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[CoversClass(\OCA\Dossiq\Service\AppointmentService::class)]
#[CoversClass(\OCA\Dossiq\Service\ConsultationService::class)]
#[CoversClass(\OCA\Dossiq\Service\Objection\DecisionService::class)]
#[CoversClass(\OCA\Dossiq\Service\Grant\GrantDecisionService::class)]
#[CoversClass(\OCA\Dossiq\Service\Grant\GrantService::class)]
#[CoversClass(\OCA\Dossiq\Service\Grant\TussenrapportageService::class)]
#[CoversClass(\OCA\Dossiq\Service\Grant\BewijsstukService::class)]
#[CoversClass(\OCA\Dossiq\Service\SubCase\SubCaseDeriver::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligationSettlement::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CallerIdentity::class)]
#[UsesClass(\OCA\Dossiq\Service\SubCase\SubCaseLink::class)]
#[UsesClass(\OCA\Dossiq\Service\SubCase\SubCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\JccBackend::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\IntegriqAppointmentSeam::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationTerms::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationStatusRules::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Objection\DecisionValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\StaatssteunClassifier::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\CofinancieringValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\AppointmentBackend\RestAppointmentBackend::class)]
#[UsesClass(\OCA\Dossiq\Service\ConfiguredSchemaLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\Objection\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\Grant\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\AdviceObligations::class)]
#[UsesClass(\OCA\Dossiq\Service\Numbering\DeclaredNumberFormat::class)]
#[UsesClass(\OCA\Dossiq\Service\Package\DeclaredCaseTypeValue::class)]
#[UsesClass(\OCA\Dossiq\Service\Package\PackageDeclarations::class)]
#[UsesClass(\OCA\Dossiq\Service\Status\DeclaredTransitionTable::class)]
class CreatesIgnoreCallerIdentityTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The fields a forging caller sends, all naming the stored victim.
	 */
	private const FORGED = ['id' => 'victim-1', 'uuid' => 'victim-1', '@self' => ['id' => 'victim-1']];

	/**
	 * The stored object the forged fields name.
	 */
	private const VICTIM = ['title' => 'Somebody else\'s record', 'owner' => 'other-user'];

	/**
	 * The store.
	 *
	 * @var ObjectNamingStore
	 */
	private ObjectNamingStore $store;

	/**
	 * Settings over the store, naming every schema after its key.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Seed the victim.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new ObjectNamingStore();
		$this->store->rows['victim-1'] = self::VICTIM;
		$this->store->rows['decision-1'] = ['effectiveDate' => '2026-10-01'];
		$this->store->rows['parent-1'] = ['title' => 'Parent'];

		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getObjectService')->willReturn($this->store);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, mixed ...$rest): string => match ($key) {
				'register' => '1',
				'appointment_backend' => 'jcc',
				default => str_ends_with($key, '_schema') === true ? '2' : '',
			}
		);
		$this->settings->method('getOpenRegisterClass')->willReturn(null);
	}//end setUp()

	/**
	 * Each create path, as the call it makes with forged caller fields.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function createPaths(): array {
		return [
			'appointment' => ['appointment'],
			'consultation' => ['consultation'],
			'bezwaar decision draft' => ['decision'],
			'subsidy decision draft' => ['beschikking'],
			'subsidy application' => ['aanvraag'],
			'interim report' => ['tussenrapportage'],
			'evidence' => ['bewijsstuk'],
			'sub-case' => ['subCase'],
		];
	}//end createPaths()

	/**
	 * A forged id on create opens a new object and leaves the named one as it was.
	 *
	 * @param string $path The create path.
	 *
	 * @return void
	 */
	#[DataProvider('createPaths')]
	public function testAForgedIdOnCreateDoesNotTouchTheNamedObject(string $path): void {
		$this->create(path: $path);

		$this->assertNotContains('victim-1', $this->store->overwritten, 'the create wrote over the object the caller named');
		$this->assertSame(self::VICTIM, $this->store->rows['victim-1']);
		$this->assertNotSame([], $this->store->saved, 'the create must still be written');
		foreach (array_keys(self::FORGED) as $key) {
			$this->assertArrayNotHasKey($key, $this->store->saved[0]);
		}
	}//end testAForgedIdOnCreateDoesNotTouchTheNamedObject()

	/**
	 * Run one create path with the forged fields in its caller data.
	 *
	 * @param string $path The create path.
	 *
	 * @return void
	 */
	private function create(string $path): void {
		$logger = new NullLogger();
		$users  = $this->createMock(IUserSession::class);
		match ($path) {
			'appointment' => $this->appointments()->bookAppointment(caseId: 'case-1', data: self::FORGED + ['start' => '2026-11-10T10:00:00+01:00']),
			'consultation' => $this->consultations()->createConsultation(data: self::FORGED + ['parentCase' => 'case-1', 'adviceAuthority' => 'milieu', 'questionFormulation' => 'Q']),
			'decision' => (new DecisionService($this->settings, $users, $this->createMock(GuardedMove::class), $logger, $this->createMock(BezwaarDecisionDelegationService::class), new DecisionValidator(), new \OCA\Dossiq\Service\Objection\DecisionStatusMoves(lifecycle: \OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle::make())))
				->draft(objectionId: 'objection-1', payload: self::FORGED + ['dispositionType' => 'dismissed', 'reasoning' => 'R', 'legalBasis' => 'Awb 7:11']),
			'beschikking' => (new GrantDecisionService(
				settingsService: $this->settings,
				subsidyService: new GrantService(settingsService: $this->settings, logger: $logger),
				userSession: $users,
				logger: $logger,
				moves: new \OCA\Dossiq\Service\Grant\DecisionStatusMoves(lifecycle: \OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle::make())
			))->createDraft(requestId: 'request-1', payload: self::FORGED + ['grantedAmount' => 1000], sequence: 1),
			'aanvraag' => (new GrantService(settingsService: $this->settings, logger: $logger))
				->createAanvraag(payload: self::FORGED + ['subsidyScheme' => 'regeling-1']),
			'tussenrapportage' => (new TussenrapportageService($this->settings, $users, $logger))->createExpected('uitvoering-1', self::FORGED),
			'bewijsstuk' => (new BewijsstukService($this->settings, $logger))->create(payload: self::FORGED + ['linkedIn' => 'request', 'evidenceType' => 'budget']),
			'subCase' => (new SubCaseDeriver($this->settings, $logger))->derive(parentCaseUuid: 'parent-1', childData: self::FORGED + ['title' => 'Deelzaak']),
		};
	}//end create()

	/**
	 * The appointment service, with no booking backend configured.
	 *
	 * @return AppointmentService
	 */
	private function appointments(): AppointmentService {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			fn (array $object, mixed ...$rest): ObjectEntity => $this->store->saveObject($object, new ObjectSaveOptions(uuid: $rest[3] ?? null))
		);
		$apps->method('isInstalled')->willReturn(true);
		$client = $this->createMock(IClient::class);
		$client->method('post')->willThrowException(new \Exception('booking backend is offline'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$provider = new AppointmentProviderDouble(clientService: $clients, logger: new NullLogger());
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $class): object|null => (str_ends_with($class, 'Appointment\\RestAppointmentProvider') ? $provider : $objects)
		);

		return new AppointmentService(
			$this->settings,
			$apps,
			$container,
			new NullLogger(),
			$this->createMock(OwningCaseResolver::class),
		);
	}//end appointments()

	/**
	 * The consultation service, over the store.
	 *
	 * @return ConsultationService
	 */
	private function consultations(): ConsultationService {
		return new ConsultationService(
			$this->settings,
			new NullLogger(),
			$this->createMock(AdviceDelegationService::class),
			new ConsultationRecords(
				$this->createMock(ConsultationRepository::class),
				$this->createMock(ConsultationDependencyGraph::class),
				$this->createMock(ObligationService::class),
			),
			$this->caseDates(),
		);
	}//end consultations()
}//end class
