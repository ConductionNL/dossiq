<?php

/**
 * What a document's references decide (drc-006, drc-008, drc-008a).
 *
 * Split out of {@see \OCA\Dossiq\Controller\DrcController}: a delete is
 * refused while objectinformatieobjecten, zaakinformatieobjecten or
 * besluitinformatieobjecten point at the document, or when that could not be
 * checked; a deleted document's gebruiksrechten go with it; and its
 * indicatieGebruiksrecht is set when a gebruiksrecht is created and cleared
 * when the last one is deleted. The searches are {@see DocumentReferences}'s.
 * Failures after the ZGW answer is settled are logged, not raised. Bodies
 * moved unchanged.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\EioDocument;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\DocumentReferences;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Refuses a delete a document's references forbid, and keeps its usage rights in step.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DocumentReferenceRules {
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * The EIO resource name.
	 *
	 * @var string
	 */
	private const EIO_RESOURCE = 'enkelvoudiginformatieobjecten';

	/**
	 * The API and resource of each mapping that holds relations to a document: OIO, ZIO and BIO.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private const DOCUMENT_RELATIONS = [
		['documenten', 'objectinformatieobjecten'],
		['zaken', 'zaakinformatieobjecten'],
		['besluiten', 'besluitinformatieobjecten'],
	];

	/**
	 * The stored objects that point at a document: its relations and its gebruiksrechten.
	 *
	 * @var DocumentReferences
	 */
	private readonly DocumentReferences $references;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service (object store, mappings, logger).
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		private readonly MappedObjectCalls $objects,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		$this->references = new DocumentReferences(logger: $this->logger, objects: $this->objects);
	}//end __construct()

	/**
	 * Refuse deleting a document that ObjectInformatieObjecten still point at, or whose relations could not be checked.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse|null The refusal, or null when the document may be deleted.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deleteRefusal(string $uuid): ?JSONResponse {
		try {
			$relations = $this->findOioRelationsForEio(eioUuid: $uuid);
		} catch (\Throwable $e) {
			// The search did not run, so nobody knows whether relations point here. Refuse.
			return $this->relationCheckNotCompleted(uuid: $uuid, cause: $e->getMessage());
		}

		if (empty($relations) === false) {
			return new JSONResponse(
				[
					'detail' => $this->l10n->t('The document cannot be deleted: there are related ObjectInformatieObjecten.'),
					'invalidParams' => [
						[
							'name' => 'nonFieldErrors',
							'code' => 'pending-relations',
							'reason' => $this->l10n->t('The document cannot be deleted.'),
						],
					],
				],
				Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end deleteRefusal()

	/**
	 * Cascade delete all gebruiksrechten for an EIO (drc-008 VNG).
	 *
	 * @param string $eioUuid The EIO UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function cascadeDelete(string $eioUuid): void {
		$source = $this->gebruiksrechtSource();
		if ($source === null) {
			return;
		}

		[$objectService, $grConfig] = $source;
		$this->deleteGebruiksrechtenOrWarn(objectService: $objectService, grConfig: $grConfig, eioUuid: $eioUuid);
	}//end cascadeDelete()

	/**
	 * Update indicatieGebruiksrecht on an EIO after creating a gebruiksrecht (drc-006 VNG).
	 *
	 * Sets indicatieGebruiksrecht to true on the related informatieobject.
	 *
	 * @param JSONResponse $response The create response containing the gebruiksrecht data
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function markFromCreated(JSONResponse $response): void {
		$data = $response->getData();
		if (is_array($data) === false) {
			return;
		}

		$ioUrl = $data['informatieobject'] ?? '';
		if ($ioUrl === '') {
			return;
		}

		$this->setIndicationGebruiksrecht(ioUrl: $ioUrl, value: true);
	}//end markFromCreated()

	/**
	 * Get gebruiksrecht data before deletion (drc-006 VNG).
	 *
	 * @param string $uuid The gebruiksrecht UUID
	 *
	 * @return array|null Array with informatieobjectUuid, or null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function documentOf(string $uuid): ?array {
		$source = $this->gebruiksrechtSource();
		if ($source === null) {
			return null;
		}

		[$objectService, $mappingConfig] = $source;
		try {
			$obj = $this->objects->find(objectService: $objectService, uuid: $uuid, mapping: $mappingConfig);
			return $this->informatieobjectUuidOf(data: $this->objectToArray(row: $obj));
		} catch (\Throwable $e) {
			// Not found.
		}

		return null;
	}//end documentOf()

	/**
	 * Check if EIO still has gebruiksrechten after deletion (drc-006 VNG).
	 *
	 * If no gebruiksrechten remain, sets indicatieGebruiksrecht to null.
	 *
	 * @param string $eioUuid The EIO UUID
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function clearWhenNoneRemain(string $eioUuid): void {
		$source = $this->gebruiksrechtSource();
		if ($source === null) {
			return;
		}

		[$objectService, $grConfig] = $source;
		$this->clearIndicationWhenNoneRemain(objectService: $objectService, grConfig: $grConfig, eioUuid: $eioUuid);
	}//end clearWhenNoneRemain()

	/**
	 * The answer when the relation check of a document delete could not run (drc-008a).
	 *
	 * The same refusal the rules give, logged with the rule and the document. Nothing is deleted.
	 *
	 * @param string $uuid The document uuid.
	 * @param string $cause Why the check could not run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function relationCheckNotCompleted(string $uuid, string $cause): JSONResponse {
		$refusal = $this->references->relationCheckRefusal(uuid: $uuid, cause: $cause);

		return new JSONResponse(
			data: $this->zgwService->errorAnswers()->validationError(ruleResult: $refusal),
			statusCode: $refusal['status']
		);
	}//end relationCheckNotCompleted()

	/**
	 * Find relations for an EIO by UUID (drc-008a VNG).
	 *
	 * Checks OIO, ZIO, and BIO schemas for references to the given document.
	 *
	 * @param string $eioUuid The EIO UUID
	 *
	 * @return array List of related object IDs linked to this EIO
	 *
	 * @throws \Throwable When a schema cannot be searched.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function findOioRelationsForEio(string $eioUuid): array {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return [];
		}

		return $this->references->relationIds(objectService: $objectService, schemas: $this->relationSchemas(), eioUuid: $eioUuid);
	}//end findOioRelationsForEio()

	/**
	 * The schemas that hold relations to a document: OIO, ZIO and BIO, as far as they are mapped.
	 *
	 * Every mapping is read before any of them is searched.
	 *
	 * @return array<int, array{register: mixed, schema: mixed}> The register and schema of each.
	 */
	private function relationSchemas(): array {
		$schemasToCheck = [];
		foreach (self::DOCUMENT_RELATIONS as [$zgwApi, $resource]) {
			$config = $this->zgwService->loadMappingConfig($zgwApi, $resource);
			if ($config !== null) {
				$schemasToCheck[] = [
					'register' => $config['sourceRegister'],
					'schema' => $config['sourceSchema'],
				];
			}
		}

		return $schemasToCheck;
	}//end relationSchemas()

	/**
	 * Delete the gebruiksrechten that point at a document, logging a failure instead of raising it.
	 *
	 * An unsearchable scope answers this cascade with an empty page and no
	 * error ({@see \OCA\Dossiq\Service\Zgw\ZgwSearchScope}), so the EIO goes
	 * and its gebruiksrechten stay behind pointing at a document that no longer
	 * exists. Name it.
	 *
	 * @param object $objectService The object service.
	 * @param array  $grConfig      The gebruiksrechten mapping.
	 * @param string $eioUuid       The EIO UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function deleteGebruiksrechtenOrWarn(object $objectService, array $grConfig, string $eioUuid): void {
		try {
			if ($this->references->deleteUsageRightsOf(objectService: $objectService, grConfig: $grConfig, eioUuid: $eioUuid) === false) {
				$this->logger->error(
					'drc-008: gebruiksrechten mapping has no searchable register/schema, so the '
					. 'gebruiksrechten of ' . $eioUuid . ' are being left behind as orphans'
				);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'drc-008: Failed to cascade delete gebruiksrechten for EIO ' . $eioUuid . ': ' . $e->getMessage()
			);
		}//end try
	}//end deleteGebruiksrechtenOrWarn()

	/**
	 * The object service and the gebruiksrechten mapping.
	 *
	 * @return array{0: object, 1: array}|null Null when either is unavailable.
	 */
	private function gebruiksrechtSource(): array|null {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return null;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, 'gebruiksrechten');
		if ($mappingConfig === null) {
			return null;
		}

		return [$objectService, $mappingConfig];
	}//end gebruiksrechtSource()

	/**
	 * The informatieobject uuid a gebruiksrecht refers to.
	 *
	 * @param array $data The gebruiksrecht.
	 *
	 * @return array|null Array with informatieobjectUuid, or null when it names none.
	 */
	private function informatieobjectUuidOf(array $data): array|null {
		$ioRef = $data['document'] ?? ($data['informatieobject'] ?? '');
		$uuidPattern = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';
		if (preg_match($uuidPattern, (string)$ioRef, $grMatches) === 1) {
			return ['informatieobjectUuid' => $grMatches[1]];
		}

		return null;
	}//end informatieobjectUuidOf()

	/**
	 * Clear indicatieGebruiksrecht when no gebruiksrechten remain, logging a failed count instead of raising it.
	 *
	 * 🔴 A ZERO THIS CODE CANNOT TRUST MUST NOT CLEAR A USAGE RIGHT. `total: 0`
	 * is also what a gebruiksrechten mapping whose register or schema
	 * OpenRegister cannot resolve answers, with no error at all
	 * ({@see \OCA\Dossiq\Service\Zgw\ZgwSearchScope}). Clearing
	 * indicatieGebruiksrecht on that zero states "this document carries no usage
	 * restrictions" about a document whose gebruiksrechten were never counted,
	 * so such a mapping is not counted and the indication is left as it is.
	 *
	 * @param object $objectService The object service.
	 * @param array  $grConfig      The gebruiksrechten mapping.
	 * @param string $eioUuid       The EIO UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function clearIndicationWhenNoneRemain(object $objectService, array $grConfig, string $eioUuid): void {
		try {
			$total = $this->references->countUsageRightsOf(objectService: $objectService, grConfig: $grConfig, eioUuid: $eioUuid);
			if ($total === null) {
				$this->logger->warning(
					'drc-006: gebruiksrechten mapping has no searchable register/schema, '
					. 'leaving indicatieGebruiksrecht as it is for ' . $eioUuid
				);
				return;
			}

			if ($total === 0) {
				// No more gebruiksrechten — clear indicatieGebruiksrecht.
				$this->clearIndicationGebruiksrecht(objectService: $objectService, eioUuid: $eioUuid);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'drc-006: Failed to check remaining gebruiksrechten: ' . $e->getMessage()
			);
		}//end try
	}//end clearIndicationWhenNoneRemain()

	/**
	 * Clear indicatieGebruiksrecht on a document, logging a failure instead of raising it.
	 *
	 * @param object $objectService The object service.
	 * @param string $eioUuid The EIO UUID.
	 *
	 * @return void
	 */
	private function clearIndicationGebruiksrecht(object $objectService, string $eioUuid): void {
		$eioConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($eioConfig !== null) {
			try {
				$this->writeUsageRightsIndication(
					document: new EioDocument(objectService: $objectService, mappingConfig: $eioConfig, uuid: $eioUuid),
					value: null
				);
			} catch (\Throwable $e) {
				$this->logger->warning(
					'drc-006: Failed to clear indicatieGebruiksrecht: ' . $e->getMessage()
				);
			}//end try
		}//end if
	}//end clearIndicationGebruiksrecht()

	/**
	 * Write usageRightsIndication on a document and save it.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 * @param bool|null   $value    The value to set (true or null).
	 *
	 * @return void
	 *
	 * @throws \Throwable When finding or saving the document fails.
	 */
	private function writeUsageRightsIndication(EioDocument $document, ?bool $value): void {
		$eioObj = $this->objects->find(objectService: $document->objectService, uuid: $document->uuid, mapping: $document->mappingConfig);
		$eioData = $this->objectToArray(row: $eioObj);

		$eioData['usageRightsIndication'] = $value;

		unset($eioData['@self'], $eioData['id'], $eioData['organisation']);
		$this->objects->save(objectService: $document->objectService, data: $eioData, mapping: $document->mappingConfig, uuid: $document->uuid);
	}//end writeUsageRightsIndication()

	/**
	 * Set indicatieGebruiksrecht on an EIO (drc-006 VNG).
	 *
	 * @param string $ioUrl The informatieobject URL
	 * @param bool|null $value The value to set (true or null)
	 *
	 * @return void
	 */
	private function setIndicationGebruiksrecht(string $ioUrl, ?bool $value): void {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return;
		}

		$uuidPattern = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';
		if (preg_match($uuidPattern, $ioUrl, $ioMatches) !== 1) {
			return;
		}

		$eioConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($eioConfig === null) {
			return;
		}

		$this->setUsageRightsIndicationOrWarn(
			document: new EioDocument(objectService: $objectService, mappingConfig: $eioConfig, uuid: $ioMatches[1]),
			value: $value
		);
	}//end setIndicationGebruiksrecht()

	/**
	 * Write usageRightsIndication on a document, logging a failure instead of raising it.
	 *
	 * @param EioDocument $document The document, its object service and its mapping.
	 * @param bool|null   $value    The value to set (true or null).
	 *
	 * @return void
	 */
	private function setUsageRightsIndicationOrWarn(EioDocument $document, ?bool $value): void {
		try {
			$this->writeUsageRightsIndication(document: $document, value: $value);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'drc-006: Failed to set indicatieGebruiksrecht: ' . $e->getMessage()
			);
		}//end try
	}//end setUsageRightsIndicationOrWarn()
}//end class
