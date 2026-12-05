<?php

/**
 * The store of a validated ZGW create or update: decidiq or the mapped schema, then the notification and the answer.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Stores a validated create or update and answers it.
 *
 * A new besluit goes to decidiq when decidiq carries it (REQ-BRC-022), failing
 * closed with a 503 (REQ-PDCD-002), and an update of a besluit decidiq holds is
 * stored there (REQ-BRC-023). Everything else is saved in the mapping's
 * register and schema; a create without the keys that name a stored object.
 * The write is announced through the ZGW service and answered outbound.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwWriteStore {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw           The ZGW service: the notification and the logger.
	 * @param ZgwWriteMapping     $mapping       The inbound and outbound mapping of a write.
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Where a failure is written.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwWriteMapping $mapping,
		private readonly object $objectService,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function storeCreated(ResourceWrite $write, array $ruleResult, \Closure $decidiq): JSONResponse {
		$englishData = $this->mapping->createdData(enrichedBody: $ruleResult['enrichedBody'], mappingConfig: $write->mapping);

		$besluitStore = $decidiq();
		if ($besluitStore !== null) {
			return $this->storeInDecidiq(write: $write, store: $besluitStore, besluit: $englishData);
		}

		$object = $this->objectService->saveObject(
			object: $englishData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(
					register: $write->mapping['sourceRegister'],
					schema: $write->mapping['sourceSchema']
				))
		);

		return $this->createdAnswer(write: $write, object: $object);
	}//end storeCreated()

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
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function storeInDecidiq(ResourceWrite $write, DecidiqDecisionStore $store, array $besluit): JSONResponse {
		try {
			$object = $store->write(besluit: $besluit);
		} catch (\RuntimeException $e) {
			$this->logger->error('ZgwService: decidiq did not store the besluit', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				data: ['detail' => 'The besluit was not stored: the decision service did not accept it. '.$e->getMessage()],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return $this->createdAnswer(write: $write, object: $object);
	}//end storeInDecidiq()

	/**
	 * Announce a created object and answer it outbound.
	 *
	 * @param ResourceWrite $write  The write.
	 * @param mixed         $object The stored object
	 *
	 * @return JSONResponse The created object, 201
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function createdAnswer(ResourceWrite $write, mixed $object): JSONResponse {
		$route = $write->route;
		$outbound = $this->mapping->outboundFor(write: $write, object: $object);
		$objectUuid = $outbound['objectData']['id'] ?? ($outbound['objectData']['@self']['id'] ?? '');
		$this->zgw->notifications()->publish(
			zgwApi: $route->api,
			resource: $route->resource,
			resourceUrl: $outbound['baseUrl'] . '/' . $objectUuid,
			action: 'create'
		);

		return new JSONResponse(data: $outbound['mapped'], statusCode: Http::STATUS_CREATED);
	}//end createdAnswer()

	/**
	 * Store the data of a validated update.
	 *
	 * @param ResourceWrite              $write   The write on the stored object.
	 * @param array                      $data    The English data to save
	 * @param DecidiqBesluitRecords|null $records decidiq's besluiten when this route reads both stores, else null
	 *
	 * @return JSONResponse The updated object
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function storeUpdated(ResourceWrite $write, array $data, ?DecidiqBesluitRecords $records): JSONResponse {
		if ($records !== null && $records->find(uuid: $write->route->uuid) !== null) {
			// The besluit is held in decidiq (REQ-BRC-023): the correction is stored there.
			return $this->updatedAnswer(write: $write, object: $records->save(uuid: $write->route->uuid, besluit: $data));
		}

		$object = $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
						register: $write->mapping['sourceRegister'],
						schema: $write->mapping['sourceSchema']
					),
				uuid: $write->route->uuid
			)
		);

		return $this->updatedAnswer(write: $write, object: $object);
	}//end storeUpdated()

	/**
	 * Announce an updated object and answer it outbound.
	 *
	 * @param ResourceWrite $write  The write on the stored object.
	 * @param mixed         $object The stored object
	 *
	 * @return JSONResponse The updated object
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function updatedAnswer(ResourceWrite $write, mixed $object): JSONResponse {
		$route = $write->route;
		$outbound = $this->mapping->outboundFor(write: $write, object: $object);
		$this->zgw->notifications()->publish(
			zgwApi: $route->api,
			resource: $route->resource,
			resourceUrl: $outbound['baseUrl'] . '/' . $route->uuid,
			action: 'update'
		);

		return new JSONResponse(data: $outbound['mapped']);
	}//end updatedAnswer()
}//end class
