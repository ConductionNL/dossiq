<?php

/**
 * One object of a ZGW resource: the read, the not-found and failure answers, and the outbound mapping.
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

use OCA\Dossiq\Service\ZgwService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Shows one stored object of a ZGW resource over OpenRegister's object store.
 *
 * The object is read from decidiq first when the service hands over its
 * records (REQ-BRC-023), else from the mapping's register and schema. A
 * failing read is the ZGW service's store failure answer for `ZGW show`,
 * nothing stored is its 404, and a mapping that fails is a 404 with the
 * error logged. The base URL and the mapping are asked of the ZGW service,
 * so a service that overrides them shows with its own.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwResourceShow {

	/**
	 * Constructor.
	 *
	 * @param ZgwService      $zgw           The ZGW service: failure answers, base URL and outbound mapping.
	 * @param object          $objectService OpenRegister's ObjectService.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwService $zgw,
		private readonly object $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read and map the stored object a route names, or answer why it cannot be shown.
	 *
	 * @param ResourceRoute              $route         The route, with the object id.
	 * @param array                      $mappingConfig The mapping configuration
	 * @param DecidiqBesluitRecords|null $records       decidiq's besluiten when this route reads both stores, else null
	 *
	 * @return JSONResponse The mapped object, or the 404 or store failure answer
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function show(ResourceRoute $route, array $mappingConfig, ?DecidiqBesluitRecords $records): JSONResponse {
		$object = $this->findShown(route: $route, mappingConfig: $mappingConfig, records: $records);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		try {
			return $this->showMapped(route: $route, mappingConfig: $mappingConfig, object: $object);
		} catch (\Throwable $e) {
			$this->logger->error('ZGW show error: ' . $e->getMessage(), ['exception' => $e]);
			return new JSONResponse(data: ['detail' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		}//end try
	}//end show()

	/**
	 * The stored object a show reads, or the answer when it cannot be read or does not exist.
	 *
	 * @param ResourceRoute              $route         The route, with the object id.
	 * @param array                      $mappingConfig The mapping configuration
	 * @param DecidiqBesluitRecords|null $records       decidiq's besluiten, or null to read the mapped schema alone
	 *
	 * @return mixed The stored object, or the store failure or 404 answer
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function findShown(ResourceRoute $route, array $mappingConfig, ?DecidiqBesluitRecords $records): mixed {
		try {
			$object = $records?->find(uuid: $route->uuid);
			$object ??= $this->objectService->find(
				id: $route->uuid,
				options: new ObjectFindOptions(
					register: $mappingConfig['sourceRegister'],
					schema: $mappingConfig['sourceSchema']
				)
			);
		} catch (\Throwable $e) {
			return $this->zgw->errorAnswers()->storeFailure(error: $e, operation: 'ZGW show', object: $route->objectLabel());
		}

		if ($object === null) {
			return $this->zgw->errorAnswers()->notFound();
		}

		return $object;
	}//end findShown()

	/**
	 * Map one stored object outbound.
	 *
	 * @param ResourceRoute $route         The request, API group and resource
	 * @param array         $mappingConfig The mapping configuration
	 * @param mixed         $object        The stored object
	 *
	 * @return JSONResponse The mapped object
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function showMapped(ResourceRoute $route, array $mappingConfig, mixed $object): JSONResponse {
		$baseUrl = $this->zgw->requestParts()->baseUrl(request: $route->request, zgwApi: $route->api, resource: $route->resource);
		$outboundMapping = $this->zgw->fieldMapping()->outboundEntity(mappingConfig: $mappingConfig);

		$objectData = $object;
		if (is_array($object) === false) {
			$objectData = $object->jsonSerialize();
		}

		return new JSONResponse(
			data: $this->zgw->applyOutboundMapping(
				objectData: $objectData,
				mapping: $outboundMapping,
				mappingConfig: $mappingConfig,
				baseUrl: $baseUrl
			)
		);
	}//end showMapped()
}//end class
