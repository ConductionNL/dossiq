<?php

/**
 * Creating a document (enkelvoudiginformatieobject)
 *
 * Runs the create rules over the body, saves the document, stores content sent
 * inline or opens an upload in parts, notifies, and answers the ZGW object with
 * the parts it waits for. Moved unchanged out of DrcController, which keeps the
 * route, the scope check and the logging of a failure.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Creates a document from a validated ZGW body.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentCreate {
	use MapsAndStoresDocumentContent;
	use NormalisesObjectRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService    The shared ZGW service.
	 * @param ZgwDocumentServiceInterface $documents     Stores and reads the document files.
	 * @param IRequest            $request       The incoming request: its body and its base URL.
	 * @param MappedObjectCalls   $objects       The calls on the object service for an object of a mapped schema.
	 * @param DrcChunkedUpload    $chunkedUpload The marker and the parts of an upload in parts.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwDocumentServiceInterface $documents,
		private readonly IRequest $request,
		private readonly MappedObjectCalls $objects,
		private readonly DrcChunkedUpload $chunkedUpload,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Validate the request body, save the document and answer it with its bestandsdelen.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When validating, saving or storing fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function create(string $resource, array $mappingConfig): JSONResponse {
		$body = $this->validatedEioBody(resource: $resource, mappingConfig: $mappingConfig);
		if ($body instanceof JSONResponse) {
			return $body;
		}

		$bestandsomvang = (int)($body['bestandsomvang'] ?? 0);
		[$objectData, $objectUuid] = $this->saveNewEio(body: $body, mappingConfig: $mappingConfig);

		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, $resource);
		$mapped = $this->mapEioOut(objectData: $objectData, mappingConfig: $mappingConfig, baseUrl: $baseUrl);

		// Add bestandsdelen for chunked upload responses.
		$mapped['bestandsdelen'] = $this->chunkedUpload->pendingBestandsdelen(objectData: $objectData, uuid: $objectUuid, fileSize: $bestandsomvang);

		$this->zgwService->notifications()->publish(self::ZGW_API, $resource, $baseUrl . '/' . $objectUuid, 'create');

		return new JSONResponse(data: $mapped, statusCode: Http::STATUS_CREATED);
	}//end create()

	/**
	 * Run the create business rules over the request body.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array|JSONResponse The enriched body, or the validation error.
	 */
	private function validatedEioBody(string $resource, array $mappingConfig): array|JSONResponse {
		$body = $this->zgwService->requestParts()->body($this->request);

		$check = new ZgwWriteCheck(zgwApi: self::ZGW_API, resource: $resource, action: 'create', body: $body);
		$check->objectService = $this->openRegister->objectService();
		$check->mappingConfig = $mappingConfig;
		$ruleResult           = $this->zgwService->resources()->rules()->validate(write: $check);
		if ($ruleResult['valid'] === false) {
			return new JSONResponse(
				data: $this->zgwService->errorAnswers()->validationError($ruleResult),
				statusCode: $ruleResult['status']
			);
		}

		return $ruleResult['enrichedBody'];
	}//end validatedEioBody()

	/**
	 * Save a new document from its validated body and store its inhoud when one was sent.
	 *
	 * @param array $body The validated body.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array{0: array, 1: string} The saved document and its uuid.
	 */
	private function saveNewEio(array $body, array $mappingConfig): array {
		$inhoud = $body['inhoud'] ?? null;

		$englishData = $this->eioEnglishData(body: $body, mappingConfig: $mappingConfig);

		$object = $this->objects->save(objectService: $this->openRegister->objectService(), data: $englishData, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $object);

		$objectUuid = $objectData['id'] ?? ($objectData['@self']['id'] ?? '');

		// Store file content (only when inhoud is provided).
		if (empty($inhoud) === false && $objectUuid !== '') {
			$objectData = $this->storeInhoud(
				objectData: $objectData,
				content: ['objectUuid' => $objectUuid, 'inhoud' => $inhoud, 'mappingConfig' => $mappingConfig]
			);
		}

		return [$objectData, $objectUuid];
	}//end saveNewEio()

	/**
	 * Map a validated EIO body to English field names.
	 *
	 * Content sent as inhoud is stored as a file, so it never travels in the object. Without
	 * inhoud, a declared bestandsomvang opens a chunked upload: fileParts is set BEFORE the
	 * first save, which spares a second round-trip.
	 *
	 * @param array $body The validated body.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The object to save.
	 */
	private function eioEnglishData(array $body, array $mappingConfig): array {
		$englishData = $this->mapEioBody(body: $body, mappingConfig: $mappingConfig);
		if (empty($body['inhoud'] ?? null) === false) {
			return $englishData;
		}

		$bestandsomvang = (int)($body['bestandsomvang'] ?? 0);
		if ($bestandsomvang > 0) {
			$englishData['fileParts'] = $this->chunkedUpload->pendingFileParts(fileSize: $bestandsomvang);
		}

		return $englishData;
	}//end eioEnglishData()
}//end class
