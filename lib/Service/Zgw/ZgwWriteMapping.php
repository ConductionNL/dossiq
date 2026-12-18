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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Support\CallerIdentity;

/**
 * Maps a validated write body inbound (merged over the stored object for a
 * patch) and a written object back outbound.
 *
 * The mappings and the base URL are asked of the ZGW service, so a service
 * that overrides them writes with its own.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mapInbound(array $enrichedBody, array $mappingConfig): array {
		$directFields = $enrichedBody['_directFields'] ?? [];
		unset($enrichedBody['_directFields']);

		$data = $this->zgw->fieldMapping()->inboundFor(
			body: $enrichedBody,
			mappingConfig: $mappingConfig
		);
		if (empty($directFields) === false) {
			$data = array_merge($data, $directFields);
		}

		return ['data' => $data, 'directFields' => $directFields];
	}//end mapInbound()

	/**
	 * The English data a create stores: mapped inbound, without the keys that name a stored object.
	 *
	 * Direct OpenRegister fields (array fields like documentTypes/caseTypes that Twig cannot handle)
	 * bypass the inbound mapping and reach the payload unmapped, so the keys that name a stored
	 * object (`id`, `uuid`, `@self`) are dropped after the mapping.
	 *
	 * @param array $enrichedBody  The body the business rules returned
	 * @param array $mappingConfig The ZGW mapping
	 *
	 * @return array The data to store
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createdData(array $enrichedBody, array $mappingConfig): array {
		$englishData = $this->mapInbound(enrichedBody: $enrichedBody, mappingConfig: $mappingConfig)['data'];

		return array_diff_key($englishData, CallerIdentity::KEYS);
	}//end createdData()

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function outboundFor(ResourceWrite $write, mixed $object): array {
		$objectData = $object;
		if (is_array($object) === false) {
			$objectData = $object->jsonSerialize();
		}

		$route = $write->route;
		$baseUrl = $this->zgw->requestParts()->baseUrl(request: $route->request, zgwApi: $route->api, resource: $route->resource);
		$mapped = $this->zgw->fieldMapping()->outboundFor(
			objectData: $objectData,
			mappingConfig: $write->mapping,
			baseUrl: $baseUrl
		);

		return ['mapped' => $mapped, 'baseUrl' => $baseUrl, 'objectData' => $objectData];
	}//end outboundFor()

	/**
	 * The English data an update stores: mapped, merged over the stored object for a patch.
	 *
	 * @param ResourceWrite $write      The write, with its body and stored object.
	 * @param array         $ruleResult The rule result, plus `patch` for a partial update.
	 *
	 * @return array The data to save
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md#requirement-an-update-may-echo-a-derived-field-unchanged-req-zbr-024
	 */
	public function updatedData(ResourceWrite $write, array $ruleResult): array {
		// Map to English; direct OpenRegister fields bypass the Twig inbound mapping.
		$inbound = $this->mapInbound(enrichedBody: $ruleResult['enrichedBody'], mappingConfig: $write->mapping);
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

		// An unchanged echo of a derived readOnly field (zaak deadline) is not a change (REQ-ZBR-024).
		return (new ZgwReadOnlyEcho())->applyTo(data: $englishData, existing: $write->existing, mappingConfig: $write->mapping);
	}//end updatedData()
}//end class
