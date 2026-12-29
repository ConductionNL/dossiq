<?php

/**
 * The delete path of the ZRC API: a zaak with its cascade, or one of its sub-resources (zrc-005b, zrc-023, C3, C4).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the controller
 * checks the token and the zaken.verwijderen scope (C3, C4), both paths' first
 * step, and hands the delete here. A zaak needs a reachable store and mapping,
 * and passes the stored-zaak refusals before its document links, relations and
 * object go; a sub-resource resolves its zaak's closed state, and a deleted
 * ZaakInformatieObject also deletes its ObjectInformatieObject in DRC.
 * Bodies moved unchanged.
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
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Deletes a zaak or a zaak sub-resource for a consumer whose token and delete scope are already checked.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcDestroy {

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
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService    The shared ZGW service.
	 * @param IRequest            $request       The request, for the delete and the consumer's scopes.
	 * @param ZrcDocumentLinkSync $documentLinks The DRC document links of the zaak.
	 * @param ZrcCaseRemoval      $caseRemoval   The zaak delete's refusals, the delete and its announcement.
	 * @param ZgwParentStateResolver $parentState Answers whether the parent zaak is closed.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly ZrcDocumentLinkSync $documentLinks,
		private readonly ZrcCaseRemoval $caseRemoval,
		ZgwParentStateResolver $parentState,
		LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		$this->closedState = new ZrcClosedCaseState(
			zgwService: $zgwService,
			request: $request,
			parentState: $parentState,
			logger: $logger,
			openRegister: $openRegister
		);
	}//end __construct()

	/**
	 * Delete a zaak with its cascade (zrc-023), or a sub-resource of a zaak (zrc-005b).
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function destroy(string $resource, string $uuid): JSONResponse {
		// Zrc-023: Cascade delete for zaken.
		if ($resource === 'zaken') {
			return $this->destroyCase(uuid: $uuid);
		}

		return $this->destroySubResource(resource: $resource, uuid: $uuid);
	}//end destroy()

	/**
	 * Delete a sub-resource of a zaak the consumer may delete, and for a
	 * ZaakInformatieObject also its ObjectInformatieObject in DRC (zrc-005b).
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function destroySubResource(string $resource, string $uuid): JSONResponse {
		// Zrc-005b: Before deleting, capture ZIO data for OIO cleanup.
		$zioData = $this->zioDataBeforeDestroy(resource: $resource, uuid: $uuid);

		[$caseClosed, $hasGeforceerd] = $this->closedState->resolveCaseClosedForExisting(resource: $resource, uuid: $uuid);

		$response = $this->zgwService->resources()->destroy(
			new ResourceRoute(request: $this->request, api: self::ZGW_API, resource: $resource, uuid: $uuid),
			null,
			$caseClosed,
			$hasGeforceerd
		);

		// Zrc-005b: If ZIO deletion succeeded, also delete the OIO in DRC.
		$this->syncOioAfterDestroy(response: $response, zioData: $zioData);

		return $response;
	}//end destroySubResource()

	/**
	 * The ZIO data an OIO cleanup needs, read before a ZaakInformatieObject is deleted; null for any other resource.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 *
	 * @return array|null The zaakUrl and ioUrl, or null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function zioDataBeforeDestroy(string $resource, string $uuid): ?array {
		if ($resource !== 'zaakinformatieobjecten') {
			return null;
		}

		return $this->documentLinks->getZioDataForOioSync(uuid: $uuid);
	}//end zioDataBeforeDestroy()

	/**
	 * Delete the OIO in DRC once its ZaakInformatieObject was deleted (zrc-005b).
	 *
	 * @param JSONResponse $response The destroy response
	 * @param array|null   $zioData  The ZIO data read before the delete, null when there is nothing to clean up
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function syncOioAfterDestroy(JSONResponse $response, ?array $zioData): void {
		if ($response->getStatus() === Http::STATUS_NO_CONTENT && $zioData !== null) {
			$this->documentLinks->syncDeleteObjectInformatieObject(
				caseUrl: $zioData['zaakUrl'],
				ioUrl: $zioData['ioUrl']
			);
		}
	}//end syncOioAfterDestroy()

	/**
	 * Delete a zaak with cascade delete of all sub-resources (zrc-023).
	 *
	 * Deletes: statussen, resultaten, rollen, zaakeigenschappen,
	 * zaakinformatieobjecten (+ OIO sync), zaakobjecten.
	 *
	 * @param string $uuid The zaak UUID to delete
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function destroyCase(string $uuid): JSONResponse {
		$refusal = $this->caseDeleteRefusal(uuid: $uuid);
		if ($refusal !== null) {
			return $refusal;
		}

		$objectService = $this->openRegister->objectService();

		$deleteError = $this->removeCase(objectService: $objectService, uuid: $uuid);
		if ($deleteError !== null) {
			return $deleteError;
		}

		return $this->caseRemoval->caseDestroyed(uuid: $uuid);
	}//end destroyCase()

	/**
	 * Sync-delete the zaak's OIOs, drop its relations and delete the zaak.
	 *
	 * @param object $objectService The OpenRegister object service
	 * @param string $uuid          The zaak UUID to delete
	 *
	 * @return JSONResponse|null The refusal or error, or null when the zaak is deleted
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function removeCase(object $objectService, string $uuid): ?JSONResponse {
		// Zrc-005b: Before deleting the zaak, sync-delete OIOs in DRC
		// for any linked ZaakInformatieObjecten.
		$oioRefusal = $this->documentLinks->syncDeleteOiosBeforeCaseDelete(uuid: $uuid);
		if ($oioRefusal !== null) {
			return $oioRefusal;
		}

		$this->caseRemoval->cleanupRelationsOfDeletedCase(uuid: $uuid);

		// Cascade delete of sub-resources (rol, status, resultaat, etc.)
		// is handled by OpenRegister via onDelete: CASCADE in schema definitions.
		return $this->caseRemoval->deleteCaseObject(objectService: $objectService, uuid: $uuid);
	}//end removeCase()

	/**
	 * Why this zaak may not be deleted by this consumer, or null (C4).
	 *
	 * Needs a reachable store and mapping, a zaak that exists, and
	 * zaken.geforceerd-verwijderen when the zaak is archived; the controller
	 * checked zaken.verwijderen first.
	 *
	 * @param string $uuid The zaak.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function caseDeleteRefusal(string $uuid): ?JSONResponse {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, 'zaken');
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, 'zaken');
		}

		return $this->caseRemoval->storedCaseDeleteRefusal(objectService: $objectService, mappingConfig: $mappingConfig, uuid: $uuid);
	}//end caseDeleteRefusal()
}//end class
