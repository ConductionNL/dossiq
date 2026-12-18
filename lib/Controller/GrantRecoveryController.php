<?php

/**
 * Dossiq Grant Recovery Controller.
 *
 * The manager's step on a recovery a grant settlement proposed:
 * `POST /api/subsidies/terugvorderingen/{recoveryId}/opleggen` imposes the
 * draft. Like the other grant routes it needs a signed-in user
 * (`NoAdminRequired`); the service refuses anything but a draft.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\RecoveryImposeGuard;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Grant\TerugvorderingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IRequest;

/**
 * Imposes a recovery a grant settlement proposed.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class GrantRecoveryController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request         The request.
	 * @param TerugvorderingService $recoveryService The recovery service.
	 * @param RecoveryImposeGuard   $imposeGuard     Refuses a caller who may not impose the recovery.
	 */
	public function __construct(
		IRequest $request,
		private readonly TerugvorderingService $recoveryService,
		private readonly RecoveryImposeGuard $imposeGuard,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Impose a recovery the settlement proposed (the manager approves the draft).
	 *
	 * Only an admin or a caller who handles the case of the recovery may impose it.
	 *
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	#[NoAdminRequired]
	public function impose(string $recoveryId): JSONResponse {
		$refusal = $this->imposeGuard->refusal(recoveryId: $recoveryId);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$recovery = $this->recoveryService->impose(recoveryId: $recoveryId);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($recovery);
	}//end impose()
}//end class
