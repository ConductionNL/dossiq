<?php

/**
 * The update and patch path of the ZRC API after its refusals (zrc-004b/c, zrc-007, related zaken).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the controller
 * checks the token, the zaken.bijwerken scope and a zaak's body, and hands
 * the update here. The stored resource's zaak-closed state is resolved, the
 * shared handler updates it, and a successful update of a join answers its
 * immutable aardRelatieWeergave while a zaak routes its inbound
 * relevanteAndereZaken through the guarded relation service and re-emits
 * them. Bodies moved unchanged.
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

use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\IRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Updates a ZRC resource whose refusals the controller already checked, and enriches the answer.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcUpdate {

	/**
	 * The ZGW API group of the Zaken register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * The zaak-closed state of an existing resource.
	 *
	 * @var ZrcClosedCaseState
	 */
	private readonly ZrcClosedCaseState $closedState;

	/**
	 * The answer of a zaak-document join.
	 *
	 * @var ZrcJoinAnswer
	 */
	private readonly ZrcJoinAnswer $joinAnswer;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService   The shared ZGW service.
	 * @param IRequest            $request      The request, for the update, its body and the consumer's scopes.
	 * @param ZrcRelatedCases     $relatedCases The zaak's relevanteAndereZaken, both ways.
	 * @param ZgwParentStateResolver $parentState Answers whether the parent zaak is closed.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly ZrcRelatedCases $relatedCases,
		ZgwParentStateResolver $parentState,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	) {
		$this->closedState = new ZrcClosedCaseState(
			zgwService: $zgwService,
			request: $request,
			parentState: $parentState,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->joinAnswer = new ZrcJoinAnswer();
	}//end __construct()

	/**
	 * Run a full or partial update through the shared handler with the zaak-closed state resolved.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 * @param bool   $isPatch  Whether this is a partial update
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function applyUpdate(string $resource, string $uuid, bool $isPatch): JSONResponse {
		[$caseClosed, $hasGeforceerd] = $this->closedState->resolveCaseClosedForExisting(resource: $resource, uuid: $uuid);

		$response = $this->zgwService->resources()->update(
			new ResourceRoute(request: $this->request, api: self::ZGW_API, resource: $resource, uuid: $uuid),
			new RuleFlags(
				action: match ($isPatch) { true => 'patch', default => 'update' },
				parentCaseTypeDraft: null,
				caseClosed: $caseClosed,
				hasGeforceerd: $hasGeforceerd
			)
		);

		return $this->enrichUpdated(resource: $resource, uuid: $uuid, response: $response);
	}//end applyUpdate()

	/**
	 * The ZRC work after a successful update or patch (zrc-004b/c, related zaken).
	 *
	 * A join answers with its immutable aardRelatieWeergave; a zaak routes its
	 * inbound relevanteAndereZaken through the guarded relation service and
	 * re-emits them.
	 *
	 * @param string       $resource The ZGW resource name.
	 * @param string       $uuid     The resource.
	 * @param JSONResponse $response The shared handler's answer.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function enrichUpdated(string $resource, string $uuid, JSONResponse $response): JSONResponse {
		if ($response->getStatus() !== Http::STATUS_OK) {
			return $response;
		}

		if ($resource === 'zaakinformatieobjecten') {
			return $this->joinAnswer->enrichZioJsonResponse(response: $response);
		}

		if ($resource === 'zaken') {
			$relError = $this->relatedCases->applyInboundRelevanteAndereCases(
				caseUuid: $uuid,
				body: $this->zgwService->requestParts()->body($this->request)
			);
			if ($relError !== null) {
				return $relError;
			}

			return $this->relatedCases->enrichCaseRelevanteAndereCases(response: $response);
		}

		return $response;
	}//end enrichUpdated()
}//end class
