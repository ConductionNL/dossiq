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
		$mismatch = $this->bodyCaseMismatch(zaakUuid: $zaakUuid);
		if ($mismatch !== null) {
			return $mismatch;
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
		if ($shown->getStatus() !== Http::STATUS_OK) {
			return $shown;
		}

		if ($this->ofCase(record: $shown, zaakUuid: $zaakUuid) === false) {
			return $this->zgwService->errorAnswers()->notFound();
		}

		return $shown;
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
		$refusal = $this->refusalOutsideCase(zaakUuid: $zaakUuid, uuid: $uuid);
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
		$refusal = $this->refusalOutsideCase(zaakUuid: $zaakUuid, uuid: $uuid);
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
		$refusal = $this->refusalOutsideCase(zaakUuid: $zaakUuid, uuid: $uuid);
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
	 * Whether a shown zaakeigenschap belongs to the zaak in the URL: its `zaak` URL ends in that UUID.
	 *
	 * @param JSONResponse $record   The zaakeigenschap as the Zaken path showed it.
	 * @param string       $zaakUuid The zaak UUID from the URL.
	 *
	 * @return bool
	 */
	private function ofCase(JSONResponse $record, string $zaakUuid): bool {
		$data = $record->getData();
		if (is_array($data) === false || is_string($data['zaak'] ?? null) === false || $data['zaak'] === '') {
			return false;
		}

		return basename((string)parse_url($data['zaak'], PHP_URL_PATH)) === $zaakUuid;
	}//end ofCase()

	/**
	 * The answer that stops a write to a zaakeigenschap of another zaak, or null when it is this zaak's.
	 *
	 * The zaakeigenschap is read through the Zaken path first, so its own refusals (token, 404) come back
	 * unchanged; one of another zaak answers 404 as an unknown one would.
	 *
	 * @param string $zaakUuid The zaak UUID from the URL.
	 * @param string $uuid     The zaakeigenschap UUID.
	 *
	 * @return JSONResponse|null
	 */
	private function refusalOutsideCase(string $zaakUuid, string $uuid): ?JSONResponse {
		$shown = $this->zaken->show(resource: self::ZAAKEIGENSCHAPPEN, uuid: $uuid);
		if ($shown->getStatus() !== Http::STATUS_OK) {
			return $shown;
		}

		if ($this->ofCase(record: $shown, zaakUuid: $zaakUuid) === true) {
			return null;
		}

		return $this->zgwService->errorAnswers()->notFound();
	}//end refusalOutsideCase()

	/**
	 * The 400 for a create whose body names another zaak than the URL, or null when it names none or this one.
	 *
	 * @param string $zaakUuid The zaak UUID from the URL.
	 *
	 * @return JSONResponse|null
	 */
	private function bodyCaseMismatch(string $zaakUuid): ?JSONResponse {
		$caseUrl = $this->request->getParam('zaak');
		if (is_string($caseUrl) === false || $caseUrl === '' || basename((string)parse_url($caseUrl, PHP_URL_PATH)) === $zaakUuid) {
			return null;
		}

		$reason = 'The zaak in the body is not the zaak in the URL.';

		return new JSONResponse(
			data: $this->zgwService->errorAnswers()->validationError(
				ruleResult: [
					'detail' => $reason,
					'code' => 'invalid',
					'invalidParams' => [['name' => 'zaak', 'code' => 'invalid', 'reason' => $reason]],
				]
			),
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end bodyCaseMismatch()
}//end class
