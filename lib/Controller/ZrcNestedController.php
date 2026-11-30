<?php

/**
 * Dossiq ZRC nested routes controller
 *
 * The Zaken API routes nested under a resource: the zaakeigenschappen and the
 * besluiten of one zaak, and the audit trail of any Zaken resource. They left
 * ZrcController, which keeps the list, read, write, delete and search routes
 * of every Zaken resource (method-decomposition slice 8zr4). The
 * zaakeigenschappen routes still run ZrcController's own path, so their
 * checks, mapping and answers are the zaak resource's.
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\GuardsZgwRequests;
use OCA\Dossiq\Controller\Support\ZrcCaseDecisions;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Serves the Zaken API routes nested under a zaak or a Zaken resource.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZrcNestedController extends ZgwController {
	use GuardsZgwRequests;

	/**
	 * The ZGW API group for this controller.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * The resource the zaakeigenschappen routes address.
	 *
	 * @var string
	 */
	private const ZAAKEIGENSCHAPPEN = 'zaakeigenschappen';

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request    The incoming request
	 * @param ZgwServiceInterface $zgwService The shared ZGW service
	 * @param ZrcController       $zaken      The Zaken controller whose path a zaakeigenschap runs
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZrcController $zaken,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List zaakeigenschappen for a zaak.
	 *
	 * @param string $zaakUuid The zaak UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakeigenschappenIndex(string $zaakUuid): JSONResponse {
		return $this->zaken->index(resource: self::ZAAKEIGENSCHAPPEN);
	}//end zaakeigenschappenIndex()

	/**
	 * Create a zaakeigenschap for a zaak.
	 *
	 * @param string $zaakUuid The zaak UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenCreate(string $zaakUuid): JSONResponse {
		return $this->zaken->create(resource: self::ZAAKEIGENSCHAPPEN);
	}//end zaakeigenschappenCreate()

	/**
	 * Show a specific zaakeigenschap.
	 *
	 * @param string $zaakUuid The zaak UUID
	 * @param string $uuid     The zaakeigenschap UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakeigenschappenShow(string $zaakUuid, string $uuid): JSONResponse {
		return $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
	}//end zaakeigenschappenShow()

	/**
	 * Update a zaakeigenschap.
	 *
	 * @param string $zaakUuid The zaak UUID
	 * @param string $uuid     The zaakeigenschap UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenUpdate(string $zaakUuid, string $uuid): JSONResponse {
		return $this->zaken->update(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
	}//end zaakeigenschappenUpdate()

	/**
	 * Partial update a zaakeigenschap.
	 *
	 * @param string $zaakUuid The zaak UUID
	 * @param string $uuid     The zaakeigenschap UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenPatch(string $zaakUuid, string $uuid): JSONResponse {
		return $this->zaken->patch(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
	}//end zaakeigenschappenPatch()

	/**
	 * Delete a zaakeigenschap.
	 *
	 * @param string $zaakUuid The zaak UUID
	 * @param string $uuid     The zaakeigenschap UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $zaakUuid required by route pattern
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenDestroy(string $zaakUuid, string $uuid): JSONResponse {
		return $this->zaken->destroy(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
	}//end zaakeigenschappenDestroy()

	/**
	 * List zaakbesluiten for a zaak.
	 *
	 * @param string $zaakUuid The zaak UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakbesluitenIndex(string $zaakUuid): JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		return (new ZrcCaseDecisions(zgwService: $this->zgwService, request: $this->request))->decisionsOfCase(zaakUuid: $zaakUuid);
	}//end zaakbesluitenIndex()

	/**
	 * Get audit trail for a resource.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function audittrailIndex(string $resource, string $uuid): JSONResponse {
		return $this->audittrailList(resource: $resource, uuid: $uuid);
	}//end audittrailIndex()

	/**
	 * Get a specific audit trail entry.
	 *
	 * @param string $resource  The ZGW resource name
	 * @param string $uuid      The resource UUID
	 * @param string $auditUuid The audit trail entry UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function audittrailShow(string $resource, string $uuid, string $auditUuid): JSONResponse {
		return $this->audittrailEntry(resource: $resource, uuid: $uuid, auditUuid: $auditUuid);
	}//end audittrailShow()
}//end class
