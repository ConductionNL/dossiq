<?php

/**
 * The checks and the creation behind the AC applicatie writes: client
 * verification, scope validation, the body refusal (superuser escalation and
 * the AC business rules) and the creation of the applicatie's consumer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\IRequest;
use OCP\IL10N;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;

/**
 * Verifies the AC caller, validates its scope and the body, and creates applicaties.
 *
 * @spec openspec/specs/zgw-autorisaties-api/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class AutorisatieHandler {
	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IL10N               $l10n       Translates the AC business-rule reasons.
	 * @param IRequest            $request    The request being answered.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Client verification: refuse a caller whose bearer token is not a valid ZGW consumer token.
	 *
	 * @return JSONResponse|null The refusal, or null when the token verifies
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function verifyClient(): ?JSONResponse {
		return $this->zgwService->callerAuth()->refusal($this->request);
	}//end verifyClient()

	/**
	 * Scope validation: refuse a caller that is not a ZGW consumer holding the given ac.* scope.
	 *
	 * THE CREDENTIAL THESE ENDPOINTS AUTHENTICATE WITH is the ZGW consumer's
	 * JSON Web Token, presented as `Authorization: Bearer <token>`. The writes
	 * are public pages because a ZGW consumer has no Nextcloud session, so this
	 * check is the only thing between a caller and the credentials every other
	 * ZGW call authenticates with.
	 *
	 * @param string $scope The ac.* scope this action requires
	 * @param string $title The ZGW error title for this action
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may proceed
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function requireScope(string $scope, string $title): ?JSONResponse {
		$presentedToken = str_replace('Bearer ', '', $this->request->getHeader('Authorization'));

		$authError = $this->verifyClient();
		if ($authError !== null) {
			return $authError;
		}

		if ($this->zgwService->callerAuth()->hasScope($this->request, 'ac', $scope) === true) {
			return null;
		}

		$directory = new ApplicatieDirectory(consumerMapper: $this->zgwService->callerAuth()->consumers());

		return new JSONResponse(
			data: [
				'type' => 'PermissionDenied',
				'code' => 'permission_denied',
				'title' => $title,
				'status' => Http::STATUS_FORBIDDEN,
				'detail' => sprintf(
					'Consumer %s heeft scope %s niet.',
					$directory->clientIdOf(presentedToken: $presentedToken),
					$scope
				),
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end requireScope()

	/**
	 * Refuse a body that may not be applied: superuser escalation first, then the AC rules.
	 *
	 * The applicatie being updated is excluded from the clientId uniqueness
	 * check, so keeping its own clientIds is not a conflict.
	 *
	 * @param array       $body        The request body
	 * @param string|null $excludeUuid The applicatie being updated, null on create
	 *
	 * @return JSONResponse|null The refusal, or null when the body may be applied
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function refuseBody(array $body, ?string $excludeUuid = null): ?JSONResponse {
		return ($this->refuseSuperuserEscalation(body: $body) ?? $this->rules()->validateApplicatieBody(body: $body, excludeUuid: $excludeUuid));
	}//end refuseBody()

	/**
	 * Autorisatie creation: store a validated applicatie body as a new consumer.
	 *
	 * @param array $body The request body, already accepted by refuseBody()
	 *
	 * @return object The created consumer entity
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createAutorisatie(array $body): object {
		$consumerData = (new ApplicatieRepresentation())->toConsumer(body: $body);

		return $this->zgwService->callerAuth()->consumers()->createFromArray(object: $consumerData);
	}//end createAutorisatie()

	/**
	 * Refuse heeftAlleAutorisaties=true from a caller without the ac.superuser scope.
	 *
	 * @param array $body The request body
	 *
	 * @return JSONResponse|null The 403 refusal, or null when the body may be applied
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function refuseSuperuserEscalation(array $body): ?JSONResponse {
		if (($body['heeftAlleAutorisaties'] ?? false) !== true
			|| $this->zgwService->callerAuth()->hasScope($this->request, 'ac', 'ac.superuser') === true
		) {
			return null;
		}

		return $this->rules()->invalidParams(
			params: [
				[
					'name' => 'heeftAlleAutorisaties',
					'code' => 'permission_denied',
					'reason' => 'Alleen superuser-consumers mogen heeftAlleAutorisaties op true zetten.',
				],
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end refuseSuperuserEscalation()

	/**
	 * The AC business rules an applicatie body is validated against.
	 *
	 * @return ApplicatieRules
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function rules(): ApplicatieRules {
		return new ApplicatieRules(zgwService: $this->zgwService, l10n: $this->l10n);
	}//end rules()
}//end class
