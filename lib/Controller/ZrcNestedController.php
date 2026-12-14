<?php

/**
 * Dossiq ZRC nested routes controller
 *
 * The Zaken API routes nested under a zaak: its zaakeigenschappen and its
 * besluiten. They left ZrcController, which keeps the list, read, write,
 * delete, search and audit trail routes of every Zaken resource
 * (method-decomposition slice 8zr4). The
 * zaakeigenschappen routes still run ZrcController's own path, so their
 * checks, mapping and answers are the zaak resource's; the zaak in the URL
 * scopes them: the list holds that zaak's zaakeigenschappen only, and a
 * zaakeigenschap of another zaak is not found under it.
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
use OCP\AppFramework\Http;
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakeigenschappenIndex(string $zaakUuid): JSONResponse {
		// The list reads the zaakUuid path parameter as its `zaak` filter (ZgwQueryFilters::PATH_SCOPES).
		unset($zaakUuid);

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenCreate(string $zaakUuid): JSONResponse {
		$body = $this->zgwService->requestParts()->body(request: $this->request);
		$zaak = $body['zaak'] ?? '';
		if (is_string($zaak) === true && $zaak !== '' && $this->uuidOf(url: $zaak) !== $zaakUuid) {
			return new JSONResponse(
				data: [
					'detail'        => 'The zaak of a zaakeigenschap must be the zaak in the URL.',
					'invalidParams' => [['name' => 'zaak', 'code' => 'invalid', 'reason' => 'The zaak does not match the zaak in the URL.']],
				],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function zaakeigenschappenShow(string $zaakUuid, string $uuid): JSONResponse {
		$shown = $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);

		return $this->outsideCase(zaakUuid: $zaakUuid, shown: $shown) ?? $shown;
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenUpdate(string $zaakUuid, string $uuid): JSONResponse {
		$shown = $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
		$refusal = $this->outsideCase(zaakUuid: $zaakUuid, shown: $shown);
		if ($refusal !== null) {
			return $refusal;
		}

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenPatch(string $zaakUuid, string $uuid): JSONResponse {
		$shown = $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
		$refusal = $this->outsideCase(zaakUuid: $zaakUuid, shown: $shown);
		if ($refusal !== null) {
			return $refusal;
		}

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function zaakeigenschappenDestroy(string $zaakUuid, string $uuid): JSONResponse {
		$shown = $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
		$refusal = $this->outsideCase(zaakUuid: $zaakUuid, shown: $shown);
		if ($refusal !== null) {
			return $refusal;
		}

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

	/**
	 * Why a zaakeigenschap may not be reached under this zaak, or null.
	 *
	 * Only a zaakeigenschap that was read and belongs to another zaak is refused, as not found here.
	 * A failed read refuses nothing: the route's own path then answers with its checks (scope 403
	 * before anything else, 401, 404), so a caller without the scope learns nothing from this check.
	 *
	 * @param string       $zaakUuid The zaak UUID in the URL
	 * @param JSONResponse $shown    The zaakeigenschap as the Zaken controller reads it
	 *
	 * @return JSONResponse|null
	 */
	private function outsideCase(string $zaakUuid, JSONResponse $shown): ?JSONResponse {
		if ($shown->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		$data = $shown->getData();
		$zaak = '';
		if (is_array($data) === true && is_string($data['zaak'] ?? null) === true) {
			$zaak = $data['zaak'];
		}

		if ($this->uuidOf(url: $zaak) === $zaakUuid) {
			return null;
		}

		return $this->zgwService->errorAnswers()->notFound();
	}//end outsideCase()

	/**
	 * The last path segment of a URL: the UUID a ZGW resource URL ends in.
	 *
	 * @param string $url The resource URL (or a bare UUID)
	 *
	 * @return string
	 */
	private function uuidOf(string $url): string {
		$parts = explode('/', rtrim($url, '/'));

		return (string) end($parts);
	}//end uuidOf()
}//end class
