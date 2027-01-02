<?php

/**
 * DecisionLifecycleService Unit / Lifecycle Tests.
 *
 * Drives the full beschikking lifecycle (compose -> akkoord -> onderteken ->
 * verzend -> archive) against an in-memory ObjectService fake and the real
 * mock cross-app adapters, asserting state transitions, mandaat rejection,
 * immutability, BezwaarTrigger creation, and a verifiable audit-pakket.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\InvalidTransitionException;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\BerichtenboxService;
use OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDelivery;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDispatch;
use OCA\Dossiq\Service\DecisionDocument\DecisionObjectionTerm;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending;
use OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest;
use OCA\Dossiq\Service\DecisionDocument\ObjectionTermDates;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\People\CoordinatorRequirement;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\DecisionDocument\DecisionAuthority;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Mandate\DecidiqDecisionAuthority;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\DecisionDocument\MockTemplateEngineAdapter;
use OCA\Dossiq\Service\DecisionDocument\OpenRegisterArchivalAdapter;
use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\Term\TermNoticeSender;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Tests\Unit\Fixtures\RegisterDeclaredMoves;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Signing\DocumentSigningRequester;
use OCA\Dossiq\Service\Signing\SigningConclusion;
use OCA\Dossiq\Service\Signing\SigningConclusionRecorder;
use OCA\Filinq\Event\DocumentSigningRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * In-memory ObjectService fake.
 *
 * Mirrors the subset of the OpenRegister ObjectService API the beschikking
 * pipeline relies on: find (named id/register/schema), searchObjectsBySlug
 * (positional), and saveObject (positional, assigns ids and persists).
 */
class FakeObjectService {

	/**
	 * Stored objects keyed by schema then id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $store = [];

	/**
	 * Auto-increment id counter.
	 *
	 * @var integer
	 */
	private int $seq = 0;

	/**
	 * Find a single object by id.
	 *
	 * @param string $id The object id.
	 * @param string $register The register id (named).
	 * @param string $schema The schema id (named).
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
		$register = $options?->register ?? '';
		$schema = $options?->schema ?? '';
		return ($this->store[$schema][$id] ?? null);
	}//end find()

	/**
	 * Search objects by simple equality filters (real searchObjectsBySlug()).
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $filters Equality filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
		$rows = array_values($this->store[$schema] ?? []);

		return array_values(
			array_filter(
				$rows,
				static function (array $row) use ($filters): bool {
					foreach ($filters as $key => $value) {
						// `_limit`, `_page` and friends are query parameters on the
						// real service, not object fields.
						if (str_starts_with((string)$key, '_') === true) {
							continue;
						}

						if (($row[$key] ?? null) !== $value) {
							return false;
						}
					}

					return true;
				},
			)
		);
	}//end searchObjectsBySlug()

	/**
	 * Persist an object, assigning an id when absent.
	 *
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 * @param array<string, mixed> $object The object payload.
	 *
	 * @return array<string, mixed>
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$register = $options->target->register;
		$schema = $options->target->schema;
		if (empty($object['id']) === true) {
			$this->seq++;
			$object['id'] = $schema . '-' . $this->seq;
		}

		if (isset($this->store[$schema][$object['id']]) === true) {
			$this->refuseWhatTheDeclarationFreezes(schema: $schema, stored: $this->store[$schema][$object['id']], incoming: $object);
		}

		$this->store[$schema][$object['id']] = $object;

		return $object;
	}//end saveObject()

	/**
	 * Refuse an update the shipped schema declares frozen, as OpenRegister does.
	 *
	 * A field the stored state lists `readOnly` stops the save with the
	 * `state-field-read-only` hook; an `immutable` field that holds a value
	 * refuses a different one with a write-rule refusal.
	 *
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $stored   The row as stored.
	 * @param array<string, mixed> $incoming The row as it would be saved.
	 *
	 * @return void
	 */
	private function refuseWhatTheDeclarationFreezes(string $schema, array $stored, array $incoming): void {
		$declared = ShippedRegisterSchema::schema($schema);
		$lifecycle = ($declared['configuration']['x-openregister-lifecycle'] ?? ($declared['x-openregister-lifecycle'] ?? []));
		$state = (string)($stored[(string)($lifecycle['field'] ?? '')] ?? '');
		foreach (($lifecycle['states'][$state]['fields']['readOnly'] ?? []) as $rule) {
			foreach ($rule['fields'] as $field) {
				if (array_key_exists($field, $incoming) === true && ($stored[$field] ?? null) !== $incoming[$field]) {
					throw new HookStoppedException((string)$rule['message'], ['code' => 'state-field-read-only', 'field' => $field, 'state' => $state]);
				}
			}
		}

		foreach (($declared['properties'] ?? []) as $field => $property) {
			if (($property['immutable'] ?? false) === true && in_array(($stored[$field] ?? null), [null, ''], true) === false
				&& array_key_exists($field, $incoming) === true && $incoming[$field] !== $stored[$field]
			) {
				throw new WriteRuleRefusedException('Cannot change immutable property: ' . $field, [['property' => $field, 'rule' => 'immutable', 'message' => 'immutable']]);
			}
		}
	}//end refuseWhatTheDeclarationFreezes()
}//end class

/**
 * Unit tests for DecisionLifecycleService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionLifecycleService::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDelivery::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\RequesterNoticeSender::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\CaseNoticeLog::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\PortalInboxChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder::class)]
#[UsesClass(\OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\ObjectionTermDates::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\MandaatVerifier::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\DecidiqMandates::class)]
#[UsesClass(\OCA\Dossiq\Service\Mandate\DecidiqDecisionAuthority::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\Signing\DocumentSigningRequester::class)]
#[UsesClass(\OCA\Dossiq\Service\Signing\SigningConclusionRecorder::class)]
#[UsesClass(\OCA\Dossiq\Service\Signing\SigningConclusion::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\MockTemplateEngineAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\OpenRegisterArchivalAdapter::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionMoves::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\CaseContactDirectory::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRecorder::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\SuccessorRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDispatch::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionObjectionTerm::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\EmailNoticeChannel::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\DeclaredLifecycleMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\FrozenDecisionRefusal::class)]
class DecisionLifecycleServiceTest extends TestCase {

	/**
	 * The in-memory object store.
	 *
	 * @var FakeObjectService
	 */
	private FakeObjectService $objects;

	/**
	 * The mocked timeline seam, and what it was handed.
	 *
	 * @var CaseTimeline|MockObject
	 */
	private CaseTimeline $timeline;

	/**
	 * Every payload the seam was handed.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $entries = [];

	/**
	 * The service under test.
	 *
	 * @var DecisionLifecycleService
	 */
	private DecisionLifecycleService $service;

	/**
	 * The template renderer the service uses; a test can make it know no template.
	 *
	 * @var MockTemplateEngineAdapter
	 */
	private MockTemplateEngineAdapter $templates;

	/**
	 * The signing requests filinq took, in order.
	 *
	 * @var list<DocumentSigningRequestedEvent>
	 */
	private array $signingRequests = [];

	/**
	 * Whether filinq takes a signing request (false: filinq absent or refusing).
	 *
	 * @var bool
	 */
	private bool $filinqTakesRequests = true;

	/**
	 * Records filinq's conclusion, over the same repository and state machine.
	 *
	 * @var SigningConclusionRecorder
	 */
	private SigningConclusionRecorder $recorder;

	/**
	 * The settings double the graph reads its keys from.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The repository over the in-memory store.
	 *
	 * @var DecisionDocumentRepository
	 */
	private DecisionDocumentRepository $repository;

	/**
	 * The remedy the case's decisions carry, driven per test.
	 *
	 * A double answers '' and 0 unless told otherwise, which is exactly a case
	 * type that declares no remedy, so every test written before the
	 * declaration existed keeps its six weeks.
	 *
	 * @var CaseRemedy&\PHPUnit\Framework\MockObject\MockObject
	 */
	private CaseRemedy $remedy;

	/**
	 * What digital post answers, driven per test. A tracked message by default.
	 *
	 * @var array<string, mixed>
	 */
	private array $postAnswer = [];

	/**
	 * Every digital-post send, as handed to the transport.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $posted = [];

	/**
	 * Set up fixtures with a wired-up service graph.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->entries = [];
		$this->timeline = $this->createMock(CaseTimeline::class);
		$this->timeline->method('record')->willReturnCallback(
			function (
				string $caseId,
				string $kind,
				string $message,
					array $options = [],
			): string {
					$fields         = $options['fields'] ?? [];
					$visibility     = $options['visibility'] ?? 'internal';
					$relatedCaseIds = $options['relatedCaseIds'] ?? [];
				$this->entries[] = compact('caseId', 'kind', 'message', 'fields', 'visibility');

				return 'entry-' . count($this->entries);
			}
		);

		$this->objects = new FakeObjectService();
		$this->remedy = $this->createMock(CaseRemedy::class);

		$settings = $this->createMock(SettingsService::class);
		$this->settings = $settings;
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key): string {
				return match ($key) {
					'register' => 'dossiq',
					'beschikking_schema' => 'beschikking',
					'state_machine_log_schema' => 'stateMachineLog',
					'mandaat_regeling_schema' => 'mandaatRegeling',
					default => '',
				};
			},
		);

		$logger = $this->createMock(LoggerInterface::class);
		$stateMachine = new DecisionMoves(
			settingsService: $settings,
			logger: $logger,
			moves: new RegisterDeclaredMoves(
				slug: 'beschikking',
				statusOf: fn (string $id): ?string => ($this->objects->store['beschikking'][$id]['currentStatus'] ?? null),
			),
		);

		// The real sender over a digital-post double: the transport is the
		// one thing a unit test may not call, and what it answers is exactly
		// what verzend() must act on.
		$this->posted = [];
		$this->postAnswer = ['externalMessageId' => 'mijnoverheid-msg-1', 'sentAt' => '2026-10-10T09:00:00+02:00'];
		$post = $this->createMock(BerichtenboxService::class);
		$post->method('sendMessage')->willReturnCallback(
			function (array $letter): array {
				$this->posted[] = array_intersect_key($letter, array_flip(['caseId', 'bsn', 'subject', 'body', 'typeCode', 'category']));

				return $this->postAnswer;
			}
		);
		$cases = $this->createMock(CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(['id' => 'zaak-2026-wmo-1', 'identifier' => 'ZAAK-2026-1']);
		$delivery = new DecisionDocumentDelivery(
			sender: new RequesterNoticeSender(email: $this->createMock(TermNoticeSender::class), digitalPost: $post),
			cases: $cases,
		);

		// Filinq's side of the signing request: a dispatcher that takes the
		// request event the way filinq's listener does (an id written back,
		// handled), unless a test says filinq is not there.
		$this->signingRequests = [];
		$this->filinqTakesRequests = true;
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				if ($event instanceof DocumentSigningRequestedEvent === false || $this->filinqTakesRequests === false) {
					return;
				}

				$this->signingRequests[] = $event;
				$event->setSigningRequestId('sr-' . count($this->signingRequests));
				$event->setHandled(true);
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === DocumentSigningRequester::LEVEL_KEY ? 'QES' : $default
		);

		$this->repository = new DecisionDocumentRepository(settingsService: $settings, logger: $logger);
		$steps = new DecisionDocumentSteps(
			kinds: $this->mandateVerifier(logger: $logger),
			lifecycle: $this->lifecycle(logger: $logger),
			moves: $stateMachine
		);
		$this->service = new DecisionLifecycleService(
			$stateMachine,
			new DecisionDocumentSending(
				repository: $this->repository,
				dispatch: new DecisionDocumentDispatch(delivery: $delivery, timeline: $this->timeline),
				objectionTerm: new DecisionObjectionTerm(
					termDates: new ObjectionTermDates(),
					remedy: $this->remedy,
				),
				steps: $steps,
			),
			new DecisionSignatureRequest(
				stateMachine: $stateMachine,
				repository: $this->repository,
				coordinator: $this->createMock(CoordinatorRequirement::class),
				signingRequester: new DocumentSigningRequester(dispatcher: $dispatcher, appConfig: $appConfig, logger: $logger),
			),
			new DecisionDocumentArchive(
				steps: $steps,
				repository: $this->repository,
				archivalAdapter: new OpenRegisterArchivalAdapter(
					container: $this->createMock(ContainerInterface::class),
					logger: $logger,
				),
				auditPacket: new AuditPacketBuilder(settingsService: $settings, logger: $logger),
			),
			$this->templates = new class extends MockTemplateEngineAdapter {
				/**
				 * Whether this renderer knows no template, as a fresh filinq.
				 *
				 * @var bool
				 */
				public bool $knowsNone = false;

				/**
				 * The effective dates this renderer was asked a version for.
				 *
				 * @var array<int, string>
				 */
				public array $askedDates = [];

				/**
				 * The mock's version, or filinq's refusal of a template it does not hold.
				 *
				 * @param string $templateId    The template.
				 * @param string $effectiveDate The date.
				 *
				 * @return array<string, mixed> The version.
				 */
				public function resolveVersion(string $templateId, string $effectiveDate): array {
					$this->askedDates[] = $effectiveDate;
					if ($this->knowsNone === true) {
						throw new RuntimeException('filinq_template_unknown: ' . $templateId);
					}

					return parent::resolveVersion($templateId, $effectiveDate);
				}
			},
			$this->repository,
			$steps,
			$this->remedy,
			new DocumentSeriesNumberer(
				$this->createMock(CaseStatusStore::class),
				$this->createMock(CaseTypeResolver::class),
				$this->sequencesContainer(),
				$logger,
			),
		);

		$this->recorder = new SigningConclusionRecorder(repository: $this->repository, steps: $steps);
	}//end setUp()

	/**
	 * The real verifier: the case type declares an act per kind of decision.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return MandaatVerifier
	 */
	private function mandateVerifier(LoggerInterface $logger): MandaatVerifier {
		$cases = $this->createMock(CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(['caseType' => 'ct-wmo']);
		$caseTypes = $this->createMock(CaseTypeResolver::class);
		$caseTypes->method('effectiveCaseType')->willReturn(
			['decisionActs' => ['toekenning' => 'wmo-toekennen', 'rejection' => 'wmo-weigeren']]
		);

		return new MandaatVerifier(cases: $cases, caseTypes: $caseTypes, logger: $logger);
	}//end mandateVerifier()

	/**
	 * The real decision-document lifecycle, with decidiq's authority over a fake register:
	 * an afdelingsmanager holds both acts up to 25000 euro, a consulent toekenning up to 5000.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return DecisionDocumentLifecycle
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	private function lifecycle(LoggerInterface $logger): DecisionDocumentLifecycle {
		$register = new class ($this->createMock(ContainerInterface::class), $logger) extends DecidiqMandates {
			/**
			 * @return array{authorised: bool, allocation: string, reason: string}|null
			 */
			public function check(string $actor, string $act, ?int $amountCents=null): ?array {
				$ceilings = [
					'afdelingsmanager' => ['acts' => ['wmo-toekennen', 'wmo-weigeren'], 'cents' => 2500000],
					'consulent'        => ['acts' => ['wmo-toekennen'], 'cents' => 500000],
				];
				foreach ($ceilings as $level => $mandate) {
					if (str_starts_with($actor, $level) === true && in_array($act, $mandate['acts'], true) === true) {
						$within = ($amountCents ?? 0) <= $mandate['cents'];
						return ['authorised' => $within, 'allocation' => 'deleg-' . $level, 'reason' => ($within === true ? '' : 'over-ceiling')];
					}
				}

				return ['authorised' => false, 'allocation' => '', 'reason' => 'no-allocation'];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $id === DecisionAuthority::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($register): object {
				if ($id === DecisionAuthority::class) {
					return new DecidiqDecisionAuthority(mandates: $register);
				}

				throw new RuntimeException('not bound: ' . $id);
			}
		);

		return new DecisionDocumentLifecycle(
			validator: new DecisionDocumentValidator(container: $container),
			numberer: $this->createMock(DocumentSeriesNumberer::class),
			container: $container,
		);
	}//end lifecycle()

	/**
	 * A container answering OpenRegister's SequenceService with an in-memory counter.
	 *
	 * @return ContainerInterface
	 */
	private function sequencesContainer(): ContainerInterface {
		$sequences = new class {
			/**
			 * Next value per scope key.
			 *
			 * @var array<string, int>
			 */
			private array $next = [];

			/**
			 * Reserve the next value for a scope.
			 *
			 * @param int    $registerId The register.
			 * @param int    $schemaId   The schema.
			 * @param string $scopeKey   The scope key.
			 *
			 * @return int The reserved value.
			 */
			public function reserveNext(object $sequence): int {
				$registerId = $sequence->registerId;
				$schemaId = $sequence->schemaId;
				$scopeKey = $sequence->scopeKey;
				$value = ($this->next[$scopeKey] ?? 1);
				$this->next[$scopeKey] = ($value + 1);

				return $value;
			}//end reserveNext()
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($sequences);

		return $container;
	}//end sequencesContainer()

	/**
	 * Compose writes the beschikking's own running number, and the next one takes the next (decision 167).
	 *
	 * @return void
	 */
	public function testComposeWritesTheNextRunningNumber(): void {
		$year = (new \DateTimeImmutable())->format('Y');

		$first = $this->service->compose('zaak-2026-wmo-1', 'tpl-wmo-v1', []);
		$second = $this->service->compose('zaak-2026-wmo-2', 'tpl-wmo-v1', []);

		self::assertSame('B-' . $year . '-000001', $first['reference']);
		self::assertSame('B-' . $year . '-000002', $second['reference']);
		self::assertSame('B-' . $year . '-000001', $this->objects->store['beschikking'][$first['id']]['reference'], 'The number is stored, not only answered.');
		self::assertArrayNotHasKey('supersedes', $first, 'A first beschikking points at nothing.');
	}//end testComposeWritesTheNextRunningNumber()

	/**
	 * A beschikking composed without its motivering or its addressee comes back marked, and one with both comes back unmarked.
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-missing-required-fields-are-marked-and-block-progression
	 *
	 * @return void
	 */
	public function testAFieldTheHandlerMustStillFillIsMarkedRequired(): void {
		$empty = $this->service->compose('zaak-2026-wmo-2', 'tpl-wmo-v1', ['decisionType' => 'toekenning', 'addressee' => ['type' => 'burger']]);

		self::assertTrue(condition: $empty['motivering_required']);
		self::assertTrue(condition: $empty['geadresseerde_required']);

		$filled = $this->service->compose(
			'zaak-2026-wmo-3',
			'tpl-wmo-v1',
			['decisionType' => 'toekenning', 'addressee' => ['type' => 'burger', 'name' => 'M. Jansen'], 'rationale' => 'Toegekend op basis van onderzoek.']
		);

		self::assertArrayNotHasKey(key: 'motivering_required', array: $filled);
		self::assertArrayNotHasKey(key: 'geadresseerde_required', array: $filled);
	}//end testAFieldTheHandlerMustStillFillIsMarkedRequired()

	/**
	 * What compose() and a successor write fits the real `beschikking` schema, pointer included.
	 *
	 * @return void
	 */
	public function testTheNumberedSuccessorFitsTheRealSchema(): void {
		$validator = new \OCA\Dossiq\Tests\Support\RealSchemaValidator();
		$original = $this->composeWmo();
		$this->objects->store['beschikking'][$original['id']]['currentStatus'] = 'sent';
		$successor = $this->service->issueSuccessor($original['id'], 'amendment', ['rationale' => 'Herzien na bezwaar.']);

		$strip = static fn (array $row): array => array_diff_key($row, array_flip(['id', 'motivering_required', 'geadresseerde_required']));
		self::assertSame([], $validator->errors('beschikking', $strip($successor)), 'The successor as composed.');
		self::assertSame([], $validator->errors('beschikking', $strip($this->objects->store['beschikking'][$original['id']]), false), 'The original with its pointer.');
		self::assertSame($successor['id'], $this->objects->store['beschikking'][$original['id']]['supersededBy']);
		self::assertNotSame($original['reference'], $successor['reference'], 'The correction has its own number.');
	}//end testTheNumberedSuccessorFitsTheRealSchema()

	/**
	 * A successor is a new numbered draft pointing back; only the pointer changes on the original.
	 *
	 * @return void
	 */
	public function testACorrectionIsANewNumberedSuccessor(): void {
		$original = $this->composeWmo();
		$this->objects->store['beschikking'][$original['id']]['currentStatus'] = 'sent';
		$before = $this->objects->store['beschikking'][$original['id']];

		$successor = $this->service->issueSuccessor($original['id'], 'withdrawal');

		self::assertSame('withdrawal', $successor['decisionType']);
		self::assertSame($original['id'], $successor['supersedes']);
		self::assertSame('draft', $successor['currentStatus']);
		self::assertSame($original['addressee'], $successor['addressee'], 'The addressee carries over.');
		$after = $this->objects->store['beschikking'][$original['id']];
		self::assertSame($successor['id'], $after['supersededBy']);
		unset($after['supersededBy']);
		unset($after['id'], $before['id']);
		self::assertSame($before, $after, 'Nothing but the pointer changed on the original.');
	}//end testACorrectionIsANewNumberedSuccessor()

	/**
	 * A correction takes the series' next number, never the original's number with a suffix, and the two point at each other.
	 *
	 * @spec openspec/specs/numbered-document-series/spec.md#scenario-the-correction-takes-the-next-number
	 *
	 * @return void
	 */
	public function testACorrectionTakesTheNextSeriesNumber(): void {
		$year     = (new \DateTimeImmutable())->format('Y');
		$original = $this->composeWmo();
		$this->objects->store['beschikking'][$original['id']]['currentStatus'] = 'sent';

		$successor = $this->service->issueSuccessor($original['id'], 'amendment', ['rationale' => 'Herzien na bezwaar.']);

		self::assertSame('B-' . $year . '-000001', $original['reference']);
		self::assertSame('B-' . $year . '-000002', $successor['reference'], 'The next number of the series.');
		self::assertStringStartsNotWith($original['reference'], $successor['reference'], 'Not the original number with a suffix.');
		self::assertSame($original['id'], $successor['supersedes'], 'The correction points back.');
		self::assertSame($successor['id'], $this->objects->store['beschikking'][$original['id']]['supersededBy'], 'The original points forward.');
	}//end testACorrectionTakesTheNextSeriesNumber()

	/**
	 * A replaced beschikking refuses a second successor and names the one to correct; a draft and an unknown kind are refused.
	 *
	 * @return void
	 */
	public function testSuccessorRefusals(): void {
		$original = $this->composeWmo();
		$draftId = $original['id'];

		$cases = [
			'successor-kind-unknown' => fn () => $this->service->issueSuccessor($draftId, 'toekenning'),
			'successor-of-a-draft' => fn () => $this->service->issueSuccessor($draftId, 'amendment'),
		];
		foreach ($cases as $rule => $attempt) {
			try {
				$attempt();
				self::fail($rule.' must be refused.');
			} catch (RefusedException $refusal) {
				self::assertSame($rule, $refusal->getRule());
				if ($rule === 'successor-of-a-draft') {
					self::assertSame(RefusedException::STATUS_REFUSED, $refusal->getStatus(), 'a correction of a draft is a 409');
					self::assertStringContainsString('Change the draft', $refusal->getSentence());
				}
			}
		}

		$this->objects->store['beschikking'][$draftId]['currentStatus'] = 'signed';
		$first = $this->service->issueSuccessor($draftId, 'amendment');
		$count = count($this->objects->store['beschikking']);
		try {
			$this->service->issueSuccessor($draftId, 'amendment');
			self::fail('A second successor must be refused.');
		} catch (RefusedException $refusal) {
			self::assertSame('already-superseded', $refusal->getRule());
			self::assertStringContainsString((string)$first['reference'], $refusal->getSentence());
		}

		self::assertCount($count, $this->objects->store['beschikking'], 'Nothing was composed for the refused attempt.');
	}//end testSuccessorRefusals()

	/**
	 * Compose a beschikking in the ontwerp status with a rendered PDF.
	 *
	 * @param array<string, mixed> $addressee Who the beschikking is addressed to.
	 *
	 * @return array<string, mixed> The composed beschikking (for chaining).
	 */
	private function composeWmo(array $addressee = ['type' => 'burger', 'bsn' => '123456789', 'name' => 'M. Jansen', 'messageBoxConfirmed' => true]): array {
		$decision = $this->service->compose(
			'zaak-2026-wmo-1',
			'tpl-wmo-v1',
			[
				'decisionType' => 'toekenning',
				'addressee' => $addressee,
				'rationale' => 'Toegekend op basis van onderzoek.',
			],
		);

		// The compose path does not set zaaktype/legesbedrag; patch them in
		// (ontwerp status permits edits) so the mandaat lookup can resolve.
		return $this->service->updateFields($decision['id'], ['caseType' => 'wmo-melding', 'feeAmount' => 4000]);
	}//end composeWmo()

	/**
	 * A template the renderer does not hold is a 422 refusal naming it, not a 500.
	 *
	 * A fresh filinq holds no `tpl-default`, which every beschikking that names
	 * no template asks for.
	 *
	 * @return void
	 */
	public function testATemplateTheRendererDoesNotHoldIsRefusedNotCrashed(): void {
		$this->templates->knowsNone = true;

		try {
			$this->service->compose(caseId: 'case-1');
			$this->fail('A template the renderer does not hold must be refused.');
		} catch (RefusedException $refusal) {
			$this->assertSame(expected: 'decision-template-unknown', actual: $refusal->getRule());
			$this->assertSame(expected: 422, actual: $refusal->getStatus());
			$this->assertStringContainsString(needle: '"tpl-default"', haystack: $refusal->getSentence());
		}

		$this->templates->knowsNone = false;
	}//end testATemplateTheRendererDoesNotHoldIsRefusedNotCrashed()

	/**
	 * Composition produces a draft with PDF/A-3 composition metadata. [T05]
	 *
	 * @return void
	 */
	public function testComposeCreatesDraft(): void {
		$decision = $this->composeWmo();

		$this->assertSame('draft', $decision['currentStatus']);
		$this->assertSame('pdf-a3', $decision['compositeContent']['format']);
		$this->assertNotEmpty($decision['compositeContent']['fileId']);
	}//end testComposeCreatesDraft()

	/**
	 * The resolved template version is stored on the beschikking.
	 *
	 * 🔴 IT WAS RESOLVED AND DROPPED. `compose()` called the adapter's
	 * `resolveVersion()` and then used only its `templateId`, so every
	 * beschikking recorded which template made it and never which version of
	 * it. Editing a template after a decision issued left the appeal against
	 * that decision reading text nobody ever sent. This asserts the effect —
	 * the value on the STORED object — and not the adapter's return value,
	 * which was already correct and already going nowhere.
	 *
	 * @return void
	 */
	public function testComposeStoresTheResolvedTemplateVersion(): void {
		$decision = $this->composeWmo();

		$this->assertArrayHasKey('templateVersion', $decision, 'the version must be on the object');
		$this->assertSame('v1', $decision['templateVersion']);

		$stored = $this->service->find($decision['id']);
		$this->assertSame('v1', ($stored['templateVersion'] ?? null), 'and must survive the round trip');
	}//end testComposeStoresTheResolvedTemplateVersion()

	/**
	 * A beschikking composed on a day asks for the template version in force on that day.
	 *
	 * The date is the day of composing, not a fixed one, so a template revised
	 * tomorrow does not change a decision issued today.
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-correct-template-version-is-selected-based-on-known-date
	 *
	 * @return void
	 */
	public function testComposeAsksForTheTemplateVersionInForceOnTheDayOfComposing(): void {
		$this->composeWmo();

		$this->assertSame(
			expected: [(new \DateTimeImmutable())->format('Y-m-d')],
			actual: $this->templates->askedDates
		);
	}//end testComposeAsksForTheTemplateVersionInForceOnTheDayOfComposing()

	/**
	 * A besluit prints the clause its case type declares (REQ-DEC-03).
	 *
	 * The clause is read from the case, not from the template, which is the
	 * whole point: the same template on two case types prints two terms.
	 *
	 * @return void
	 */
	public function testComposePrintsTheClauseTheCaseTypeDeclares(): void {
		$this->remedy->method('clauseFor')->willReturnMap(
			[['zaak-2026-wmo-1', 'U kunt bezwaar maken tegen dit besluit. Doe dat binnen 42 dagen bij het college.']]
		);

		$decision = $this->composeWmo();

		$this->assertSame(
			expected: 'U kunt bezwaar maken tegen dit besluit. Doe dat binnen 42 dagen bij het college.',
			actual: ($this->service->find($decision['id'])['legalRemediesClause'] ?? null),
		);
	}//end testComposePrintsTheClauseTheCaseTypeDeclares()

	/**
	 * Sending the besluit binds the remedy clock on the declared term (REQ-DEC-04).
	 *
	 * @return void
	 */
	public function testSendingBindsTheRemedyTermOnTheDeclaredDays(): void {
		$this->remedy->method('termDaysFor')->willReturn(28);
		$this->remedy->expects($this->once())->method('bindTerm')->with(
			'zaak-2026-wmo-1',
			$this->callback('is_string'),
			$this->isInstanceOf(className: \DateTimeImmutable::class),
		);

		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$sent = $this->service->verzend($id, 'afdelingsmanager-wmo-15');

		// The stored end is the declared 28 days, not the scheduler's six
		// weeks: the printed clause and the stored date come from one read.
		$expected = (new \DateTimeImmutable((string)$sent['announcementDate']))
			->modify('+28 days')->format('Y-m-d');
		$this->assertSame(expected: $expected, actual: $sent['objectionTermEndDate']);
	}//end testSendingBindsTheRemedyTermOnTheDeclaredDays()

	/**
	 * Sending the besluit writes the day it went out on its case (REQ-CAP-001).
	 *
	 * @return void
	 */
	public function testSendingRecordsTheDaySentOnTheCase(): void {
		$this->remedy->expects($this->once())->method('recordSent')->with(
			'zaak-2026-wmo-1',
			$this->callback(static fn (\DateTimeImmutable $sentOn): bool => $sentOn->format('Y-m-d') === (new \DateTimeImmutable())->format('Y-m-d')),
		);

		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$this->service->verzend($id, 'afdelingsmanager-wmo-15');
	}//end testSendingRecordsTheDaySentOnTheCase()

	/**
	 * The full lifecycle reaches gearchiveerd with all evidence recorded. [V01]
	 *
	 * @return void
	 */
	public function testFullLifecycle(): void {
		$decision = $this->composeWmo();
		$id = $decision['id'];

		$afterApproved = $this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->assertSame('approved-mandate', $afterApproved['currentStatus']);
		// decidiq authorised the act the case type declares for a toekenning.
		$this->assertSame('wmo-toekennen', $afterApproved['mandateGranted']['mandateLevel']);
		$this->assertSame('deleg-afdelingsmanager', $afterApproved['mandateGranted']['mandateSchemeId']);

		$afterSign = $this->sign(id: $id);
		$this->assertSame('signed', $afterSign['currentStatus']);
		$this->assertSame('sr-1', $afterSign['signature']['signingRequestId']);
		$this->assertSame('gekwalificeerde-elektronische-handtekening', $afterSign['signature']['kind']);

		$afterSend = $this->service->verzend($id, 'afdelingsmanager-wmo-15');
		$this->assertSame('sent', $afterSend['currentStatus']);
		$this->assertNotEmpty($afterSend['objectionTermEndDate']);

		// The 6-week termijn is stored on the decision [V08]; the clock that
		// archives it is the remedy term, no bezwaarTrigger is written any more
		// (one-term-capability 4.4).
		$this->assertNotEmpty($afterSend['reminderDate']);
		$this->assertSame([], $this->objects->searchObjectsBySlug('dossiq', 'bezwaarTrigger', ['decisionId' => $id]));

		$afterArchive = $this->service->archive($id);
		$this->assertSame('archived', $afterArchive['currentStatus']);
		$this->assertNotEmpty($afterArchive['archive']['archiveId']);
		$this->assertNotEmpty($afterArchive['archive']['destructionDate']);

		// Every transition was logged. [V05 logging]
		$logs = $this->objects->searchObjectsBySlug('dossiq', 'stateMachineLog', ['decisionId' => $id]);
		$this->assertGreaterThanOrEqual(4, count($logs));
	}//end testFullLifecycle()

	/**
	 * A delivered beschikking lands on the case timeline, and it lands public.
	 *
	 * The applicant is holding the letter and the six weeks to object started
	 * the day it went, so this is the one entry the public timeline may not be
	 * missing. The entry carries the channel and the day, and the assertion
	 * says so field by field rather than counting entries: an entry written
	 * internal looks exactly like one written public until someone reads the
	 * flag.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testADeliveredBeschikkingIsOnThePublicTimeline(): void {
		$decision = $this->composeWmo();
		$id = $decision['id'];

		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$this->service->verzend($id, 'afdelingsmanager-wmo-15');

		$delivered = array_values(
			array_filter(
				$this->entries,
				static fn (array $entry): bool => $entry['kind'] === 'beschikking-verzonden'
			)
		);

		$this->assertCount(1, $delivered);
		$this->assertSame('zaak-2026-wmo-1', $delivered[0]['caseId']);
		$this->assertSame('public', $delivered[0]['visibility']);
		$this->assertSame('digital-post', $delivered[0]['fields']['channel']);
		$this->assertNotSame('', $delivered[0]['fields']['sentOn']);
		$this->assertSame($id, $delivered[0]['fields']['beschikkingId']);
		$this->assertSame('toekenning', $delivered[0]['fields']['decisionType']);
	}//end testADeliveredBeschikkingIsOnThePublicTimeline()

	/**
	 * A beschikking no transport took is not marked sent (decision 148).
	 *
	 * 🔴 IT WAS. verzend() asked the routing service for a channel name, which
	 * calls nothing, then set the status to `sent`, started the six weeks to
	 * object and wrote a PUBLIC "Beschikking verzonden" line, for a letter
	 * nobody received. Here the requester has no address anywhere, so nothing
	 * can take it: the decision stays signed, no clock starts, and the line
	 * that says why is internal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	public function testABeschikkingNoTransportTookIsNotMarkedSent(): void {
		// Addressed to a burger with no BSN, on a case with no address.
		$id = $this->composeWmo(['type' => 'burger', 'name' => 'M. Jansen'])['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);

		$refused = null;
		try {
			$this->service->verzend($id, 'afdelingsmanager-wmo-15');
		} catch (RefusedException $e) {
			$refused = $e;
		}

		$this->assertNotNull($refused, 'verzend() must refuse when no transport took the beschikking');
		$this->assertSame('beschikking-no-address', $refused->getRule());
		$this->assertSame('signed', ($this->service->find($id)['currentStatus'] ?? null), 'it stays not-sent');
		$this->assertSame([], $this->objects->searchObjectsBySlug('dossiq', 'bezwaarTrigger', ['decisionId' => $id]), 'no objection clock starts');

		$public = array_filter($this->entries, static fn (array $entry): bool => $entry['visibility'] === 'public');
		$this->assertSame([], array_values($public), 'nothing public says it was sent');

		$internal = array_values(array_filter($this->entries, static fn (array $entry): bool => $entry['kind'] === 'beschikking-verzonden'));
		$this->assertCount(1, $internal);
		$this->assertSame('internal', $internal[0]['visibility']);
		$this->assertSame('Beschikking niet verzonden', $internal[0]['message']);
		$this->assertSame('no-channel', $internal[0]['fields']['reasonCode']);
	}//end testABeschikkingNoTransportTookIsNotMarkedSent()

	/**
	 * A transport that refuses leaves the beschikking signed, with its sentence (decision 148).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	public function testABeschikkingDigitalPostRefusedStaysSigned(): void {
		$this->postAnswer = ['refused' => true, 'code' => 'no-message-box', 'error' => 'This person has no MijnOverheid message box.'];

		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);

		try {
			$this->service->verzend($id, 'afdelingsmanager-wmo-15');
			$this->fail('verzend() must refuse when digital post refused and no other channel exists');
		} catch (RefusedException $e) {
			$this->assertSame('beschikking-not-sent', $e->getRule());
			$this->assertSame('This person has no MijnOverheid message box.', $e->getSentence());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}

		$this->assertCount(1, $this->posted, 'digital post was asked, on the addressee BSN');
		$this->assertSame('123456789', $this->posted[0]['bsn']);
		$this->assertSame('signed', ($this->service->find($id)['currentStatus'] ?? null));
		$this->assertSame('no-message-box', ($this->entries[0]['fields']['reasonCode'] ?? null));
		$this->assertSame('internal', ($this->entries[0]['visibility'] ?? null));
	}//end testABeschikkingDigitalPostRefusedStaysSigned()

	/**
	 * A sent beschikking stores the channel and message id the transport answered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-requester-notice-goes-out-through-a-real-channel-or-is-recorded-as-not-sent-req-wrn-001
	 */
	public function testASentBeschikkingCarriesTheTransportsMessageId(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$sent = $this->service->verzend($id, 'afdelingsmanager-wmo-15');

		$this->assertSame('sent', $sent['currentStatus']);
		$this->assertSame('digital-post', $sent['dispatch']['notificationChannel']);
		$this->assertSame('mijnoverheid-msg-1', $sent['dispatch']['messageId']);
		$this->assertSame('besluit', $this->posted[0]['category']);
		$this->assertSame('beschikking', $this->posted[0]['typeCode']);
		$this->assertStringStartsWith('Besluit over uw zaak', $this->posted[0]['subject']);
		$this->assertStringContainsString('Toegekend op basis van onderzoek.', $this->posted[0]['body']);
	}//end testASentBeschikkingCarriesTheTransportsMessageId()

	/**
	 * Mandaat is rejected when the approver level cannot cover the bedrag. [V03]
	 *
	 * @return void
	 */
	public function testMandaatRejectedWhenOverLimit(): void {
		$decision = $this->composeWmo();
		// Raise the bedrag above the consulent limit while still ontwerp.
		$decision = $this->service->updateFields($decision['id'], ['feeAmount' => 9000]);

		// A consulent may only sign up to 5000: decidiq's answer, through the decision-document core.
		try {
			$this->service->akkoord($decision['id'], 'consulent-wmo-3');
			$this->fail(message: 'An approval over the ceiling passed.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'decision-authority-refused', actual: $e->getRule());
			$this->assertSame(expected: RefusedException::STATUS_FORBIDDEN, actual: $e->getStatus());
			$this->assertStringContainsString('mandate', $e->getSentence());
		}

		$this->assertSame(
			expected: 'draft',
			actual: $this->service->find($decision['id'])['currentStatus'],
			message: 'A refused approval writes nothing.'
		);
	}//end testMandaatRejectedWhenOverLimit()

	/**
	 * Editing a content field once ondertekend is rejected. [V02]
	 *
	 * @return void
	 */
	public function testImmutabilityAfterSigning(): void {
		$decision = $this->composeWmo();
		$id = $decision['id'];

		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('immutable');

		$this->service->updateFields($id, ['rationale' => 'gewijzigd']);
	}//end testImmutabilityAfterSigning()

	/**
	 * Filinq concluding the request signed signs the decision, with filinq's signed document as its file.
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md
	 *
	 * @return void
	 */
	public function testFilinqsSignedRequestSignsTheDecisionWithItsDocument(): void {
		$decision = $this->composeWmo();
		$id = $decision['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->assertNotSame('9001', (string)($decision['compositeContent']['fileId'] ?? ''));

		$signed = $this->sign(id: $id);

		$this->assertSame('signed', $signed['currentStatus']);
		$this->assertSame('concluded', $signed['signing']['state']);
		$this->assertSame('9001', $signed['compositeContent']['fileId']);
		$this->assertArrayHasKey('signature', $signed);
	}//end testFilinqsSignedRequestSignsTheDecisionWithItsDocument()

	/**
	 * An invalid transition (verzend before onderteken) is rejected. [V05]
	 *
	 * @return void
	 */
	public function testInvalidTransitionRejected(): void {
		$decision = $this->composeWmo();

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');

		// Cannot verzend straight from ontwerp.
		$this->service->verzend($decision['id'], 'afdelingsmanager-wmo-15');
	}//end testInvalidTransitionRejected()

	/**
	 * A refused transition names the states the declared lifecycle allows, and the status stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-generation/spec.md#scenario-invalid-state-transition-is-rejected
	 */
	public function testARefusedTransitionNamesTheAllowedNextStates(): void {
		$decision = $this->composeWmo();
		$before   = $this->objects->store['beschikking'][$decision['id']]['currentStatus'];

		try {
			$this->service->verzend($decision['id'], 'afdelingsmanager-wmo-15');
			$this->fail('verzend straight from the draft must be refused');
		} catch (InvalidTransitionException $refusal) {
			$this->assertSame('invalid_transition', $refusal->getMessage());
			$this->assertSame(['approved-mandate', 'approved'], $refusal->allowedNext());
		}

		$this->assertSame($before, $this->objects->store['beschikking'][$decision['id']]['currentStatus']);
	}//end testARefusedTransitionNamesTheAllowedNextStates()

	/**
	 * The audit-pakket is a non-empty, verifiable ZIP. [V04]
	 *
	 * @return void
	 */
	public function testAuditPacketIsZip(): void {
		$decision = $this->composeWmo();
		$id = $decision['id'];

		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);

		$zip = $this->service->exportAuditPacket($id);

		// ZIP local-file-header magic bytes.
		$this->assertSame("PK\x03\x04", substr($zip, 0, 4));
		$this->assertGreaterThan(100, strlen($zip));
	}//end testAuditPacketIsZip()
	/**
	 * Ask for the signature and let filinq conclude it signed.
	 *
	 * @param string $id The beschikking id.
	 *
	 * @return array<string, mixed> The beschikking after the conclusion.
	 */
	private function sign(string $id): array {
		$waiting = $this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');
		$this->assertTrue(
			$this->recorder->record(
				new SigningConclusion(
					decisionId: $id,
					requestId: (string)$waiting['signing']['requestId'],
					status: 'signed',
					signedDocumentRef: '9001',
					signedAt: '2026-10-14T10:00:00+02:00',
				)
			)
		);

		return (array)$this->repository->find(decisionId: $id);
	}//end sign()

	/**
	 * Asking for the signature signs nothing: the decision waits, visibly, on filinq. [T08]
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	public function testAskingForTheSignatureLeavesTheDecisionWaiting(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');

		$waiting = $this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');

		$this->assertSame('approved-mandate', $waiting['currentStatus']);
		$this->assertSame('requested', $waiting['signing']['state']);
		$this->assertSame('sr-1', $waiting['signing']['requestId']);
		$this->assertArrayNotHasKey('signature', $waiting);
		$this->assertCount(1, $this->signingRequests);
		$request = $this->signingRequests[0];
		$this->assertSame('dossiq', $request->getSourceApp());
		$this->assertSame($id, $request->getSubjectId());
		$this->assertSame([['userId' => 'afdelingsmanager-wmo-15']], $request->getSigners());
		$this->assertSame('QES', $request->getSignatureLevel());

		try {
			$this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');
			$this->fail('A second request while one is open must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('signing_in_progress', $e->getMessage());
		}

		$this->assertCount(1, $this->signingRequests);
	}//end testAskingForTheSignatureLeavesTheDecisionWaiting()

	/**
	 * Without filinq taking the request, nothing is signed and nothing is pretended.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-document-is-signed-through-filinq
	 */
	public function testWithoutFilinqTheSignatureIsRefused(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->filinqTakesRequests = false;

		try {
			$this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');
			$this->fail('A request filinq did not take must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('signing_unavailable', $e->getMessage());
		}

		$stored = (array)$this->repository->find(decisionId: $id);
		$this->assertSame('approved-mandate', $stored['currentStatus']);
		$this->assertArrayNotHasKey('signing', $stored);
	}//end testWithoutFilinqTheSignatureIsRefused()

	/**
	 * A request filinq ends unsigned is shown as not concluded, and can be asked again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	public function testARequestThatEndsUnsignedIsShownAsNotConcluded(): void {
		foreach (['expired', 'declined', 'cancelled'] as $status) {
			$this->setUp();
			$id = $this->composeWmo()['id'];
			$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
			$this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');

			$this->assertTrue($this->recorder->record(new SigningConclusion(decisionId: $id, requestId: 'sr-1', status: $status, signedDocumentRef: null, signedAt: null)));

			$stored = (array)$this->repository->find(decisionId: $id);
			$this->assertSame('not-concluded', $stored['signing']['state'], $status);
			$this->assertSame($status, $stored['signing']['outcome'], $status);
			$this->assertSame('approved-mandate', $stored['currentStatus'], $status);
			$this->assertArrayNotHasKey('signature', $stored, $status);

			$again = $this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');
			$this->assertSame('requested', $again['signing']['state'], $status);
			$this->assertSame('sr-2', $again['signing']['requestId'], $status);
		}
	}//end testARequestThatEndsUnsignedIsShownAsNotConcluded()

	/**
	 * A conclusion for a request the decision is not waiting on changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-a-signing-request-that-ends-unsigned-is-shown-as-not-concluded
	 */
	public function testAConclusionForAnotherRequestChangesNothing(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->service->onderteken($id, 'kpn-gekwalificeerde-handtekening', 'afdelingsmanager-wmo-15');

		$this->assertFalse($this->recorder->record(new SigningConclusion(decisionId: $id, requestId: 'sr-other', status: 'signed', signedDocumentRef: '1', signedAt: null)));
		$this->assertFalse($this->recorder->record(new SigningConclusion(decisionId: 'no-such-decision', requestId: 'sr-1', status: 'signed', signedDocumentRef: '1', signedAt: null)));

		$stored = (array)$this->repository->find(decisionId: $id);
		$this->assertSame('requested', $stored['signing']['state']);
		$this->assertSame('approved-mandate', $stored['currentStatus']);
	}//end testAConclusionForAnotherRequestChangesNothing()

	/**
	 * The audit packet says no validation report is available, rather than vouching for one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/libresign-besluit-signing/spec.md#requirement-the-audit-packet-says-when-no-validation-report-is-available
	 */
	public function testTheAuditPacketSaysNoValidationReportIsAvailable(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);

		$path = tempnam(sys_get_temp_dir(), 'audit');
		file_put_contents($path, $this->service->exportAuditPacket($id));
		$zip = new \ZipArchive();
		$this->assertTrue($zip->open($path));
		$report = json_decode((string)$zip->getFromName('validatierapport.json'), true);
		$zip->close();
		unlink($path);

		$this->assertFalse($report['available']);
		$this->assertSame('sr-1', $report['signingRequestId']);
		$this->assertStringContainsString('No validation report is available', $report['reason']);
	}//end testTheAuditPacketSaysNoValidationReportIsAvailable()

	/**
	 * Sending writes the delivered line, the trigger and the transition with
	 * exactly these fields, after the dispatch the transport answered.
	 *
	 * @return void
	 */
	public function testTheSentLineTriggerAndTransitionCarryTheseFields(): void {
		$id = $this->composeWmo()['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$this->entries = [];

		$sent = $this->service->verzend($id, 'afdelingsmanager-wmo-15');

		$this->assertCount(1, $this->entries);
		$this->assertSame(
			[
				'caseId' => 'zaak-2026-wmo-1',
				'kind' => 'beschikking-verzonden',
				'message' => 'Beschikking verzonden',
				'fields' => [
					'channel' => 'digital-post',
					'sentOn' => $sent['announcementDate'],
					'decisionType' => 'toekenning',
					'reference' => (string)($sent['reference'] ?? ''),
					'beschikkingId' => $id,
				],
				'visibility' => 'public',
			],
			$this->entries[0]
		);
		$this->assertSame(['notificationChannel', 'messageId', 'sentAt'], array_keys($sent['dispatch']));
		$this->assertSame([], $this->objects->searchObjectsBySlug('dossiq', 'bezwaarTrigger', ['decisionId' => $id]));

		$transitions = array_column($this->objects->searchObjectsBySlug('dossiq', 'stateMachineLog', ['decisionId' => $id]), 'overgang');
		$last = end($transitions);
		$this->assertSame(['signed', 'sent', 'afdelingsmanager-wmo-15', 'employee', 'manual'], [$last['van'], $last['to'], $last['actor'], $last['actorType'], $last['trigger']]);
	}//end testTheSentLineTriggerAndTransitionCarryTheseFields()

	/**
	 * The not-sent line carries the reason, the channels tried and the reference,
	 * and the no-address refusal its sentence and status.
	 *
	 * @return void
	 */
	public function testTheNotSentLineAndTheNoAddressRefusal(): void {
		$id = $this->composeWmo(['type' => 'burger', 'name' => 'M. Jansen'])['id'];
		$this->service->akkoord($id, 'afdelingsmanager-wmo-15');
		$this->sign(id: $id);
		$this->entries = [];
		$decision = $this->service->find($id);

		try {
			$this->service->verzend($id, 'afdelingsmanager-wmo-15');
			$this->fail('verzend() must refuse');
		} catch (RefusedException $e) {
			$this->assertSame(
				'This case has no address for the requester, so the beschikking was not sent. Add an address, then send it again.',
				$e->getSentence()
			);
			$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $e->getStatus());
		}

		$this->assertCount(1, $this->entries);
		$fields = $this->entries[0]['fields'];
		$this->assertSame(['reasonCode', 'reason', 'channelsTried', 'reference', 'beschikkingId'], array_keys($fields));
		$this->assertSame('no-channel', $fields['reasonCode']);
		$this->assertIsString($fields['reason']);
		$this->assertNotSame('', $fields['reason']);
		$this->assertIsInt($fields['channelsTried']);
		$this->assertSame((string)($decision['reference'] ?? ''), $fields['reference']);
		$this->assertSame($id, $fields['beschikkingId']);
		$this->assertSame('zaak-2026-wmo-1', $this->entries[0]['caseId']);
	}//end testTheNotSentLineAndTheNoAddressRefusal()
	/**
	 * A successor takes the addressee, rationale and decision the handler wrote,
	 * and the refusals carry their sentences and statuses.
	 *
	 * @return void
	 */
	public function testASuccessorTakesTheWrittenFieldsAndTheRefusalsTheirSentences(): void {
		$original = $this->composeWmo();
		try {
			$this->service->issueSuccessor($original['id'], 'toekenning');
			self::fail('An unknown kind must be refused.');
		} catch (RefusedException $refusal) {
			self::assertSame('A correction is either a wijzigingsbeschikking or an intrekkingsbeschikking.', $refusal->getSentence());
			self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $refusal->getStatus());
		}

		try {
			$this->service->issueSuccessor($original['id'], 'amendment');
			self::fail('A draft must be refused.');
		} catch (RefusedException $refusal) {
			self::assertSame('This beschikking has not been signed yet. Change the draft instead of issuing a correction.', $refusal->getSentence());
		}

		$this->objects->store['beschikking'][$original['id']]['currentStatus'] = 'sent';
		$addressee = ['type' => 'burger', 'bsn' => '987654321', 'name' => 'P. de Vries', 'messageBoxConfirmed' => true];
		$successor = $this->service->issueSuccessor(
			$original['id'],
			'amendment',
			['addressee' => $addressee, 'rationale' => 'Herzien na bezwaar.', 'decision' => 'Gedeeltelijk toegekend.'],
			'tpl-wmo-v1'
		);

		self::assertSame('amendment', $successor['decisionType']);
		self::assertSame($original['id'], $successor['supersedes']);
		self::assertSame($addressee, $successor['addressee']);
		self::assertSame('Herzien na bezwaar.', $successor['rationale']);
		self::assertSame(['Gedeeltelijk toegekend.'], $successor['decision']);
		self::assertSame($original['caseId'], $successor['caseId']);
	}//end testASuccessorTakesTheWrittenFieldsAndTheRefusalsTheirSentences()

	/**
	 * A successor is written from the original's template unless the handler
	 * names another, and from the default template when the original names none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testASuccessorIsWrittenFromTheOriginalsTemplate(): void {
		$original = $this->composeWmo();
		$this->objects->store['beschikking'][$original['id']]['currentStatus'] = 'sent';
		$successor = $this->service->issueSuccessor($original['id'], 'amendment');
		self::assertSame(expected: 'tpl-wmo-v1', actual: $successor['templateId'], message: 'The original\'s template.');

		$this->objects->store['beschikking'][$successor['id']]['currentStatus'] = 'sent';
		$named = $this->service->issueSuccessor($successor['id'], 'withdrawal', [], 'tpl-other');
		self::assertSame(expected: 'tpl-other', actual: $named['templateId'], message: 'The template the handler named.');

		$second = $this->composeWmo();
		$this->objects->store['beschikking'][$second['id']]['currentStatus'] = 'sent';
		$this->objects->store['beschikking'][$second['id']]['templateId'] = '  ';
		$fallback = $this->service->issueSuccessor($second['id'], 'withdrawal', ['decision' => ['text' => 'Ingetrokken.']]);
		self::assertSame(expected: 'tpl-default', actual: $fallback['templateId'], message: 'No template on the original: compose chooses.');
		self::assertSame(expected: ['text' => 'Ingetrokken.'], actual: $fallback['decision']);
		self::assertNull(actual: $fallback['rationale'] ?? null, message: 'A rationale the handler did not write is not carried.');
	}//end testASuccessorIsWrittenFromTheOriginalsTemplate()
}//end class
