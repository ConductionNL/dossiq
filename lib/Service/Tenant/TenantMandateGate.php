<?php

/**
 * Dossiq Tenant Mandate Gate
 *
 * Decides whether a user may take one action (a verb on a path) in the bound
 * organisation, for the request middleware and for a batch of entries alike.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Tenant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Tenant;

use OCA\Dossiq\Kernel\Contracts\TenantAuditLogServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuthenticationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantContextInterface;
use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Middleware\MandateDeniedException;

/**
 * The mandate-matrix decision for one verb and path, audit-logged (allow and deny).
 *
 * It also refuses an organisation that is not `active`, for a user who is not a
 * platform admin, unless the request reaches an exempt controller. The answer is
 * an exception: the caller turns it into its own response.
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */
class TenantMandateGate {
	/**
	 * Mapping of HTTP verb → matrix action key.
	 *
	 * @var array<string, string>
	 */
	private const VERB_ACTION_MAP = [
		'POST' => 'create',
		'PUT' => 'edit',
		'PATCH' => 'edit',
		'DELETE' => 'delete',
	];

	/**
	 * URL substrings that map to a status_update action.
	 *
	 * @var array<int, string>
	 */
	private const STATUS_PATH_HINTS = ['/transition', '/status'];

	/**
	 * Controllers on which an organisation that is not active is not refused.
	 *
	 * The list `TenantMiddleware` had, less the deleted tenant controller:
	 * settings and the dashboard stay
	 * reachable, and health and metrics are served by the OpenRegister AppHost
	 * engine (ADR-040), whose dispatched controller is the generic class.
	 *
	 * @var array<int, string>
	 */
	private const LIFECYCLE_EXEMPT_CONTROLLERS = [
		'OCA\Dossiq\Controller\SettingsController',
		'OCA\Dossiq\Controller\DashboardController',
		'OCA\OpenRegister\AppHost\Controller\GenericHealthController',
		'OCA\OpenRegister\AppHost\Controller\GenericMetricsController',
	];

	/**
	 * Constructor.
	 *
	 * @param TenantContextInterface               $context     Tenant context.
	 * @param TenantAuthenticationServiceInterface $authService Auth service.
	 * @param TenantServiceInterface               $tenantService Platform admin check.
	 * @param TenantAuditLogServiceInterface       $auditTrail  Writes each decision to the tenant's audit trail.
	 */
	public function __construct(
		private readonly TenantContextInterface $context,
		private readonly TenantAuthenticationServiceInterface $authService,
		private readonly TenantServiceInterface $tenantService,
		private readonly TenantAuditLogServiceInterface $auditTrail,
	) {
	}//end __construct()

	/**
	 * Allow the action, or refuse it with an exception.
	 *
	 * Nothing is checked when no organisation is bound. A path that maps to no
	 * action (a read) is not gated by the matrix.
	 *
	 * @param MandateAsk $ask The user, verb, path and controller asked about.
	 *
	 * @return void
	 *
	 * @throws MandateDeniedException When the action is denied, or the organisation is not active.
	 *
	 * @spec openspec/specs/tenant-organisation-boundary/spec.md
	 */
	public function enforce(MandateAsk $ask): void {
		if ($this->context->isBound() === false) {
			return;
		}

		$this->refuseAnOrganisationThatIsNotActive(ask: $ask);

		$action = $this->resolveAction(verb: strtoupper($ask->verb), path: $ask->path);
		if ($action === null) {
			return;
		}

		$this->decide(ask: $ask, action: $action);
	}//end enforce()

	/**
	 * Ask the mandate matrix about one action, audit-log the answer and refuse a denial.
	 *
	 * @param MandateAsk $ask    The user and path asked about.
	 * @param string     $action The matrix action key.
	 *
	 * @return void
	 *
	 * @throws MandateDeniedException When the matrix denies the action.
	 *
	 * @spec openspec/specs/tenant-organisation-boundary/spec.md
	 */
	private function decide(MandateAsk $ask, string $action): void {
		$asked    = ['tenantId' => $this->context->getTenantId(), 'userId' => $ask->userId, 'action' => $action];
		$decision = $this->authService->validateMandateMatrix(...$asked);

		$this->logDecision(asked: $asked + ['path' => $ask->path], decision: $decision);

		if ($decision['allowed'] === false) {
			throw new MandateDeniedException(message: (string)$decision['reason'], code: 403);
		}
	}//end decide()

	/**
	 * Resolve the matrix action key for a verb and path.
	 *
	 * @param string $verb HTTP verb.
	 * @param string $path Request URI.
	 *
	 * @return string|null Action or null when no mandate gate applies.
	 *
	 * @spec openspec/specs/tenant-organisation-boundary/spec.md
	 */
	public function resolveAction(string $verb, string $path): ?string {
		foreach (self::STATUS_PATH_HINTS as $hint) {
			if (str_contains($path, $hint) === true) {
				return 'status_update';
			}
		}

		return (self::VERB_ACTION_MAP[$verb] ?? null);
	}//end resolveAction()

	/**
	 * Refuse a request whose organisation is not `active` (REQ-TAO-003).
	 *
	 * For a user who is not a platform admin, on a controller outside the exempt
	 * list. The status is the stored Organisation's. An empty status reads as
	 * `active`, as OpenRegister's own serialisation reads it and as
	 * `TenantMiddleware` read it.
	 *
	 * @param MandateAsk $ask The user, path and dispatched controller (null for an entry of a batch).
	 *
	 * @return void
	 *
	 * @throws MandateDeniedException When the organisation is not active.
	 */
	private function refuseAnOrganisationThatIsNotActive(MandateAsk $ask): void {
		if (in_array($ask->controllerClass, self::LIFECYCLE_EXEMPT_CONTROLLERS, true) === true) {
			return;
		}

		if ($this->tenantService->isPlatformAdmin($ask->userId) === true) {
			return;
		}

		$status = $this->context->getStatus();
		if ($status === '' || $status === 'active') {
			return;
		}

		// On the tenant's audit trail, not only in the log: a refused request
		// is a decision, the same as a mandate decision.
		$this->auditTrail->emit(
			[
				'action' => 'organisation.refused.'.$status,
				'actor' => $ask->userId,
				'resource' => $ask->path,
				'tenantId' => $this->context->getTenantId(),
			]
		);

		throw (new MandateDeniedException(message: 'Organisation is '.$status, code: 403))->withLifecycleStatus(status: $status);
	}//end refuseAnOrganisationThatIsNotActive()

	/**
	 * Audit-log a mandate decision (allow + deny).
	 *
	 * The decision becomes a row on OpenRegister's audit trail of the tenant's
	 * anchor (REQ-TOO-006), written by `TenantAuditTrailService`, which writes
	 * no row and logs an error when the tenant has no anchor, and mirrors
	 * every entry to the log as a `Dossiq AUDIT` line for the SIEM stream.
	 *
	 * @param array{tenantId:string,userId:string,action:string,path:string} $asked    Tenant UUID, NC user ID, action and request URI.
	 * @param array{allowed:bool,reason:string}                              $decision Decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-organisation-boundary/spec.md
	 */
	private function logDecision(array $asked, array $decision): void {
		$outcome = 'denied';
		if ($decision['allowed'] === true) {
			$outcome = 'allowed';
		}

		$this->auditTrail->emit(
			[
				'action' => 'mandate.'.$asked['action'].'.'.$outcome,
				'actor' => $asked['userId'],
				'resource' => $asked['path'].' ('.(string)$decision['reason'].')',
				'tenantId' => $asked['tenantId'],
			]
		);
	}//end logDecision()
}//end class
