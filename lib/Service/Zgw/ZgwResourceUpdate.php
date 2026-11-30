<?php

/**
 * The update of one stored object of a ZGW resource: rules, inbound mapping, patch merge, store and notification.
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

use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Updates (PUT) or patches (PATCH) one stored object of a ZGW resource.
 *
 * The request body is read and the business rules asked; a refusal is their
 * validation error. The accepted body is mapped inbound (merged over the
 * stored object for a patch) and handed to the update store. Any failure is
 * logged and answered 400.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZgwResourceUpdate {

	/**
	 * Constructor.
	 *
	 * @param ZgwService      $zgw           The ZGW service: the request body.
	 * @param ZgwWriteRules   $rules         The business rules of a write.
	 * @param ZgwWriteMapping $mapping       The inbound mapping of a write.
	 * @param ZgwUpdateStore  $store         Saves the update and answers it.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwService $zgw,
		private readonly ZgwWriteRules $rules,
		private readonly ZgwWriteMapping $mapping,
		private readonly ZgwUpdateStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function update(ResourceWrite $draft, RuleFlags $flags, \Closure $records): JSONResponse {
		$route = $draft->route;
		try {
			$write = $draft->withBody(body: $this->zgw->getRequestBody(request: $route->request));
			$ruleResult = $this->rules->check(write: $write, flags: $flags);
			if ($ruleResult['valid'] === false) {
				return $this->rules->refusal(ruleResult: $ruleResult);
			}

			$data = $this->updatedData(write: $write, ruleResult: $ruleResult + ['patch' => $flags->isPatch()]);
			return $this->store->store(write: $write, data: $data, records: $records());
		} catch (\Throwable $e) {
			return $this->updateFailure(route: $route, error: $e);
		}//end try
	}//end update()

	/**
	 * Log a failed update and answer it as a bad request.
	 *
	 * @param ResourceRoute $route The route, with the object id.
	 * @param \Throwable    $error The failure
	 *
	 * @return JSONResponse The 400 answer with the failure message
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function updateFailure(ResourceRoute $route, \Throwable $error): JSONResponse {
		$this->logger->error(
			'ZGW update error (' . $route->objectLabel() . '): ' . $error->getMessage(),
			['exception' => $error, 'trace' => $error->getTraceAsString()]
		);
		return new JSONResponse(data: ['detail' => $error->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
	}//end updateFailure()

	/**
	 * The English data an update stores: mapped, merged over the stored object for a patch.
	 *
	 * @param ResourceWrite $write      The write, with its body and stored object.
	 * @param array         $ruleResult The rule result, plus `patch` for a partial update.
	 *
	 * @return array The data to save
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function updatedData(ResourceWrite $write, array $ruleResult): array {
		// Map to English; direct OpenRegister fields bypass the Twig inbound mapping.
		$inbound = $this->mapping->mapInbound(enrichedBody: $ruleResult['enrichedBody'], mappingConfig: $write->mapping);
		$englishData = $inbound['data'];
		$englishData['id'] = $write->route->uuid;

		// For partial updates (PATCH), merge with the existing object read above.
		if ($ruleResult['patch'] === true) {
			$englishData = (new ZgwPatchMerger())->merge(
				existingData: $write->existing,
				body: $write->body,
				englishData: $englishData,
				mappingConfig: $write->mapping
			);
		}

		// Apply _directFields after PATCH merge to ensure they override correctly.
		if (empty($inbound['directFields']) === false) {
			$englishData = array_merge($englishData, $inbound['directFields']);
		}

		return $englishData;
	}//end updatedData()
}//end class
