<?php

/**
 * Dossiq ZTC publish controller
 *
 * The three ZGW Catalogi publish endpoints: a zaaktype, besluittype or
 * informatieobjecttype is published by saving it back with `isDraft: false`.
 * They left ZtcController, which keeps the read and write routes of every
 * Catalogi resource (method-decomposition slice 8i).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Publishes a ZGW Catalogi type.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
class ZtcPublishController extends ZgwController {
	use MapsZgwRows;

	/**
	 * The ZGW API identifier for the Catalogi register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'catalogi';

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Publish a ZTC resource by setting isDraft to false.
	 *
	 * Requires the catalogi write scope. A zaaktype passes the CT-02b publish
	 * guard first (REQ-ZBR-024). Loads the existing object, sets isDraft=false,
	 * saves it back, and returns the outbound-mapped result.
	 *
	 * @param string $resource The ZGW resource name (zaaktypen, besluittypen, informatieobjecttypen).
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 */
	private function handlePublish(string $resource, string $uuid): JSONResponse {
		$refusal = $this->publishRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, $resource);
		}

		try {
			$published = $this->published(resource: $resource, uuid: $uuid, mappingConfig: $mappingConfig);
			if ($published instanceof JSONResponse) {
				return $published;
			}

			return new JSONResponse(data: $published, statusCode: Http::STATUS_CREATED);
		} catch (\Throwable $e) {
			return $this->publishFailure(e: $e);
		}//end try
	}//end handlePublish()

	/**
	 * Refuse a publish without valid JWT auth or without OpenRegister.
	 *
	 * @return JSONResponse|null The refusal, or null when the publish may go ahead.
	 */
	private function publishRefusal(): ?JSONResponse {
		$authError = $this->zgwService->callerAuth()->refusal($this->request);
		if ($authError !== null) {
			return $authError;
		}

		if ($this->zgwService->callerAuth()->hasScope($this->request, 'ztc', 'catalogi.schrijven') === false) {
			return $this->scopeDeniedResponse(scope: 'catalogi.schrijven');
		}

		if ($this->openRegister->objectService() === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		return null;
	}//end publishRefusal()

	/**
	 * Save the stored type as published and map the result outbound.
	 *
	 * @param string $resource      The ZGW resource name.
	 * @param string $uuid          The resource UUID.
	 * @param array  $mappingConfig The resource mapping configuration.
	 *
	 * @return array|JSONResponse The outbound-mapped type, or the publish-guard refusal.
	 *
	 * @throws \Throwable When the type cannot be read or saved.
	 */
	private function published(string $resource, string $uuid, array $mappingConfig): array|JSONResponse {
		$storedData = $this->storedType(uuid: $uuid, mappingConfig: $mappingConfig);

		$refusal = $this->zgwService->resources()->rules()->guardPublishEndpoint(
			resource: $resource,
			existingObject: $storedData,
			objectService: $this->openRegister->objectService(),
			mappingConfig: $mappingConfig
		);
		if ($refusal !== null) {
			return $this->refusalResponse(refusal: $refusal);
		}

		$object = $this->savePublished(storedData: $storedData, options: $this->publishOptions(uuid: $uuid, mappingConfig: $mappingConfig));
		return $this->mapPublished(resource: $resource, mappingConfig: $mappingConfig, objectData: $this->objectToArray(row: $object));
	}//end published()

	/**
	 * The validation-error response for a publish-guard refusal.
	 *
	 * @param array $refusal The guard's rule result.
	 *
	 * @return JSONResponse The response.
	 */
	private function refusalResponse(array $refusal): JSONResponse {
		return new JSONResponse(
			data: $this->zgwService->errorAnswers()->validationError(ruleResult: $refusal),
			statusCode: $refusal['status']
		);
	}//end refusalResponse()

	/**
	 * The type as stored.
	 *
	 * @param string $uuid          The resource UUID.
	 * @param array  $mappingConfig The resource mapping configuration.
	 *
	 * @return array The stored type.
	 *
	 * @throws \Throwable When the type cannot be read.
	 */
	private function storedType(string $uuid, array $mappingConfig): array {
		$existing = $this->openRegister->objectService()->find(
			$uuid,
			new ObjectFindOptions(
				register: $mappingConfig['sourceRegister'],
				schema: $mappingConfig['sourceSchema']
			)
		);

		return $this->objectToArray(row: $existing);
	}//end storedType()

	/**
	 * Save the stored type as published.
	 *
	 * @param array             $storedData The stored type.
	 * @param ObjectSaveOptions $options    Where and under which UUID to save.
	 *
	 * @return mixed The saved object.
	 *
	 * @throws \Throwable When the type cannot be saved.
	 */
	private function savePublished(array $storedData, ObjectSaveOptions $options): mixed {
		return $this->openRegister->objectService()->saveObject(
			object: $this->publishedCopy(existingData: $storedData),
			options: $options
		);
	}//end savePublished()

	/**
	 * The save options that target the resource's source register and schema.
	 *
	 * @param string $uuid          The resource UUID.
	 * @param array  $mappingConfig The resource mapping configuration.
	 *
	 * @return ObjectSaveOptions The save options.
	 */
	private function publishOptions(string $uuid, array $mappingConfig): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $mappingConfig['sourceRegister'], schema: $mappingConfig['sourceSchema']),
			uuid: $uuid
		);
	}//end publishOptions()

	/**
	 * Apply the outbound mapping to the published type.
	 *
	 * @param string $resource      The ZGW resource name.
	 * @param array  $mappingConfig The resource mapping configuration.
	 * @param array  $objectData    The saved type.
	 *
	 * @return array The outbound-mapped type.
	 */
	private function mapPublished(string $resource, array $mappingConfig, array $objectData): array {
		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, $resource);
		return $this->zgwService->fieldMapping()->outboundFor(
			objectData: $objectData,
			mappingConfig: $mappingConfig,
			baseUrl: $baseUrl
		);
	}//end mapPublished()

	/**
	 * Log a publish failure and build the 400 response.
	 *
	 * @param \Throwable $e The caught failure.
	 *
	 * @return JSONResponse
	 */
	private function publishFailure(\Throwable $e): JSONResponse {
		return $this->loggedFailure(logPrefix: 'ZTC publish error: ', e: $e);
	}//end publishFailure()

	/**
	 * The stored type as it is saved on publish: concept off, bookkeeping keys gone.
	 *
	 * @param array $existingData The stored type
	 *
	 * @return array The data to save
	 */
	private function publishedCopy(array $existingData): array {
		unset($existingData['@self'], $existingData['id'], $existingData['organisation']);
		$existingData['isDraft'] = false;

		if (isset($existingData['identifier']) === true && is_int($existingData['identifier']) === true) {
			$existingData['identifier'] = (string)$existingData['identifier'];
		}

		// Re-encode fields that are stored as JSON strings but auto-decoded
		// by jsonSerialize. Only string-typed schema fields need re-encoding.
		// productsOrServices is NOT in this list: it is declared as an array,
		// so re-encoding it here wrote a string into an array property.
		foreach (['referenceProcess', 'relatedCaseTypes'] as $field) {
			if (isset($existingData[$field]) === true && is_array($existingData[$field]) === true) {
				$existingData[$field] = json_encode($existingData[$field]);
			}
		}

		return $existingData;
	}//end publishedCopy()

	/**
	 * Publish a zaaktype (set isDraft to false).
	 *
	 * @param string $uuid The zaaktype UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function publishZaaktype(string $uuid): JSONResponse {
		return $this->handlePublish(resource: 'zaaktypen', uuid: $uuid);
	}//end publishZaaktype()

	/**
	 * Publish a besluittype (set isDraft to false).
	 *
	 * @param string $uuid The besluittype UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function publishBesluittype(string $uuid): JSONResponse {
		return $this->handlePublish(resource: 'besluittypen', uuid: $uuid);
	}//end publishBesluittype()

	/**
	 * Publish an informatieobjecttype (set isDraft to false).
	 *
	 * @param string $uuid The informatieobjecttype UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function publishInformatieobjecttype(string $uuid): JSONResponse {
		return $this->handlePublish(resource: 'informatieobjecttypen', uuid: $uuid);
	}//end publishInformatieobjecttype()
}//end class
