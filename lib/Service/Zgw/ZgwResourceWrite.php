<?php

/**
 * The create and update of one object of a ZGW resource: the request body, the rules and the failure answers.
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

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Creates (POST), updates (PUT) or patches (PATCH) one object of a ZGW resource.
 *
 * The request body is read and the business rules asked; a refusal is their
 * validation error. An accepted create is handed to the write store as it is,
 * an accepted update first mapped inbound (merged over the stored object for a
 * patch). A failing create is logged as `ZGW create error` and a failing update
 * as `ZGW update error (…)`; both are answered 400 with the failure message.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwResourceWrite {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw     The ZGW service: the request body and the logger.
	 * @param ZgwWriteRules       $rules   The business rules of a write.
	 * @param ZgwWriteMapping     $mapping The inbound mapping of an update.
	 * @param ZgwWriteStore       $store   Stores the write and answers it.
	 * @param LoggerInterface $logger Where a failure is written.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwWriteRules $rules,
		private readonly ZgwWriteMapping $mapping,
		private readonly ZgwWriteStore $store,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function create(ResourceWrite $draft, RuleFlags $flags, \Closure $decidiq): JSONResponse {
		try {
			$accepted = $this->accepted(draft: $draft, flags: $flags);
			if ($accepted instanceof JSONResponse) {
				return $accepted;
			}

			return $this->store->storeCreated(write: $accepted['write'], ruleResult: $accepted['ruleResult'], decidiq: $decidiq);
		} catch (\Throwable $e) {
			$this->logger->error('ZGW create error: ' . $e->getMessage(), ['exception' => $e]);
			return new JSONResponse(data: ['detail' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}//end try
	}//end create()

	/**
	 * Validate, store and announce an update of a stored object.
	 *
	 * @param ResourceWrite $draft   The write on the stored object, before its body is read.
	 * @param RuleFlags     $flags   The action (update or patch) and parent state flags.
	 * @param \Closure      $records Answers decidiq's besluiten when this route reads both stores, else null;
	 *                               asked when the update is stored, inside the update's failure handling.
	 *
	 * @return JSONResponse The updated object, or the refusal
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function update(ResourceWrite $draft, RuleFlags $flags, \Closure $records): JSONResponse {
		try {
			$accepted = $this->accepted(draft: $draft, flags: $flags);
			if ($accepted instanceof JSONResponse) {
				return $accepted;
			}

			$write = $accepted['write'];
			$data  = $this->mapping->updatedData(write: $write, ruleResult: $accepted['ruleResult'] + ['patch' => $flags->isPatch()]);
			return $this->store->storeUpdated(write: $write, data: $data, records: $records());
		} catch (\Throwable $e) {
			$this->logger->error(
				'ZGW update error (' . $draft->route->objectLabel() . '): ' . $e->getMessage(),
				['exception' => $e, 'trace' => $e->getTraceAsString()]
			);
			return new JSONResponse(data: ['detail' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}//end try
	}//end update()

	/**
	 * Read the request body into the write and ask the business rules about it.
	 *
	 * @param ResourceWrite $draft The write, before its body is read.
	 * @param RuleFlags     $flags The action and parent state flags.
	 *
	 * @return array{write: ResourceWrite, ruleResult: array}|JSONResponse The write with its body and the passed
	 *                                                                     rule result, or the refusal
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function accepted(ResourceWrite $draft, RuleFlags $flags): array|JSONResponse {
		$write      = $draft->withBody(body: $this->zgw->requestParts()->body(request: $draft->route->request));
		$ruleResult = $this->rules->check(write: $write, flags: $flags);
		if ($ruleResult['valid'] === false) {
			return $this->rules->refusal(ruleResult: $ruleResult);
		}

		return ['write' => $write, 'ruleResult' => $ruleResult];
	}//end accepted()
}//end class
