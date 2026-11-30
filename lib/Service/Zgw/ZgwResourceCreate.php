<?php

/**
 * The create of one object of a ZGW resource: the request body, the rules and the failure answer.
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
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Creates (POST) one object of a ZGW resource.
 *
 * The request body is read and the business rules asked; a refusal is their
 * validation error. The accepted body is handed to the create store. Any
 * failure is logged as `ZGW create error` and answered 400.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZgwResourceCreate {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw   The ZGW service: the request body and the logger.
	 * @param ZgwWriteRules       $rules The business rules of a write.
	 * @param ZgwCreateStore      $store Stores the new object and answers it.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwWriteRules $rules,
		private readonly ZgwCreateStore $store,
	) {
	}//end __construct()

	/**
	 * Validate, store and announce a new object.
	 *
	 * @param ResourceWrite $draft   The write, before its body is read.
	 * @param RuleFlags     $flags   The action and parent state flags.
	 * @param \Closure      $decidiq Answers the decidiq store when this route writes a new besluit and decidiq
	 *                               carries it, else null; asked when the object is stored, inside the create's
	 *                               failure handling.
	 *
	 * @return JSONResponse The created object, or the refusal
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function create(ResourceWrite $draft, RuleFlags $flags, \Closure $decidiq): JSONResponse {
		$route = $draft->route;
		try {
			$write = $draft->withBody(body: $this->zgw->getRequestBody(request: $route->request));
			$ruleResult = $this->rules->check(write: $write, flags: $flags);
			if ($ruleResult['valid'] === false) {
				return $this->rules->refusal(ruleResult: $ruleResult);
			}

			return $this->store->store(write: $write, ruleResult: $ruleResult, decidiq: $decidiq);
		} catch (\Throwable $e) {
			$this->zgw->getLogger()->error('ZGW create error: ' . $e->getMessage(), ['exception' => $e]);
			return new JSONResponse(data: ['detail' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}//end try
	}//end create()
}//end class
