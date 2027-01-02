<?php

/**
 * Update a document (PUT and PATCH): its lock, its rules, its save and its answer.
 *
 * Split out of {@see \OCA\Dossiq\Controller\DrcController}: an update of an
 * enkelvoudiginformatieobject is refused unless it names the lock the document
 * holds (drc-009), runs the business rules, is saved keeping that lock, stores
 * the inhoud it was sent with, and is announced and answered in its ZGW shape.
 * A failure is answered as a 400 with its message. Bodies moved unchanged.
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

use OCA\Dossiq\Controller\EioUpdateRun;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Runs a PUT or PATCH of a document.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentUpdate {
	use MapsAndStoresDocumentContent;
	use MapsZgwRows;
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * Reads the lock a document holds and refuses an update that does not hold it.
	 *
	 * @var DrcLockCheck
	 */
	private readonly DrcLockCheck $lockCheck;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param ZgwDocumentServiceInterface $documents  Stores and reads the document files.
	 * @param IRequest            $request    The incoming request: its body and its base URL.
	 * @param IL10N               $l10n       The localization service.
	 * @param MappedObjectCalls   $objects    The calls on the object service for an object of a mapped schema.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwDocumentServiceInterface $documents,
		private readonly IRequest $request,
		IL10N $l10n,
		private readonly MappedObjectCalls $objects,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		$this->lockCheck = new DrcLockCheck(l10n: $l10n, objects: $objects);
	}//end __construct()

	/**
	 * Update a document, PUT or PATCH.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 * @param string $uuid     The document UUID.
	 * @param bool   $partial  Whether the update is a PATCH.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function update(string $resource, string $uuid, bool $partial): JSONResponse {
		return $this->handleEioUpdate(run: new EioUpdateRun(resource: $resource, uuid: $uuid, partial: $partial));
	}//end update()

	/**
	 * Handle EIO-specific update with lock checking and inhoud handling.
	 *
	 * @param EioUpdateRun $run The update: resource, uuid and whether it is partial.
	 *
	 * @return JSONResponse
	 */
	private function handleEioUpdate(EioUpdateRun $run): JSONResponse {
		if ($this->openRegister->objectService() === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $run->resource);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, $run->resource);
		}

		$run->mappingConfig = $mappingConfig;

		return $this->updateEioOrRefuse(run: $run);
	}//end handleEioUpdate()

	/**
	 * Update the document, answering any failure as a 400 with its message.
	 *
	 * @param EioUpdateRun $run The update, its mapping loaded.
	 *
	 * @return JSONResponse
	 */
	private function updateEioOrRefuse(EioUpdateRun $run): JSONResponse {
		try {
			return $this->updateEio(run: $run);
		} catch (\Throwable $e) {
			return $this->loggedFailure(logPrefix: 'DRC update error: ', e: $e);
		}
	}//end updateEioOrRefuse()

	/**
	 * Check the lock and the business rules, then save, store and answer the document.
	 *
	 * @param EioUpdateRun $run The update, its mapping loaded.
	 *
	 * @return JSONResponse
	 */
	private function updateEio(EioUpdateRun $run): JSONResponse {
		$run->body = $this->zgwService->requestParts()->body($this->request);

		// Check document lock (drc-009).
		$lockError = $this->lockCheck->updateRefusal(objectService: $this->openRegister->objectService(), run: $run);
		if ($lockError !== null) {
			return $lockError;
		}

		$ruleError = $this->applyUpdateRules(run: $run);
		if ($ruleError !== null) {
			return $ruleError;
		}

		return $this->respondUpdated(run: $run, objectData: $this->saveUpdatedEio(run: $run));
	}//end updateEio()

	/**
	 * Validate the update against the business rules and take their enriched body.
	 *
	 * @param EioUpdateRun $run The update, its body read.
	 *
	 * @return JSONResponse|null The rules' refusal, or null when they accept.
	 */
	private function applyUpdateRules(EioUpdateRun $run): ?JSONResponse {
		$ruleResult = $this->validateUpdate(run: $run);
		if ($ruleResult['valid'] === false) {
			return new JSONResponse(
				data: $this->zgwService->errorAnswers()->validationError($ruleResult),
				statusCode: $ruleResult['status']
			);
		}

		$run->body = $ruleResult['enrichedBody'];

		return null;
	}//end applyUpdateRules()

	/**
	 * What the business rules answer for this update.
	 *
	 * @param EioUpdateRun $run The update, its body read.
	 *
	 * @return array<string, mixed> The rule result.
	 */
	private function validateUpdate(EioUpdateRun $run): array {
		$action = 'update';
		if ($run->partial === true) {
			$action = 'partial_update';
		}

		$check = new ZgwWriteCheck(zgwApi: self::ZGW_API, resource: $run->resource, action: $action, body: $run->body);
		$check->objectService = $this->openRegister->objectService();
		$check->mappingConfig = $run->mappingConfig;

		return $this->zgwService->resources()->rules()->validate(write: $check);
	}//end validateUpdate()

	/**
	 * Save the update keeping the stored lock, then store its inhoud.
	 *
	 * @param EioUpdateRun $run The update, its body accepted.
	 *
	 * @return array The saved document.
	 */
	private function saveUpdatedEio(EioUpdateRun $run): array {
		$objectData = $this->saveEioKeepingItsLock(run: $run);

		$run->objectUuid = $objectData['id'] ?? ($objectData['@self']['id'] ?? $run->uuid);

		return $this->storeUpdatedInhoud(run: $run, objectData: $objectData);
	}//end saveUpdatedEio()

	/**
	 * Store the file content the update sent, if it sent any.
	 *
	 * @param EioUpdateRun $run        The update, its document saved.
	 * @param array        $objectData The saved document.
	 *
	 * @return array The document, with fileSize and fileId when they were stamped.
	 */
	private function storeUpdatedInhoud(EioUpdateRun $run, array $objectData): array {
		$inhoud = $run->body['inhoud'] ?? null;
		if (empty($inhoud) === true || $run->objectUuid === '') {
			return $objectData;
		}

		return $this->storeInhoud(
			objectData: $objectData,
			content: ['objectUuid' => $run->objectUuid, 'inhoud' => $inhoud, 'mappingConfig' => $run->mappingConfig]
		);
	}//end storeUpdatedInhoud()

	/**
	 * Announce the updated document and answer it in its ZGW shape.
	 *
	 * @param EioUpdateRun $run        The update, its document saved.
	 * @param array        $objectData The saved document.
	 *
	 * @return JSONResponse
	 */
	private function respondUpdated(EioUpdateRun $run, array $objectData): JSONResponse {
		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, $run->resource);
		$mapped = $this->mapEioOut(objectData: $objectData, mappingConfig: $run->mappingConfig, baseUrl: $baseUrl);

		$this->zgwService->notifications()->publish(
			self::ZGW_API,
			$run->resource,
			$baseUrl . '/' . $run->objectUuid,
			'update'
		);

		return new JSONResponse(data: $mapped);
	}//end respondUpdated()

	/**
	 * Save an updated document, keeping the lock state the stored one holds, and its status when the body names none.
	 *
	 * The document's `status` is its OpenRegister lifecycle field. A ZGW PUT or
	 * PATCH that leaves `status` out maps it to an empty string, which the
	 * lifecycle refuses ("must be a non-empty string", ZGW drc-007b/c); leaving
	 * it out means "unchanged", so the stored state is written back.
	 *
	 * @param EioUpdateRun $run The update: the document, its mapping and the body.
	 *
	 * @return array The saved document.
	 *
	 * @throws \Throwable When the object cannot be read or saved.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function saveEioKeepingItsLock(EioUpdateRun $run): array {
		$uuid          = $run->uuid;
		$mappingConfig = $run->mappingConfig;
		$englishData   = $this->mapEioBody(body: $run->body, mappingConfig: $mappingConfig);
		$objectService = $this->openRegister->objectService();
		$existingData = $this->objectToArray(
			row: $this->objects->find(objectService: $objectService, uuid: $uuid, mapping: $mappingConfig)
		);

		// Preserve lock state.
		$englishData['locked'] = $existingData['locked'] ?? false;
		$englishData['lockId'] = $existingData['lockId'] ?? '';

		// Preserve the lifecycle state when the body names none.
		if (($englishData['status'] ?? '') === '') {
			unset($englishData['status']);
			if (($existingData['status'] ?? '') !== '') {
				$englishData['status'] = $existingData['status'];
			}
		}

		return $this->objectToArray(
			row: $this->objects->save(objectService: $objectService, data: $englishData, mapping: $mappingConfig, uuid: $uuid)
		);
	}//end saveEioKeepingItsLock()
}//end class
