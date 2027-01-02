<?php

/**
 * Dossiq Mandate Validation Middleware
 *
 * Blocks mandate-requiring requests (edit, status_update, delete, create)
 * when the user's mandate-matrix entry does not authorise the action.
 *
 * @category Middleware
 * @package  OCA\Dossiq\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Middleware;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\TenantAuditLogServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuthenticationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantContextInterface;
use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Service\Tenant\TenantMandateGate;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\IUserSession;
use Override;

/**
 * Mandate-matrix middleware. Audit-logs every decision (allow + deny).
 *
 * It also refuses, with 403, a request whose organisation is not `active`.
 * That check was `TenantMiddleware`'s, the only thing refusing a suspended
 * organisation on dossiq's routes; OpenRegister's `TenantQuotaMiddleware`
 * makes it on OpenRegister's routes only. It moved here when the active
 * tenant became OpenRegister's active organisation (Q3, Ruben 2026-10-08).
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
 */
class MandateValidationMiddleware extends Middleware {
	/**
	 * The mandate decision the request and a batch entry share.
	 *
	 * @var TenantMandateGate
	 */
	private readonly TenantMandateGate $gate;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param IUserSession $userSession User session.
	 * @param TenantContextInterface $context Tenant context.
	 * @param TenantAuthenticationServiceInterface $authService Auth service.
	 * @param TenantServiceInterface $tenantService Platform admin check.
	 * @param TenantAuditLogServiceInterface $auditTrail Writes each decision to the tenant's audit trail.
	 * @param TenantMandateGate|null $gate The decision, built from the services above when not given.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
		private readonly TenantContextInterface $context,
		private readonly TenantAuthenticationServiceInterface $authService,
		private readonly TenantServiceInterface $tenantService,
		private readonly TenantAuditLogServiceInterface $auditTrail,
		?TenantMandateGate $gate = null,
	) {
		$this->gate = ($gate ?? $this->defaultGate());
	}//end __construct()

	/**
	 * The mandate gate over this middleware's own tenant services, used when none is injected.
	 *
	 * @return TenantMandateGate The gate.
	 */
	private function defaultGate(): TenantMandateGate {
		return new TenantMandateGate(
			context: $this->context,
			authService: $this->authService,
			tenantService: $this->tenantService,
			auditTrail: $this->auditTrail
		);
	}//end defaultGate()

	/**
	 * Enforce the mandate matrix for the bound tenant before the controller runs.
	 *
	 * @param \OCP\AppFramework\Controller $controller Controller.
	 * @param string $methodName Method name.
	 *
	 * @return void
	 *
	 * @throws MandateDeniedException When the action is denied, or the organisation is not active.
	 *
	 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
	 * @spec openspec/specs/tenant-organisation-boundary/spec.md
	 */
	#[Override]
	public function beforeController($controller, $methodName): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$this->gate->enforce(
			userId: $user->getUID(),
			verb: $this->request->getMethod(),
			path: $this->request->getRequestUri(),
			controllerClass: get_class($controller)
		);
	}//end beforeController()

	/**
	 * Translate a mandate denial to 403, and a mandate check that could not run
	 * to the status its refusal carries.
	 *
	 * @param \OCP\AppFramework\Controller $controller Controller.
	 * @param string $methodName Method name.
	 * @param \Exception $exception Exception.
	 *
	 * @return \OCP\AppFramework\Http\Response
	 *
	 * @throws \Exception When not owned by this middleware.
	 *
	 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
	 */
	#[Override]
	public function afterException($controller, $methodName, \Exception $exception): \OCP\AppFramework\Http\Response {
		if ($exception instanceof MandateDeniedException) {
			return $this->deniedResponse(exception: $exception);
		}

		// A mandate check that could not run is not a denial. It used to leave
		// here as 403 "No active mandate matrix for tenant", which reads as a
		// decision about the caller rather than a failure of the store.
		if ($exception instanceof RefusedException) {
			return $this->refusedResponse(exception: $exception);
		}

		throw $exception;
	}//end afterException()

	/**
	 * The 403 answer for a denied mandate, with the organisation's status when it is the reason.
	 *
	 * @param MandateDeniedException $exception The denial.
	 *
	 * @return JSONResponse The answer.
	 */
	private function deniedResponse(MandateDeniedException $exception): JSONResponse {
		$answer = ['success' => false, 'error' => $exception->getMessage()];
		if ($exception->getLifecycleStatus() !== '') {
			$answer['status'] = $exception->getLifecycleStatus();
		}

		return new JSONResponse($answer, 403);
	}//end deniedResponse()

	/**
	 * The answer for a mandate check that could not run.
	 *
	 * @param RefusedException $exception The refusal.
	 *
	 * @return JSONResponse The answer, with the refusal's own status.
	 */
	private function refusedResponse(RefusedException $exception): JSONResponse {
		return new JSONResponse(
			[
				'success' => false,
				'message' => $exception->getSentence(),
				'error' => $exception->getRule(),
				'code' => $exception->getMessage(),
			],
			$exception->getStatus()
		);
	}//end refusedResponse()

	/**
	 * Resolve the matrix action key for the request.
	 *
	 * @param string $verb HTTP verb.
	 * @param string $path Request URI.
	 *
	 * @return string|null Action or null when no mandate gate applies.
	 *
	 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-06-mandate-validation/tasks.md
	 */
	public function resolveAction(string $verb, string $path): ?string {
		return $this->gate->resolveAction(verb: $verb, path: $path);
	}//end resolveAction()
}//end class
