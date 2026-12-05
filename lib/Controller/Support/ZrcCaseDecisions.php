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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\MapsZgwRows;
use OCA\Dossiq\Support\NormalisesObjectRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Reads and maps the besluiten of one zaak.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCaseDecisions {
	use MapsZgwRows;
	use NormalisesObjectRows;

	/**
	 * The most besluiten one zaak lists when decidiq is read beside the local schema.
	 *
	 * @var integer
	 */
	private const DECISIONS_PER_CASE = 500;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IRequest            $request    The request, for the besluit URL.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function decisionsOfCase(string $zaakUuid): JSONResponse {
		if ($this->openRegister->objectService() === null) {
			return $this->zgwService->errorAnswers()->unavailable();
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
		$local = fn (array $params): array => $this->localDecisionRows(params: $params, mappingConfig: $mappingConfig);
		$records = $this->zgwService->resources()->decidiqBesluiten(mappingConfig: $mappingConfig);
		if ($records === null) {
			return ($local(['case' => $zaakUuid])['results'] ?? []);
		}

		// REQ-BRC-023: a besluit the BRC wrote to decidiq belongs to the zaak as well.
		return $records->pageOverBothStores(
			filters: ['case' => $zaakUuid],
			offset: 0,
			limit: self::DECISIONS_PER_CASE,
			localSearch: $local
		)['results'];
	}//end decisionRowsOfCase()

	/**
	 * Search the mapped (local) besluit schema.
	 *
	 * @param array<string, mixed> $params        The search parameters.
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return array The paginated result (`results`, `total`)
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function localDecisionRows(array $params, array $mappingConfig): array {
		$query = $this->openRegister->objectService()->buildSearchQuery(
			requestParams: $params,
			register: $mappingConfig['sourceRegister'],
			schema: $mappingConfig['sourceSchema']
		);

		return $this->openRegister->objectService()->searchObjectsPaginated(query: $query);
	}//end localDecisionRows()

	/**
	 * The stored besluiten as BRC besluiten, each with its URL.
	 *
	 * @param array $rows          The hits, arrays or entities
	 * @param array $mappingConfig The besluiten mapping
	 *
	 * @return array The mapped besluiten
	 */
	private function mapDecisionRows(array $rows, array $mappingConfig): array {
		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, 'besluiten', 'besluiten');

		return $this->outboundRows(rows: $rows, mappingConfig: $mappingConfig, baseUrl: $baseUrl);
	}//end mapDecisionRows()
}//end class
