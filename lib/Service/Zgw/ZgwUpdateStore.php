<?php

/**
 * The store of a validated ZGW update: decidiq or the mapped schema, then the notification and the outbound answer.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Saves the data of a validated update and answers it.
 *
 * The data is saved in decidiq when it holds the besluit (REQ-BRC-023), else
 * in the mapping's register and schema. The update is announced through the
 * ZGW service and answered outbound.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZgwUpdateStore {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw           The ZGW service: the notification.
	 * @param ZgwWriteMapping     $mapping       The outbound mapping of a write.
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
	 * Store the data of a validated update.
	 *
	 * @param ResourceWrite              $write   The write on the stored object.
	 * @param array                      $data    The English data to save
	 * @param DecidiqBesluitRecords|null $records decidiq's besluiten when this route reads both stores, else null
	 *
	 * @return JSONResponse The updated object
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function store(ResourceWrite $write, array $data, ?DecidiqBesluitRecords $records): JSONResponse {
		if ($records !== null && $records->find(uuid: $write->route->uuid) !== null) {
			// The besluit is held in decidiq (REQ-BRC-023): the correction is stored there.
			return $this->answer(write: $write, object: $records->save(uuid: $write->route->uuid, besluit: $data));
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

		return $this->answer(write: $write, object: $object);
	}//end store()

	/**
	 * Announce an updated object and answer it outbound.
	 *
	 * @param ResourceWrite $write  The write on the stored object.
	 * @param mixed         $object The stored object
	 *
	 * @return JSONResponse The updated object
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function answer(ResourceWrite $write, mixed $object): JSONResponse {
		$route = $write->route;
		$outbound = $this->mapping->outboundFor(write: $write, object: $object);
		$this->zgw->publishNotification(
			zgwApi: $route->api,
			resource: $route->resource,
			resourceUrl: $outbound['baseUrl'] . '/' . $route->uuid,
			action: 'update'
		);

		return new JSONResponse(data: $outbound['mapped']);
	}//end answer()
}//end class
