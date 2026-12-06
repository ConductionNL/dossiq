<?php

/**
 * A field mapping whose mapping entities are plain objects, so no OpenRegister Mapping class is needed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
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
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwInboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;

/**
 * Answers its own entities and passes every mapping run to the field mapping it wraps.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class PlainEntitiesFieldMapping extends ZgwFieldMapping {

	/**
	 * Constructor.
	 *
	 * @param ZgwFieldMapping $inner    The field mapping the runs go to
	 * @param callable        $outbound Builds the outbound entity from a mapping configuration
	 * @param callable|null   $inbound  Builds the inbound entity; null passes it to the inner mapping
	 * @param callable|null   $run      Answers an outbound run (object data, run); null passes it to the inner mapping
	 */
	public function __construct(
		private readonly ZgwFieldMapping $inner,
		private $outbound,
		private $inbound = null,
		private $run = null,
	) {
		parent::__construct(mappingService: null);
	}//end __construct()

	/**
	 * The outbound entity the test builds.
	 *
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return object
	 */
	public function outboundEntity(array $mappingConfig): object {
		return ($this->outbound)($mappingConfig);
	}//end outboundEntity()

	/**
	 * The inbound entity the test builds, else the inner one.
	 *
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return object
	 */
	public function inboundEntity(array $mappingConfig): object {
		if ($this->inbound === null) {
			return $this->inner->inboundEntity(mappingConfig: $mappingConfig);
		}

		return ($this->inbound)($mappingConfig);
	}//end inboundEntity()

	/**
	 * The query filters of the inner mapping.
	 *
	 * @param array $params        The ZGW query parameters
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return array
	 */
	public function queryFilters(array $params, array $mappingConfig): array {
		return $this->inner->queryFilters(params: $params, mappingConfig: $mappingConfig);
	}//end queryFilters()

	/**
	 * The outbound run the test answers, else the inner one.
	 *
	 * @param array              $objectData The stored object
	 * @param ZgwOutboundMapping $outbound   The mapping run
	 *
	 * @return array
	 */
	public function outbound(array $objectData, ZgwOutboundMapping $outbound): array {
		if ($this->run !== null) {
			return ($this->run)($objectData, $outbound);
		}

		return $this->inner->outbound(objectData: $objectData, outbound: $outbound);
	}//end outbound()

	/**
	 * The inbound run of the inner mapping.
	 *
	 * @param array             $body    The request body
	 * @param ZgwInboundMapping $inbound The mapping run
	 *
	 * @return array
	 */
	public function inbound(array $body, ZgwInboundMapping $inbound): array {
		return $this->inner->inbound(body: $body, inbound: $inbound);
	}//end inbound()
}//end class
