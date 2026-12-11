<?php

/**
 * Dossiq ZRC nested routes controller
 *
 * The Zaken API routes nested under a zaak: its zaakeigenschappen and its
 * besluiten. They left ZrcController, which keeps the list, read, write,
 * delete, search and audit trail routes of every Zaken resource
 * (method-decomposition slice 8zr4). The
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ZrcCaseDecisions;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Serves the Zaken API routes nested under a zaak.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcNestedController extends ZgwController {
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
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZrcController $zaken,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakbesluitenIndex(string $zaakUuid): JSONResponse {
		$authError = $this->zgwService->callerAuth()->refusal($this->request);
		if ($authError !== null) {
			return $authError;
		}

		$decisions = new ZrcCaseDecisions(
			zgwService: $this->zgwService,
			request: $this->request,
			logger: $this->logger,
			openRegister: $this->openRegister
		);

		return $decisions->decisionsOfCase(zaakUuid: $zaakUuid);
	}//end zaakbesluitenIndex()
}//end class
