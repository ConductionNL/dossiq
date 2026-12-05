<?php

/**
 * Dossiq ZGW Service
 *
 * Shared service for ZGW-compliant API operations. Provides mapping,
 * authentication, pagination, and OpenRegister integration used by
 * all register-specific ZGW controllers.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-procest/tasks.md#task-1
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCA\Dossiq\Service\Zgw\ZgwAuditTrail;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\Zgw\ZgwErrorAnswers;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwInboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCA\Dossiq\Service\Zgw\ZgwResourceOperations;
use OCA\Dossiq\Service\Zgw\ZgwResourceParts;
use Psr\Log\LoggerInterface;

/**
 * Shared ZGW API service.
 *
 * Contains all shared utility methods extracted from the monolithic ZgwController.
 * Register-specific controllers delegate common operations to this service.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class ZgwService implements ZgwServiceInterface {

	/**
	 * @var array<string, array<string, string>>
	 */
	public const RESOURCE_MAP = [
		'zaken' => [
			'zaken' => 'zaak',
			'statussen' => 'status',
			'resultaten' => 'result',
			'rollen' => 'role',
			'zaakeigenschappen' => 'zaakeigenschap',
			'zaakinformatieobjecten' => 'zaakinformatieobject',
			'zaakobjecten' => 'zaakobject',
			'klantcontacten' => 'klantcontact',
		],
		'catalogi' => [
			'catalogussen' => 'catalogus',
			'zaaktypen' => 'caseType',
			'statustypen' => 'statustype',
			'resultaattypen' => 'resultaattype',
			'roltypen' => 'roltype',
			'eigenschappen' => 'eigenschap',
			'informatieobjecttypen' => 'informatieobjecttype',
			'besluittypen' => 'besluittype',
			'zaaktype-informatieobjecttypen' => 'zaaktypeinformatieobjecttype',
		],
		'besluiten' => [
			'besluiten' => 'decision',
			'besluittypen' => 'besluittype',
			'besluitinformatieobjecten' => 'besluitinformatieobject',
		],
		'autorisaties' => [
			'applicaties' => 'applicatie',
		],
		'documenten' => [
			'enkelvoudiginformatieobjecten' => 'enkelvoudiginformatieobject',
			'objectinformatieobjecten' => 'objectinformatieobject',
			'gebruiksrechten' => 'gebruiksrechten',
			'verzendingen' => 'verzending',
		],
		'notificaties' => [
			'kanaal' => 'kanaal',
			'abonnement' => 'abonnement',
		],
	];

	/**
	 * The OpenRegister MappingService (loaded dynamically).
	 *
	 * @var object|null
	 */
	private $mappingService = null;

	/**
	 * The OpenRegister ObjectService (loaded dynamically).
	 *
	 * @var object|null
	 */
	private $objectService = null;

	/**
	 * The audit trail reader, built on first use.
	 *
	 * @var ZgwAuditTrail|null
	 */
	private ?ZgwAuditTrail $auditTrail = null;

	/**
	 * The caller's credential check and scope reader, built on first use.
	 *
	 * @var ZgwCallerAuth|null
	 */
	private ?ZgwCallerAuth $callerAuth = null;

	/**
	 * The field mapper, built on first use.
	 *
	 * @var ZgwFieldMapping|null
	 */
	private ?ZgwFieldMapping $fieldMapping = null;

	/**
	 * The list, show, create, update and delete of a resource (built on first use).
	 *
	 * @var ZgwResourceOperations|null
	 */
	private ?ZgwResourceOperations $resources = null;

	/**
	 * The body, path uuid and base url of the request, read once (built on first use).
	 *
	 * @var ZgwRequestParts|null
	 */
	private ?ZgwRequestParts $requestParts = null;

	/**
	 * The error answers of the ZGW API (built on first use).
	 *
	 * @var ZgwErrorAnswers|null
	 */
	private ?ZgwErrorAnswers $errorAnswers = null;

	/**
	 * The notifications of ZGW writes; null until first used.
	 *
	 * @var ZgwNotifications|null
	 */
	private ?ZgwNotifications $notifications = null;

	/**
	 * The OpenRegister ConsumerMapper (loaded dynamically).
	 *
	 * @var object|null
	 */
	private $consumerMapper = null;

	/**
	 * Where a new besluit goes when decidiq carries it (REQ-BRC-022); null without it.
	 *
	 * @var DecidiqDecisionStore|null
	 */
	private ?DecidiqDecisionStore $besluitStore = null;

	/**
	 * The besluiten decidiq holds, read before the local schema (REQ-BRC-023); null without them.
	 *
	 * @var DecidiqBesluitRecords|null
	 */
	private ?DecidiqBesluitRecords $besluitRecords = null;

	/**
	 * Constructor.
	 *
	 * @param ZgwMappingService $zgwMappingService The ZGW mapping service
	 * @param ZgwPaginationHelper $paginationHelper The pagination helper
	 * @param ZgwDocumentService $documentService The document storage service
	 * @param NotificatieService $notificationService The notification service
	 * @param ZgwBusinessRulesService $businessRulesService The business rules service
	 * @param ApiCredentialResolver $credentials Resolves a JWT, API key or certificate to a consumer
	 * @param LoggerInterface $logger The logger
	 * @param CommunicationChannel|null $channels Maps a zaak's communicatiekanaal onto a channel slug (decision 171)
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwMappingService $zgwMappingService,
		private readonly ZgwPaginationHelper $paginationHelper,
		private readonly ZgwDocumentService $documentService,
		private readonly NotificatieService $notificationService,
		private readonly ZgwBusinessRulesService $businessRulesService,
		private readonly ApiCredentialResolver $credentials,
		private readonly LoggerInterface $logger,
		private readonly ?CommunicationChannel $channels = null,
	) {
		$container = \OC::$server;

		try {
			$this->mappingService = $container->get(
				'OCA\OpenRegister\Service\MappingService'
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwService: MappingService not available',
				['exception' => $e->getMessage()]
			);
		}

		try {
			$this->objectService = $container->get(
				'OCA\OpenRegister\Service\ObjectService'
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwService: ObjectService not available',
				['exception' => $e->getMessage()]
			);
		}

		try {
			$this->besluitStore   = $container->get(DecidiqDecisionStore::class);
			$this->besluitRecords = $container->get(DecidiqBesluitRecords::class);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwService: the decidiq besluit store is not available',
				['exception' => $e->getMessage()]
			);
		}

		try {
			$this->consumerMapper = $container->get(
				'OCA\OpenRegister\Db\ConsumerMapper'
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwService: Auth services not available',
				['exception' => $e->getMessage()]
			);
		}
	}//end __construct()

	/**
	 * Get the OpenRegister ObjectService.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getObjectService(): ?object {
		return $this->objectService;
	}//end getObjectService()

	/**
	 * The besluiten decidiq holds, when a besluiten mapping reads decidiq beside its own schema.
	 *
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return DecidiqBesluitRecords|null The records, or null to read the mapped schema alone
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function decidiqBesluiten(array $mappingConfig): ?DecidiqBesluitRecords {
		// `??` and not `=== null`: an instance built without its constructor
		// (the golden tests) has the property uninitialised.
		$records = ($this->besluitRecords ?? null);
		if ($records === null || $records->readsBeside(mappingConfig: $mappingConfig) === false) {
			return null;
		}

		return $records;
	}//end decidiqBesluiten()

	/**
	 * Get the OpenRegister ConsumerMapper.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getConsumerMapper(): ?object {
		return $this->consumerMapper;
	}//end getConsumerMapper()

	/**
	 * Get the ZGW mapping service.
	 *
	 * @return ZgwMappingService
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getZgwMappingService(): ZgwMappingService {
		return $this->zgwMappingService;
	}//end getZgwMappingService()

	/**
	 * Get the document service.
	 *
	 * @return ZgwDocumentService
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getDocumentService(): ZgwDocumentService {
		return $this->documentService;
	}//end getDocumentService()

	/**
	 * Get the business rules service.
	 *
	 * @return ZgwBusinessRulesService
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getBusinessRulesService(): ZgwBusinessRulesService {
		return $this->businessRulesService;
	}//end getBusinessRulesService()

	/**
	 * Get the logger.
	 *
	 * @return LoggerInterface
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function getLogger(): LoggerInterface {
		return $this->logger;
	}//end getLogger()

	/**
	 * The error answers of the ZGW API (validation, unavailable store, missing mapping, store failures), built on first use.
	 *
	 * @return ZgwErrorAnswers
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function errorAnswers(): ZgwErrorAnswers {
		$this->errorAnswers ??= new ZgwErrorAnswers(logger: $this->logger);

		return $this->errorAnswers;
	}//end errorAnswers()

	/**
	 * Load ZGW mapping configuration.
	 *
	 * @param string $zgwApi The ZGW API group
	 * @param string $resource The ZGW resource name
	 *
	 * @return array|null The mapping configuration or null if not found
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function loadMappingConfig(string $zgwApi, string $resource): ?array {
		$resourceKey = self::RESOURCE_MAP[$zgwApi][$resource] ?? null;
		if ($resourceKey === null) {
			return null;
		}

		return $this->zgwMappingService->getMapping(resourceKey: $resourceKey);
	}//end loadMappingConfig()

	/**
	 * Apply outbound mapping (English to Dutch) to an object.
	 *
	 * @param array $objectData The English-language object data
	 * @param object $mapping The outbound mapping entity
	 * @param array $mappingConfig The ZGW mapping configuration
	 * @param string $baseUrl The base URL for ZGW URL references
	 *
	 * @return array The mapped Dutch-language object
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function applyOutboundMapping(
		array $objectData,
		object $mapping,
		array $mappingConfig,
		string $baseUrl,
	): array {
		$outbound = new ZgwOutboundMapping(mapping: $mapping, mappingConfig: $mappingConfig, baseUrl: $baseUrl);

		return $this->fieldMapping()->outbound(objectData: $objectData, outbound: $outbound);
	}//end applyOutboundMapping()

	/**
	 * Apply inbound mapping (Dutch to English) to request data.
	 *
	 * @param array $body The Dutch-language request body
	 * @param object $mapping The inbound mapping entity
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return array The mapped English-language data
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function applyInboundMapping(
		array $body,
		object $mapping,
		array $mappingConfig,
	): array {
		return $this->fieldMapping()->inbound(body: $body, inbound: new ZgwInboundMapping(mapping: $mapping, mappingConfig: $mappingConfig));
	}//end applyInboundMapping()

	/**
	 * The mapper between stored objects and their ZGW shape, built on first use.
	 *
	 * @return ZgwFieldMapping
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function fieldMapping(): ZgwFieldMapping {
		if ($this->fieldMapping === null) {
			$this->fieldMapping = new ZgwFieldMapping(mappingService: $this->mappingService, channels: ($this->channels ?? null));
		}

		return $this->fieldMapping;
	}//end fieldMapping()

	/**
	 * The body, path uuid and base url of the current request, built on first use and shared for the request.
	 *
	 * Callers read the body, replace a resolved field in it and build base urls through this one instance,
	 * so a field `ZtcTypeNameResolver` replaces is the field `handleCreate` reads.
	 *
	 * @return ZgwRequestParts
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function requestParts(): ZgwRequestParts {
		$this->requestParts ??= new ZgwRequestParts();

		return $this->requestParts;
	}//end requestParts()

	/**
	 * The credential check and scope reader of the caller; built on first use.
	 *
	 * @return ZgwCallerAuth
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function callerAuth(): ZgwCallerAuth {
		if ($this->callerAuth === null) {
			$this->callerAuth = new ZgwCallerAuth(
				credentials: $this->credentials,
				consumerMapper: $this->consumerMapper,
				logger: $this->logger
			);
		}

		return $this->callerAuth;
	}//end callerAuth()

	/**
	 * The notifications of ZGW creates, updates and deletes, built on first use.
	 *
	 * @return ZgwNotifications
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function notifications(): ZgwNotifications {
		$this->notifications ??= new ZgwNotifications(
			notificationService: $this->notificationService,
			logger: $this->logger,
			resourceKeys: self::RESOURCE_MAP
		);

		return $this->notifications;
	}//end notifications()

	/**
	 * The list, show, create, update and delete of a ZGW resource, built on first use.
	 *
	 * @return ZgwResourceOperations
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function resources(): ZgwResourceOperations {
		// `??` on the besluit store: an instance built without its constructor (the golden tests) leaves it unset.
		$this->resources ??= new ZgwResourceOperations(
			zgw: $this,
			parts: new ZgwResourceParts(
				zgw: $this,
				pagination: $this->paginationHelper,
				rules: $this->businessRulesService,
				objectService: $this->objectService,
				logger: $this->logger
			),
			objectService: $this->objectService,
			besluitStore: ($this->besluitStore ?? null)
		);

		return $this->resources;
	}//end resources()

	/**
	 * The audit trail of the ZGW objects, answering a list and an entry, built on first use.
	 *
	 * @return ZgwAuditTrail
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function auditTrail(): ZgwAuditTrail {
		if ($this->auditTrail === null) {
			$this->auditTrail = new ZgwAuditTrail(objectService: $this->objectService, logger: $this->logger);
		}

		return $this->auditTrail;
	}//end auditTrail()
}//end class
