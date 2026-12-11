<?php

/**
 * The business rules a ZGW write is asked about, and the answer when they refuse it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\ZgwWriteCheck;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Asks the business rules about a create, update or delete, and answers a refusal.
 *
 * The validation error body is asked of the ZGW service, so a service that
 * overrides it refuses with its own.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwWriteRules {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface     $zgw           The ZGW service: the validation error body.
	 * @param ZgwBusinessRulesService $rules         The business rules.
	 * @param object|null             $objectService OpenRegister's ObjectService, handed to the rules.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwBusinessRulesService $rules,
		private readonly ?object $objectService,
	) {
	}//end __construct()

	/**
	 * Ask the business rules about a write.
	 *
	 * @param ResourceWrite $write The write, with its body.
	 * @param RuleFlags     $flags The action and parent state flags.
	 *
	 * @return array The rule result (`valid`, `status`, `enrichedBody`, ...)
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function check(ResourceWrite $write, RuleFlags $flags): array {
		$check = new ZgwWriteCheck(zgwApi: $write->route->api, resource: $write->route->resource, action: $flags->action, body: $write->body);
		$check->existingObject      = $write->existing;
		$check->objectService       = $this->objectService;
		$check->mappingConfig       = $write->mapping;
		$check->parentCaseTypeDraft = $flags->parentCaseTypeDraft;
		$check->caseClosed          = $flags->caseClosed;
		$check->hasGeforceerd       = $flags->hasGeforceerd;

		return $this->rules->validate(write: $check);
	}//end check()

	/**
	 * The response for a business-rule refusal.
	 *
	 * @param array $ruleResult The failed rule result (`status`, `detail`, `invalidParams`)
	 *
	 * @return JSONResponse The ZGW validation error
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function refusal(array $ruleResult): JSONResponse {
		return new JSONResponse(
			data: $this->zgw->errorAnswers()->validationError(ruleResult: $ruleResult),
			statusCode: $ruleResult['status']
		);
	}//end refusal()
}//end class
