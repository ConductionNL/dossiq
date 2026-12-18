<?php

/**
 * The create path of the ZRC API after its refusals: the business rules, the save and the answer.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController} (method-decomposition
 * slice 8zr5): the controller checks the token, the scope and the store and
 * loads the mapping, and hands the create here. The body runs the business
 * rules, the enriched body is mapped and saved with its before- and after-save
 * side effects, and the saved object is answered outbound-mapped, a join with
 * its enrichment and DRC link, a zaak with its relevanteAndereZaken, after a
 * create notification. Bodies moved unchanged.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\ZrcCreateRun;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Creates a ZRC resource whose refusals the controller already checked, and answers it.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCreate {

	/**
	 * The ZGW API group of the Zaken register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * The store side of a create.
	 *
	 * @var ZrcCreateStore
	 */
	private readonly ZrcCreateStore $store;

	/**
	 * The answer of a zaak-document join.
	 *
	 * @var ZrcJoinAnswer
	 */
	private readonly ZrcJoinAnswer $joinAnswer;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for its body, base URL and consumer.
	 * @param ZrcCreateChecks     $checks     The business rules and the before-save checks.
	 * @param ZrcCreateEffects    $effects    What a saved create does beside its own save.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly ZrcCreateChecks $checks,
		private readonly ZrcCreateEffects $effects,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	) {
		$this->store      = new ZrcCreateStore(zgwService: $zgwService, logger: $logger, openRegister: $openRegister);
		$this->joinAnswer = new ZrcJoinAnswer();
	}//end __construct()

	/**
	 * Validate the request body, then create the resource from the enriched body.
	 *
	 * @param string $resource      The ZGW resource name.
	 * @param array  $mappingConfig The resource mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When validating, saving or a side effect fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function run(string $resource, array $mappingConfig): JSONResponse {
		$originalBody = $this->zgwService->requestParts()->body($this->request);
		$ruleResult = $this->checks->rulesResult(resource: $resource, body: $originalBody, mappingConfig: $mappingConfig);
		if ($ruleResult['valid'] === false) {
			return new JSONResponse(
				data: $this->zgwService->errorAnswers()->validationError($ruleResult),
				statusCode: $ruleResult['status']
			);
		}

		return $this->createFromBody(
			create: new ZrcCreateRun(resource: $resource, mappingConfig: $mappingConfig, originalBody: $originalBody, body: $ruleResult['enrichedBody'])
		);
	}//end run()

	/**
	 * Save a validated resource with its before- and after-save side effects, and answer it.
	 *
	 * @param ZrcCreateRun $create The resource, its mapping, the body as sent and the enriched body.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When saving or a side effect fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function createFromBody(ZrcCreateRun $create): JSONResponse {
		$saved = $this->saveCreate(create: $create);
		if ($saved instanceof JSONResponse) {
			return $saved;
		}

		[$objectData, $objectUuid] = $saved;

		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, $create->resource);
		$mapped = $this->store->mapCreatedOut(objectData: $objectData, mappingConfig: $create->mappingConfig, baseUrl: $baseUrl);
		if ($create->resource === 'zaakinformatieobjecten') {
			$mapped = $this->completeCreatedJoin(mapped: $mapped, create: $create);
		}

		// A created zaak answers its relevanteAndereZaken like show, update and
		// patch do: always an array, empty when it names no related zaak.
		if ($create->resource === 'zaken') {
			$mapped['relevanteAndereZaken'] = $this->effects->relatedOf(mapped: $mapped);
		}

		$this->zgwService->notifications()->publish(self::ZGW_API, $create->resource, $baseUrl . '/' . $objectUuid, 'create');

		return new JSONResponse(data: $mapped, statusCode: Http::STATUS_CREATED);
	}//end createFromBody()

	/**
	 * Map and save a validated resource with its before- and after-save side effects.
	 *
	 * @param ZrcCreateRun $create The resource, its mapping, the body as sent and the enriched body.
	 *
	 * @return JSONResponse|array{0: array, 1: mixed} The refusal of a side effect, or the saved object data and its uuid.
	 *
	 * @throws \Throwable When saving or a side effect fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function saveCreate(ZrcCreateRun $create): JSONResponse|array {
		$englishData = $this->store->inboundCreateData(body: $create->body, mappingConfig: $create->mappingConfig);

		$beforeSave = $this->checks->saveRefusal(resource: $create->resource, originalBody: $create->originalBody, body: $create->body);
		if ($beforeSave !== null) {
			return $beforeSave;
		}

		[$objectData, $objectUuid] = $this->store->saveCreatedObject(englishData: $englishData, mappingConfig: $create->mappingConfig);

		$afterSave = $this->effects->afterSave(create: $create, objectUuid: (string)$objectUuid, objectData: $objectData);
		if ($afterSave !== null) {
			return $afterSave;
		}

		return [$objectData, $objectUuid];
	}//end saveCreate()

	/**
	 * Finish a created join: enrich the answer, create the DRC OIO, home the file (zrc-004a, zrc-005a).
	 *
	 * @param array        $mapped The outbound-mapped join.
	 * @param ZrcCreateRun $create The body as received and the body after the rules ran.
	 *
	 * @return array The enriched answer.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function completeCreatedJoin(array $mapped, ZrcCreateRun $create): array {
		$mapped = $this->joinAnswer->enrichZioResponse(mapped: $mapped, body: $create->body);

		$caseUrl = $this->checks->joinCaseUrl(originalBody: $create->originalBody, body: $create->body);
		$ioUrl = $create->originalBody['informatieobject'] ?? ($create->body['informatieobject'] ?? '');
		$this->effects->linkJoin(caseUrl: $caseUrl, ioUrl: $ioUrl);

		return $mapped;
	}//end completeCreatedJoin()
}//end class
