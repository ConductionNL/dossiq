<?php

/**
 * The store of a validated ZGW create: decidiq or the mapped schema, then the notification and the outbound answer.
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
use OCA\Dossiq\Service\Support\CallerIdentity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Maps a validated create inbound, stores it and answers it.
 *
 * A new besluit goes to decidiq when decidiq carries it (REQ-BRC-022), failing
 * closed with a 503 (REQ-PDCD-002); everything else is saved in the mapping's
 * register and schema, without the keys that name a stored object. The create
 * is announced through the ZGW service and answered outbound with a 201.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZgwCreateStore {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw           The ZGW service: the notification and the logger.
	 * @param ZgwWriteMapping     $mapping       The inbound and outbound mapping of a write.
	 * @param object              $objectService OpenRegister's ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwWriteMapping $mapping,
		private readonly object $objectService,
	) {
	}//end __construct()

	/**
	 * Map a validated create inbound and store it.
	 *
	 * @param ResourceWrite $write      The write, with its body.
	 * @param array         $ruleResult The passed rule result (`enrichedBody`)
	 * @param \Closure      $decidiq    Answers the decidiq store for a new besluit, else null
	 *
	 * @return JSONResponse The created object
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function store(ResourceWrite $write, array $ruleResult, \Closure $decidiq): JSONResponse {
		// Map to English; direct OpenRegister fields (array fields like documentTypes/caseTypes
		// that Twig cannot handle) bypass the inbound mapping.
		$englishData = $this->mapping->mapInbound(enrichedBody: $ruleResult['enrichedBody'], mappingConfig: $write->mapping)['data'];

		$besluitStore = $decidiq();
		if ($besluitStore !== null) {
			return $this->storeInDecidiq(write: $write, store: $besluitStore, besluit: array_diff_key($englishData, CallerIdentity::KEYS));
		}

		// `_directFields` reach the payload unmapped, so a create drops the keys that name a stored object.
		$object = $this->objectService->saveObject(
			object: array_diff_key($englishData, CallerIdentity::KEYS),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: $write->mapping['sourceRegister'],
					schema: $write->mapping['sourceSchema']
				))
		);

		return $this->answer(write: $write, object: $object);
	}//end store()

	/**
	 * Store a new besluit in decidiq through the decision seam and answer it outbound.
	 *
	 * Fails closed (REQ-PDCD-002): a refused or unanswered delegation answers 503
	 * and nothing is written to the local schema.
	 *
	 * @param ResourceWrite        $write   The write.
	 * @param DecidiqDecisionStore  $store   The decidiq store.
	 * @param array<string, mixed> $besluit The besluit, after the inbound mapping.
	 *
	 * @return JSONResponse The created besluit, 201, or the 503 refusal
	 *
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function storeInDecidiq(ResourceWrite $write, DecidiqDecisionStore $store, array $besluit): JSONResponse {
		try {
			$object = $store->write(besluit: $besluit);
		} catch (\RuntimeException $e) {
			$this->zgw->getLogger()->error('ZgwService: decidiq did not store the besluit', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				data: ['detail' => 'The besluit was not stored: the decision service did not accept it. '.$e->getMessage()],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return $this->answer(write: $write, object: $object);
	}//end storeInDecidiq()

	/**
	 * Announce a created object and answer it outbound.
	 *
	 * @param ResourceWrite $write  The write.
	 * @param mixed         $object The stored object
	 *
	 * @return JSONResponse The created object, 201
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function answer(ResourceWrite $write, mixed $object): JSONResponse {
		$route = $write->route;
		$outbound = $this->mapping->outboundFor(write: $write, object: $object);
		$objectUuid = $outbound['objectData']['id'] ?? ($outbound['objectData']['@self']['id'] ?? '');
		$this->zgw->publishNotification(
			zgwApi: $route->api,
			resource: $route->resource,
			resourceUrl: $outbound['baseUrl'] . '/' . $objectUuid,
			action: 'create'
		);

		return new JSONResponse(data: $outbound['mapped'], statusCode: Http::STATUS_CREATED);
	}//end answer()
}//end class
