<?php

/**
 * The inbound and outbound mapping of a ZGW write.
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

/**
 * Maps a validated write body inbound and a written object back outbound.
 *
 * The mappings and the base URL are asked of the ZGW service, so a service
 * that overrides them writes with its own.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZgwWriteMapping {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw The ZGW service: the mappings and the base URL.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
	) {
	}//end __construct()

	/**
	 * Map a validated ZGW body to English field names.
	 *
	 * `_directFields` bypass the Twig inbound mapping (array fields Twig drops) and are merged
	 * over the mapped data.
	 *
	 * @param array $enrichedBody The body the business rules returned
	 * @param array $mappingConfig The ZGW mapping
	 *
	 * @return array{data: array, directFields: array} The mapped data and the direct fields
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function mapInbound(array $enrichedBody, array $mappingConfig): array {
		$directFields = $enrichedBody['_directFields'] ?? [];
		unset($enrichedBody['_directFields']);

		$data = $this->zgw->applyInboundMapping(
			body: $enrichedBody,
			mapping: $this->zgw->createInboundMapping(mappingConfig: $mappingConfig),
			mappingConfig: $mappingConfig
		);
		if (empty($directFields) === false) {
			$data = array_merge($data, $directFields);
		}

		return ['data' => $data, 'directFields' => $directFields];
	}//end mapInbound()

	/**
	 * Map a written object back to the ZGW shape of its route.
	 *
	 * @param ResourceWrite $write  The write.
	 * @param mixed         $object The saved object.
	 *
	 * @return array{mapped: array, baseUrl: string, objectData: mixed} The ZGW object, its
	 *                                                                  collection URL and the
	 *                                                                  serialised object
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function outboundFor(ResourceWrite $write, mixed $object): array {
		$objectData = $object;
		if (is_array($object) === false) {
			$objectData = $object->jsonSerialize();
		}

		$route = $write->route;
		$baseUrl = $this->zgw->buildBaseUrl(request: $route->request, zgwApi: $route->api, resource: $route->resource);
		$mapped = $this->zgw->applyOutboundMapping(
			objectData: $objectData,
			mapping: $this->zgw->createOutboundMapping(mappingConfig: $write->mapping),
			mappingConfig: $write->mapping,
			baseUrl: $baseUrl
		);

		return ['mapped' => $mapped, 'baseUrl' => $baseUrl, 'objectData' => $objectData];
	}//end outboundFor()
}//end class
