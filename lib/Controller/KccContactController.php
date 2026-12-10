<?php

/**
 * Dossiq KCC Contact Controller
 *
 * REST endpoints for KCC contact moments and callback requests. All endpoints
 * require an authenticated user; reads/writes are scoped to the calling agent
 * by the underlying services (IDOR-safe), with team-leads/admins able to see
 * across agents.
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
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use Closure;
use OCA\Dossiq\Controller\Support\AnswersOpenRegisterRefusals;
use OCA\Dossiq\Controller\Support\ReadsKccBodies;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CallbackServiceInterface;
use OCA\Dossiq\Kernel\Contracts\KccContactMomentServiceInterface;
use OCA\Dossiq\Service\Kcc\KccCaller;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Controller exposing KCC contact-moment and callback endpoints.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
 */
class KccContactController extends Controller {
	use AnswersOpenRegisterRefusals;
	use ReadsKccBodies;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param KccContactMomentServiceInterface $contactMomentService The contact-moment service.
	 * @param CallbackServiceInterface $callbackService The callback service.
	 * @param IUserSession $userSession The user session.
	 * @param IGroupManager $groupManager The group manager.
	 */
	public function __construct(
		IRequest $request,
		private KccContactMomentServiceInterface $contactMomentService,
		private CallbackServiceInterface $callbackService,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List contact moments (scoped to the agent unless privileged).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function index(): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse(['results' => $this->contactMomentService->list(
				filters: [
					'channel' => $this->request->getParam('channel', ''),
					'outcome' => $this->request->getParam('outcome', ''),
					'assignedTeam' => $this->request->getParam('assignedTeam', ''),
				],
				caller: $this->callerOf(agentId: $agentId),
			)]),
			failStatus: Http::STATUS_BAD_REQUEST
		);
	}//end index()

	/**
	 * Create a contact moment.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function create(): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse(
				$this->contactMomentService->create(data: $this->bodyParams(), agentId: $agentId),
				Http::STATUS_CREATED
			),
			failStatus: Http::STATUS_BAD_REQUEST
		);
	}//end create()

	/**
	 * Show a single contact moment.
	 *
	 * @param string $id The contact moment id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function show(string $id): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse($this->contactMomentService->get(
				id: $id,
				caller: $this->callerOf(agentId: $agentId),
			)),
			failStatus: Http::STATUS_NOT_FOUND
		);
	}//end show()

	/**
	 * Update a contact moment.
	 *
	 * @param string $id The contact moment id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function update(string $id): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse($this->contactMomentService->update(
				id: $id,
				data: $this->bodyParams(),
				caller: $this->callerOf(agentId: $agentId),
			)),
			failStatus: Http::STATUS_BAD_REQUEST
		);
	}//end update()

	/**
	 * List related contact moments for the same customer.
	 *
	 * @param string $id The contact moment id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function related(string $id): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse(['results' => $this->contactMomentService->related(
				id: $id,
				caller: $this->callerOf(agentId: $agentId),
			)]),
			failStatus: Http::STATUS_NOT_FOUND
		);
	}//end related()

	/**
	 * Schedule a callback.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function scheduleCallback(): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse(
				$this->callbackService->schedule(data: $this->bodyParams(), agentId: $agentId),
				Http::STATUS_CREATED
			),
			failStatus: Http::STATUS_BAD_REQUEST
		);
	}//end scheduleCallback()

	/**
	 * List callback requests (scoped to the agent unless privileged).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function indexCallbacks(): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse(['results' => $this->callbackService->list(
				filters: ['status' => $this->request->getParam('status', '')],
				caller: $this->callerOf(agentId: $agentId),
			)]),
			failStatus: Http::STATUS_BAD_REQUEST
		);
	}//end indexCallbacks()

	/**
	 * Cancel a callback request.
	 *
	 * @param string $id The callback id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-kcc-klantcontact-integratie/tasks.md#TASK-KCC-16
	 */
	public function cancelCallback(string $id): JSONResponse {
		return $this->asAgent(
			call: fn (string $agentId): JSONResponse => new JSONResponse($this->callbackService->cancel(
				id: $id,
				caller: $this->callerOf(agentId: $agentId),
			)),
			failStatus: Http::STATUS_NOT_FOUND
		);
	}//end cancelCallback()

	/**
	 * Run a call for the signed-in agent, answering a refused call with its message.
	 *
	 * @param Closure(string): JSONResponse $call       The call, given the agent's user id.
	 * @param int                          $failStatus The status of a refused call.
	 *
	 * @return JSONResponse 401 without a signed-in agent, else the call's answer or its refusal.
	 */
	private function asAgent(Closure $call, int $failStatus): JSONResponse {
		$agentId = $this->requireAgentId();
		if ($agentId === null) {
			return $this->unauthorized();
		}

		try {
			return $call($agentId);
		} catch (OCSBadRequestException $e) {
			return new JSONResponse(['error' => $e->getMessage()], $failStatus);
		} catch (Throwable $e) {
			// OpenRegister's refusal of the caller is 403, a record that breaks the schema 400.
			$refusal = $this->openRegisterRefusal(failure: $e);
			if ($refusal === null) {
				throw $e;
			}

			return $refusal;
		}
	}//end asAgent()

	/**
	 * Resolve the authenticated agent's user id, or null when unauthenticated.
	 *
	 * @return string|null The user id.
	 */
	private function requireAgentId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end requireAgentId()

	/**
	 * The agent as the KCC services see them: an administrator sees every agent's records (cross-agent view).
	 *
	 * @param string $agentId The signed-in agent's user id.
	 *
	 * @return KccCaller
	 */
	private function callerOf(string $agentId): KccCaller {
		return new KccCaller(agentId: $agentId, seesEveryAgent: $this->groupManager->isAdmin($agentId));
	}//end callerOf()
}//end class
