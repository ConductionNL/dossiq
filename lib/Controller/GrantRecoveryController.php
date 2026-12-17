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

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCA\Dossiq\Service\Grant\TerugvorderingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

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
	 * @param IUserSession          $userSession     The user session.
	 * @param IGroupManager|null    $groupManager    Tells whether the caller is an admin.
	 * @param CaseAccessQuestionInterface|null $caseAccess Asks OpenRegister whether the caller may handle a case.
	 * @param OwningCaseResolverInterface|null $owningCase Finds the case a recovery belongs to.
	 */
	public function __construct(
		IRequest $request,
		private readonly TerugvorderingService $recoveryService,
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groupManager = null,
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
		private readonly ?OwningCaseResolverInterface $owningCase = null,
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
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Authenticatie vereist'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->guardImpose(userId: $user->getUID(), recoveryId: $recoveryId);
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

	/**
	 * The 403 for a caller who is no admin and does not handle the case the recovery belongs to, else null.
	 *
	 * Fails closed: no case, or no one to ask, refuses a caller who is no admin.
	 *
	 * @param string $userId     The caller's uid.
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return JSONResponse|null
	 */
	private function guardImpose(string $userId, string $recoveryId): ?JSONResponse {
		if ($this->mayImpose(userId: $userId, recoveryId: $recoveryId) === true) {
			return null;
		}

		return new JSONResponse(
			['error' => 'Geen toestemming: je behandelt de zaak van deze terugvordering niet.'],
			Http::STATUS_FORBIDDEN
		);
	}//end guardImpose()

	/**
	 * Whether the caller is an admin or handles the case the recovery belongs to.
	 *
	 * @param string $userId     The caller's uid.
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return bool
	 */
	private function mayImpose(string $userId, string $recoveryId): bool {
		if ($this->groupManager?->isAdmin($userId) === true) {
			return true;
		}

		$caseId = $this->caseOfRecovery(recoveryId: $recoveryId);
		if ($caseId === null) {
			return false;
		}

		return $this->caseAccess?->allowsUserToHandle(caseId: $caseId, userId: $userId) === true;
	}//end mayImpose()

	/**
	 * The case of a recovery: terugvordering -> uitvoering -> aanvraag -> case.
	 *
	 * @param string $recoveryId The terugvordering id.
	 *
	 * @return string|null
	 */
	private function caseOfRecovery(string $recoveryId): ?string {
		return $this->owningCase?->resolveAlong(
			objectId: $recoveryId,
			hops: [
				['schema' => 'terugvordering_schema', 'link' => 'subsidieuitvoering'],
				['schema' => 'subsidie_uitvoering_schema', 'link' => 'subsidieaanvraag'],
			],
			schemaKey: 'subsidie_aanvraag_schema',
		);
	}//end caseOfRecovery()
}//end class
