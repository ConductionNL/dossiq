<?php

/**
 * A stored object and its ZGW shape, mapped both ways.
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

use OCA\Dossiq\Service\CommunicationChannel;

/**
 * Runs a ZGW resource's mapping over OpenRegister's mapping engine, outbound (English to Dutch) and inbound.
 *
 * Outbound, the object gets the markers the mapping reads (`_baseUrl`, the
 * value mappings, its uuid and moments, a document's download URL) and the
 * nullable fields left empty become null. Inbound, the routing parameters
 * are dropped and the nullable or date fields that came back empty are
 * removed. A zaak's communicatiekanaal is a URL on the ZGW side and a slug
 * in the store (decision 171).
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwFieldMapping {

	/**
	 * The fields an inbound mapping drops when they come back empty, unless the mapping names its own.
	 *
	 * @var array<int, string>
	 */
	private const INBOUND_NULLABLE = [
		'endDate',
		'plannedEndDate',
		'deadline',
		'archiveNomination',
		'archiveActionDate',
		'paymentIndication',
		'lastPaymentDate',
		'communicationChannel',
		'archiveStatus',
		'parentCase',
	];

	/**
	 * Constructor.
	 *
	 * @param object|null               $mappingService OpenRegister's MappingService.
	 * @param CommunicationChannel|null $channels       The channel mapping; null builds one without an administrator's map.
	 */
	public function __construct(
		private readonly ?object $mappingService,
		private readonly ?CommunicationChannel $channels = null,
	) {
	}//end __construct()

	/**
	 * Map a stored object to its ZGW shape.
	 *
	 * @param array              $objectData The English-language object data
	 * @param ZgwOutboundMapping $outbound   The mapping entity, configuration and collection URL
	 *
	 * @return array The mapped Dutch-language data
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function outbound(array $objectData, ZgwOutboundMapping $outbound): array {
		$input = $this->outboundInput(objectData: $objectData, outbound: $outbound);
		$mapped = $this->mappingService->executeMapping(
			mapping: $outbound->mapping,
			input: $input
		);
		$mapped = $this->nullEmptyFields(mapped: $mapped, fields: ($outbound->mappingConfig['nullableFields'] ?? []));

		// Decision 171: the case holds a slug, a zaak answers with a URL.
		if (($outbound->mappingConfig['zgwResource'] ?? '') === 'zaak') {
			$mapped = $this->channels()->outbound(case: $input, mapped: $mapped);
		}

		return $mapped;
	}//end outbound()

	/**
	 * The object as the outbound mapping reads it: the markers it maps from.
	 *
	 * @param array              $objectData The English-language object data
	 * @param ZgwOutboundMapping $outbound   The mapping configuration and collection URL
	 *
	 * @return array The object with `_baseUrl`, `_valueMappings`, `_uuid`, `_created`, `_updated` and, for a document, `_downloadUrl`
	 */
	private function outboundInput(array $objectData, ZgwOutboundMapping $outbound): array {
		$objectData['_baseUrl'] = $outbound->baseUrl;
		$objectData['_valueMappings'] = $outbound->mappingConfig['valueMapping'] ?? [];
		$objectData = $this->withSelfMarkers(objectData: $objectData);

		if (($outbound->mappingConfig['zgwResource'] ?? '') === 'enkelvoudiginformatieobject' && $objectData['_uuid'] !== '') {
			$objectData['_downloadUrl'] = $outbound->baseUrl . '/' . $objectData['_uuid'] . '/download';
		}

		return $objectData;
	}//end outboundInput()

	/**
	 * The object with its uuid and its created and updated moments, from the object or its @self.
	 *
	 * @param array $objectData The object data
	 *
	 * @return array The object with `_uuid`, `_created` and `_updated`
	 */
	private function withSelfMarkers(array $objectData): array {
		$selfMeta = $objectData['@self'] ?? [];
		$objectData['_uuid'] = $objectData['id'] ?? ($selfMeta['id'] ?? '');
		$objectData['_created'] = $selfMeta['created'] ?? '';
		$objectData['_updated'] = $selfMeta['updated'] ?? '';

		return $objectData;
	}//end withSelfMarkers()

	/**
	 * The mapped object with these fields null where the mapping left them empty.
	 *
	 * @param array             $mapped The mapped data
	 * @param array<int, mixed> $fields The nullable fields
	 *
	 * @return array The mapped data
	 */
	private function nullEmptyFields(array $mapped, array $fields): array {
		foreach ($fields as $field) {
			if (array_key_exists($field, $mapped) === true && $mapped[$field] === '') {
				$mapped[$field] = null;
			}
		}

		return $mapped;
	}//end nullEmptyFields()

	/**
	 * Map a Dutch request body to English.
	 *
	 * @param array             $body    The Dutch-language request body
	 * @param ZgwInboundMapping $inbound The mapping entity and configuration
	 *
	 * @return array The mapped English-language data
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function inbound(array $body, ZgwInboundMapping $inbound): array {
		$body['_valueMappings'] = $inbound->mappingConfig['valueMapping'] ?? [];
		unset($body['_route'], $body['zgwApi'], $body['resource'], $body['uuid']);

		$mapped = $this->mappingService->executeMapping(
			mapping: $inbound->mapping,
			input: $body
		);
		$mapped = $this->withoutEmptyNullables(mapped: $mapped, mappingConfig: $inbound->mappingConfig);

		// Decision 171: a ZGW communicatiekanaal URL becomes a channel slug
		// here, at the boundary, so the slug enum never refuses a zaak.
		if (($inbound->mappingConfig['zgwResource'] ?? '') === 'zaak') {
			$mapped = $this->channels()->inbound(body: $body, mapped: $mapped);
		}

		return $mapped;
	}//end inbound()

	/**
	 * The mapped data without the nullable or date fields that came back empty.
	 *
	 * Removing them prevents OpenRegister from storing "" in date fields
	 * (which converts to today's date).
	 *
	 * @param array $mapped        The mapped data
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return array The mapped data
	 */
	private function withoutEmptyNullables(array $mapped, array $mappingConfig): array {
		foreach (($mappingConfig['inboundNullable'] ?? self::INBOUND_NULLABLE) as $key) {
			if (isset($mapped[$key]) === true && $mapped[$key] === '') {
				unset($mapped[$key]);
			}
		}

		return $mapped;
	}//end withoutEmptyNullables()

	/**
	 * The channel mapping, injected or built without an administrator's map.
	 *
	 * @return CommunicationChannel
	 */
	private function channels(): CommunicationChannel {
		return ($this->channels ?? new CommunicationChannel());
	}//end channels()
}//end class
