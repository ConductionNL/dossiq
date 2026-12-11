<?php

/**
 * The store side of a ZRC create: the body mapped in, saved, and mapped back out.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the enriched
 * body is mapped to the English object through the resource's inbound
 * mapping, saved in the register and schema the mapping names, and the saved
 * object is mapped back to its ZGW shape. Bodies moved unchanged.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Maps a created resource in, saves it, and maps it back out.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCreateStore {
	use MapsZgwRows;
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * The enriched body mapped to the English object.
	 *
	 * @param array $body The enriched body.
	 * @param array $mappingConfig The resource mapping.
	 *
	 * @return array The mapped object.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function inboundCreateData(array $body, array $mappingConfig): array {
		return $this->zgwService->fieldMapping()->inboundFor(
			body: $body,
			mappingConfig: $mappingConfig
		);
	}//end inboundCreateData()

	/**
	 * Save a new object and read back its data and uuid.
	 *
	 * @param array $englishData The mapped object.
	 * @param array $mappingConfig The resource mapping.
	 *
	 * @return array{0: array, 1: mixed} The saved object data and its uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function saveCreatedObject(array $englishData, array $mappingConfig): array {
		$objectData = $this->objectToArray(
			row: $this->openRegister->objectService()->saveObject(
				object: $englishData,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(
						register: $mappingConfig['sourceRegister'],
						schema: $mappingConfig['sourceSchema']
					))
			)
		);
		$objectUuid = $objectData['id'] ?? ($objectData['@self']['id'] ?? '');

		return [$objectData, $objectUuid];
	}//end saveCreatedObject()

	/**
	 * Map a created object back to its ZGW shape, through the shared row mapping.
	 *
	 * @param array $objectData The saved object.
	 * @param array $mappingConfig The resource mapping.
	 * @param string $baseUrl The collection URL.
	 *
	 * @return array The ZGW resource.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mapCreatedOut(array $objectData, array $mappingConfig, string $baseUrl): array {
		return $this->outboundRows(rows: [$objectData], mappingConfig: $mappingConfig, baseUrl: $baseUrl)[0];
	}//end mapCreatedOut()
}//end class
