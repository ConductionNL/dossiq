<?php

/**
 * Dossiq AccruingAmountController.
 *
 * REST surface for an accruing amount: its state, settling it when the
 * decision is filed, and the objection against it. Defers all business logic
 * to {@see AccruingAmountSettler} and {@see AmountObjectionService}
 * (ADR-022).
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\AnswersRefusedSteps;
use OCA\Dossiq\Controller\Support\ReadsJsonRequests;
use OCA\Dossiq\Kernel\Contracts\AccruingAmountSettlerInterface;
use OCA\Dossiq\Kernel\Contracts\AmountObjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

/**
 * REST surface for an accruing amount and the objection against it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/authz-bypass-fixes/spec.md
 */
class AccruingAmountController extends Controller {
	use AnswersRefusedSteps;
	use ReadsJsonRequests;

	/**
	 * Constructor.
	 *
	 * @param string $appName App id.
	 * @param IRequest $request Request.
	 * @param AccruingAmountSettlerInterface $settler Stops the stored accrual and locks the amount.
	 * @param AmountObjectionServiceInterface $objection Objection service.
	 * @param SettingsServiceInterface $settings Settings.
	 * @param IUserSession $userSession User session.
	 * @param CaseAccessQuestionInterface $caseAccess Per-case authorization guard.
	 * @param OwningCaseResolverInterface $owningCase Resolves a berekening's owning case.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly AccruingAmountSettlerInterface $settler,
		private readonly AmountObjectionServiceInterface $objection,
		private readonly SettingsServiceInterface $settings,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccess,
		private readonly OwningCaseResolverInterface $owningCase,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Per-object authorization guard for an accruing amount.
	 *
	 * Replaces the former `ensureAuthenticated()`, which was documented as a
	 * "per-object authorization guard" and has never been one: it established
	 * that somebody was logged in and nothing else. Every method here is
	 * `@NoAdminRequired`, so that admitted any authenticated account to any
	 * berekening.
	 *
	 * A berekening has no owner field of its own. It belongs to a case through
	 * `termijnInstance` -> `zaak`, so the decision is delegated to
	 * {@see CaseAccessQuestion} on the owning case, exactly as the other
	 * case-scoped surfaces in this app do.
	 *
	 * Fails closed at every branch: an unresolvable chain, an absent
	 * OpenRegister, or an unconfigured schema all DENY. A berekening whose
	 * owning case cannot be established is not a berekening anyone may act on.
	 *
	 * @param string $calculationId The accruing amount UUID.
	 * @param bool $mutation True for write verbs, false for reads.
	 *
	 * @return JSONResponse|null A refusal, or null when access is granted.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function denyUnlessMayAccess(string $calculationId, bool $mutation): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_FORBIDDEN);
		}

		$caseId = $this->owningCase->resolveVia(
			objectId: $calculationId,
			schemaKey: 'accruing_amount_schema',
			linkField: 'deadlineInstance',
			viaSchemaKey: 'termijn_instance_schema',
			caseField: 'case'
		);

		if ($caseId !== null
			&& $this->mayAccessCase(caseId: $caseId, user: $user, mutation: $mutation) === true
		) {
			return null;
		}

		if ($caseId === null && $this->stored(id: $calculationId) === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(
			['message' => 'Not authorized for accruing amount ' . $calculationId],
			Http::STATUS_FORBIDDEN
		);
	}//end denyUnlessMayAccess()

	/**
	 * Apply the verb-appropriate case check.
	 *
	 * Writes need mutation access; reads take the slightly wider read access
	 * that also honours the `assignees` array. Kept separate so the read check
	 * is never consulted on a write verb.
	 *
	 * @param string $caseId The owning case UUID.
	 * @param IUser $user The authenticated user.
	 * @param bool $mutation True for write verbs, false for reads.
	 *
	 * @return bool True when the user may proceed.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function mayAccessCase(string $caseId, IUser $user, bool $mutation): bool {
		if ($mutation === true) {
			return $this->caseAccess->allowsHandle(caseId: $caseId, user: $user);
		}

		return $this->caseAccess->allowsRead(caseId: $caseId, user: $user);
	}//end mayAccessCase()

	/**
	 * Get an accruing amount by id.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function show(string $id): JSONResponse {
		$denied = $this->denyUnlessMayAccess(calculationId: $id, mutation: false);
		if ($denied !== null) {
			return $denied;
		}

		$objectService = $this->settings->getObjectService();
		$register = (string)$this->settings->getConfigValue('register');
		$schema = (string)$this->settings->getConfigValue('accruing_amount_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return new JSONResponse(['message' => 'Service unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$calculation = $this->stored(id: $id);
		if ($calculation === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($calculation);
	}//end show()

	/**
	 * The stored accruing amount, or null when there is none (or the store is not configured).
	 *
	 * @param string $id The accruing amount id.
	 *
	 * @return array<string, mixed>|null The amount.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function stored(string $id): ?array {
		$objectService = $this->settings->getObjectService();
		$register = (string)$this->settings->getConfigValue('register');
		$schema = (string)$this->settings->getConfigValue('accruing_amount_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			$row = $objectService->find($id, new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			return null;
		}

		return $this->normalise(value: $row);
	}//end stored()

	/**
	 * Normalise an OpenRegister result into a plain array.
	 *
	 * `ObjectService::find()` is declared `: ?ObjectEntity` and never returns an
	 * array, so the previous `is_array($row) === false` test was true for every
	 * existing berekening and `show()` answered 404 to everyone, its own case
	 * assignee included. Normalise instead of testing.
	 *
	 * `is_callable()` rather than `method_exists()`: ObjectEntity reaches
	 * several accessors through `Entity::__call()`, for which `method_exists()`
	 * is false.
	 *
	 * @param mixed $value The value returned by ObjectService.
	 *
	 * @return array<string, mixed>|null The array form, or null when absent.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	private function normalise(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		if (is_object($value) === false || is_callable([$value, 'jsonSerialize']) === false) {
			return null;
		}

		$serialised = $value->jsonSerialize();
		if (is_array($serialised) === false) {
			return null;
		}

		return $serialised;
	}//end normalise()

	/**
	 * Settle the amount because the decision was filed: it stops accruing and is locked.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function settle(string $id): JSONResponse {
		$denied = $this->denyUnlessMayAccess(calculationId: $id, mutation: true);
		if ($denied !== null) {
			return $denied;
		}

		return $this->refusable(step: function () use ($id): JSONResponse {
			$row = $this->settler->settle(schemaConfigKey: 'accruing_amount_schema', id: $id, status: 'gestopt-wegens-decision');
			if ($row === null) {
				return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse($row);
		});
	}//end settle()

	/**
	 * Register an objection against the amount.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function objection(string $id): JSONResponse {
		$denied = $this->denyUnlessMayAccess(calculationId: $id, mutation: true);
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->jsonBody();
		$basis = (string)($body['basis'] ?? 'AWB 7:1');
		$rationale = (string)($body['rationale'] ?? '');

		return $this->refusableOrBadRequest(
			step: fn (): JSONResponse => new JSONResponse($this->objection->registerObjection($id, $basis, $rationale))
		);
	}//end objection()

	/**
	 * Resolve the objection with a reconsidered amount.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-10-bezwaar-rest-api/tasks.md
	 */
	public function reconsider(string $id): JSONResponse {
		$denied = $this->denyUnlessMayAccess(calculationId: $id, mutation: true);
		if ($denied !== null) {
			return $denied;
		}

		$body = $this->jsonBody();
		$newAmount = (int)($body['newBedragCents'] ?? -1);
		$basis = (string)($body['basis'] ?? 'AWB 7:11');
		if ($newAmount < 0) {
			return new JSONResponse(['message' => 'newBedragCents required and must be >= 0'], Http::STATUS_BAD_REQUEST);
		}

		return $this->refusableOrBadRequest(
			step: fn (): JSONResponse => new JSONResponse($this->objection->resolveObjection($id, $newAmount, $basis))
		);
	}//end reconsider()

	/**
	 * Deprecated alias of /api/accruing-amounts/{id}, kept for clients of the old URL.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-003)
	 *
	 * @contract exclude Deprecated path alias for show(); behaviour covered by the show() tests.
	 */
	public function showLegacyPath(string $id): JSONResponse {
		return $this->show(id: $id);
	}//end showLegacyPath()

	/**
	 * Deprecated alias of /api/accruing-amounts/{id}/settle, kept for clients of the old URL.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-003)
	 *
	 * @contract exclude Deprecated path alias for settle(); behaviour covered by the settle() tests.
	 */
	public function settleLegacyPath(string $id): JSONResponse {
		return $this->settle(id: $id);
	}//end settleLegacyPath()

	/**
	 * Deprecated alias of /api/accruing-amounts/{id}/objection, kept for clients of the old URL.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-003)
	 *
	 * @contract exclude Deprecated path alias for objection(); behaviour covered by the objection() tests.
	 */
	public function objectionLegacyPath(string $id): JSONResponse {
		return $this->objection(id: $id);
	}//end objectionLegacyPath()

	/**
	 * Deprecated alias of /api/accruing-amounts/{id}/objection/reconsider, kept for clients of the old URL.
	 *
	 * @param string $id Id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-003)
	 *
	 * @contract exclude Deprecated path alias for reconsider(); behaviour covered by the reconsider() tests.
	 */
	public function reconsiderLegacyPath(string $id): JSONResponse {
		return $this->reconsider(id: $id);
	}//end reconsiderLegacyPath()
}//end class
