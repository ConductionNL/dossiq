<?php

/**
 * The besluiten of a zaak, as the ZRC lists them (GET /zaken/{uuid}/besluiten).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the stored
 * besluiten whose `case` is the zaak, each mapped outbound to a BRC besluit
 * with its URL, or a 500 that does not leak its message when they cannot be
 * read. Bodies moved unchanged. The store and mapping checks before them
 * moved here too (method-decomposition 8gr); the JWT check stays with the
 * controller.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads and maps the besluiten of one zaak.
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class ZrcCaseDecisions {
	use MapsZgwRows;
	use NormalisesObjectRows;

	/**
	 * How many of a zaak's besluiten are read from decidiq at most.
	 *
	 * @var integer
	 */
	private const DECIDIQ_PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for the besluit URL.
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly ?DecidiqBesluitRecords $records=null,
	) {
	}//end __construct()

	/**
	 * The besluiten of a zaak, once the store is reachable and the besluiten mapping is there.
	 *
	 * A 503 when OpenRegister is not wired up, a 404 when no besluiten mapping
	 * is configured, else the besluiten of the zaak.
	 *
	 * @param string $zaakUuid The zaak UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function decisionsOfCase(string $zaakUuid): JSONResponse {
		if ($this->zgwService->getObjectService() === null) {
			return $this->zgwService->unavailableResponse();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig('besluiten', 'besluiten');
		if ($mappingConfig === null) {
			return new JSONResponse(data: ['detail' => 'Besluit mapping not configured'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->decisionsOfCaseResponse(zaakUuid: $zaakUuid, mappingConfig: $mappingConfig);
	}//end decisionsOfCase()

	/**
	 * The besluiten of a zaak as a response, or a 500 when they cannot be read.
	 *
	 * @param string $zaakUuid      The zaak UUID
	 * @param array  $mappingConfig The besluiten mapping
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function decisionsOfCaseResponse(string $zaakUuid, array $mappingConfig): JSONResponse {
		try {
			$rows = $this->decisionRowsOfCase(zaakUuid: $zaakUuid, mappingConfig: $mappingConfig);

			return new JSONResponse(data: $this->mapDecisionRows(rows: $rows, mappingConfig: $mappingConfig));
		} catch (\Throwable $e) {
			return $this->loggedServerError(logPrefix: 'ZRC zaakbesluiten error: ', e: $e);
		}//end try
	}//end decisionsOfCaseResponse()

	/**
	 * The stored besluiten of a zaak.
	 *
	 * @param string $zaakUuid      The zaak UUID
	 * @param array  $mappingConfig The besluiten mapping
	 *
	 * @return array The hits, arrays or entities
	 */
	private function decisionRowsOfCase(string $zaakUuid, array $mappingConfig): array {
		$query = $this->zgwService->getObjectService()->buildSearchQuery(
			requestParams: ['case' => $zaakUuid],
			register: $mappingConfig['sourceRegister'],
			schema: $mappingConfig['sourceSchema']
		);
		$result = $this->zgwService->getObjectService()->searchObjectsPaginated(query: $query);

		$held = $this->decidiqRowsOfCase(zaakUuid: $zaakUuid, mappingConfig: $mappingConfig);
		$local = ($result['results'] ?? []);
		if ($held === []) {
			return $local;
		}

		return array_merge($held, $this->withoutMigrated(rows: $local));
	}//end decisionRowsOfCase()

	/**
	 * The local rows, leaving out every besluit migrated into decidiq.
	 *
	 * @param array<int, mixed> $rows The local rows.
	 *
	 * @return array<int, mixed> The rows decidiq does not already answer
	 *
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function withoutMigrated(array $rows): array {
		$migrated = array_flip((array)$this->records?->migratedSources());

		return array_values(
			array_filter(
				$rows,
				function (mixed $row) use ($migrated): bool {
					$data = $this->objectToArray(row: $row);
					$uuid = (string)($data['uuid'] ?? ($data['id'] ?? ($data['@self']['id'] ?? '')));

					return isset($migrated[$uuid]) === false;
				}
			)
		);
	}//end withoutMigrated()

	/**
	 * The besluiten decidiq holds for a zaak, as besluit rows, first.
	 *
	 * A new besluit is written to decidiq (REQ-BRC-022), so the zaak's besluiten
	 * are read from both stores, decidiq first (REQ-BRC-023). A migrated besluit
	 * is held in both; its decidiq row stands for it, so the caller leaves its
	 * local row out (withoutMigrated). Without decidiq,
	 * or when the mapping already points at decidiq's schema, there are none.
	 *
	 * @param string               $zaakUuid      The zaak UUID.
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return array<int, array<string, mixed>> The rows
	 *
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function decidiqRowsOfCase(string $zaakUuid, array $mappingConfig): array {
		$records = $this->records;
		if ($records === null || $records->available() === false) {
			return [];
		}

		if ($records->isDecidiqSchema(schema: (string)($mappingConfig['sourceSchema'] ?? '')) === true) {
			return [];
		}

		return $records->page(filters: ['case' => $zaakUuid], offset: 0, limit: self::DECIDIQ_PAGE)['results'];
	}//end decidiqRowsOfCase()

	/**
	 * The stored besluiten as BRC besluiten, each with its URL.
	 *
	 * @param array $rows          The hits, arrays or entities
	 * @param array $mappingConfig The besluiten mapping
	 *
	 * @return array The mapped besluiten
	 */
	private function mapDecisionRows(array $rows, array $mappingConfig): array {
		$baseUrl = $this->zgwService->buildBaseUrl($this->request, 'besluiten', 'besluiten');

		return $this->outboundRows(rows: $rows, mappingConfig: $mappingConfig, baseUrl: $baseUrl);
	}//end mapDecisionRows()
}//end class
