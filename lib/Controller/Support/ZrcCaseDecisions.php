<?php

/**
 * The besluiten of a zaak, as the ZRC lists them (GET /zaken/{uuid}/besluiten).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: the stored
 * besluiten whose `case` is the zaak, each mapped outbound to a BRC besluit
 * with its URL, or a 500 that does not leak its message when they cannot be
 * read. Bodies moved unchanged. The JWT, store and mapping checks before
 * these stay with the controller.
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
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\Dossiq\Support\NormalisesObjectRows;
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
	 * The most besluiten one zaak lists from both stores together.
	 *
	 * @var integer
	 */
	private const CASE_DECISION_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for the besluit URL.
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function decisionRowsOfCase(string $zaakUuid, array $mappingConfig): array {
		$localSearch = function (array $params) use ($mappingConfig): array {
			$query = $this->zgwService->getObjectService()->buildSearchQuery(
				requestParams: $params,
				register: $mappingConfig['sourceRegister'],
				schema: $mappingConfig['sourceSchema']
			);

			return $this->zgwService->getObjectService()->searchObjectsPaginated(query: $query);
		};

		// Decidiq's besluiten of the zaak first, then the local ones (REQ-BRC-023).
		$records = $this->zgwService->decidiqBesluitRecords('besluiten', 'besluiten', $mappingConfig);
		if ($records === null) {
			return ($localSearch(['case' => $zaakUuid])['results'] ?? []);
		}

		return $records->pageOverBothStores(
			filters: ['case' => $zaakUuid],
			offset: 0,
			limit: self::CASE_DECISION_LIMIT,
			localSearch: $localSearch
		)['results'];
	}//end decisionRowsOfCase()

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
