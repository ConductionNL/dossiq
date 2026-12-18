<?php

/**
 * The stored object an update or delete of a ZGW resource acts on.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads the stored object an update or delete acts on.
 *
 * The object is read in decidiq first when it holds the route's besluiten (REQ-BRC-023),
 * else the mapping's register and schema; the object comes back as an array.
 * A failing read is the ZGW service's store failure answer for the operation,
 * nothing stored its 404.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwStoredObject {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgw           The ZGW service: the store failure and not-found answers.
	 * @param object              $objectService OpenRegister's ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly object $objectService,
	) {
	}//end __construct()

	/**
	 * The stored object an update or delete acts on, or the answer when it cannot be read.
	 *
	 * @param ResourceRoute $route The route: the object uuid, and the resource for the log
	 * @param array $mappingConfig The ZGW mapping (`sourceRegister`, `sourceSchema`)
	 * @param string $operation What the request asks (`ZGW delete`), for the log
	 * @param \Closure $records Answers decidiq's besluiten when this route reads both stores, else null;
	 *                         asked inside the read's failure handling
	 *
	 * @return array|JSONResponse The object as an array, or the 404, 403 or 503 answer
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function read(ResourceRoute $route, array $mappingConfig, string $operation, \Closure $records): array|JSONResponse {
		try {
			$existing = $records()?->find(uuid: $route->uuid);
			$existing ??= $this->findSerialized(uuid: $route->uuid, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->zgw->errorAnswers()->storeFailure(error: $e, operation: $operation, object: $route->objectLabel());
		}

		return $existing ?? $this->zgw->errorAnswers()->notFound();
	}//end read()

	/**
	 * Find a stored object and serialise it.
	 *
	 * @param string $uuid The object uuid
	 * @param array $mappingConfig The ZGW mapping (`sourceRegister`, `sourceSchema`)
	 *
	 * @return array|null The object as an array, or null when the store answered none
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function findSerialized(string $uuid, array $mappingConfig): ?array {
		$existingObj = $this->objectService->find(
			$uuid,
			new ObjectFindOptions(
				register: $mappingConfig['sourceRegister'],
				schema: $mappingConfig['sourceSchema']
			)
		);
		if ($existingObj === null) {
			return null;
		}

		if (is_array($existingObj) === false) {
			return $existingObj->jsonSerialize();
		}

		return $existingObj;
	}//end findSerialized()
}//end class
