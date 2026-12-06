<?php

/**
 * The error answers a ZGW request can give
 *
 * One place builds every refusal the shared ZGW service hands back: a broken
 * business rule, OpenRegister missing, no mapping for the resource, and the
 * three store failures (not found, not allowed, not reached).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the error answers of the ZGW API.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwErrorAnswers {
	/**
	 * The store failure sorter, built on first use.
	 *
	 * @var StoreFailureAnswer|null
	 */
	private ?StoreFailureAnswer $storeFailures = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger the store failures are written to.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The body of a 400 for a broken business rule: its detail, its code and its invalid params.
	 *
	 * @param array $ruleResult The result of ZgwBusinessRulesService.
	 *
	 * @return array
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function validationError(array $ruleResult): array {
		$data = ['detail' => $ruleResult['detail']];
		if (isset($ruleResult['code']) === true) {
			$data['code'] = $ruleResult['code'];
		}

		if (empty($ruleResult['invalidParams']) === false) {
			$data['invalidParams'] = $ruleResult['invalidParams'];
		}

		return $data;
	}//end validationError()

	/**
	 * The 503 for a Nextcloud without OpenRegister.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function unavailable(): JSONResponse {
		return new JSONResponse(
			data: ['detail' => 'OpenRegister is not available'],
			statusCode: Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end unavailable()

	/**
	 * The 404 for a resource without a ZGW mapping.
	 *
	 * @param string $zgwApi The ZGW API group.
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function mappingNotFound(string $zgwApi, string $resource): JSONResponse {
		return new JSONResponse(
			data: ['detail' => "No ZGW mapping configured for {$zgwApi}/{$resource}"],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end mappingNotFound()

	/**
	 * The answer for a failed store call: 404, 403 or 503 (REQ-ZBR-023).
	 *
	 * @param Throwable $error The failure.
	 * @param string $operation What was asked of the store (`ZGW delete`).
	 * @param string $object Which object (`besluiten <uuid>`).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function storeFailure(Throwable $error, string $operation, string $object): JSONResponse {
		return $this->storeFailures()->respond(error: $error, operation: $operation, object: $object);
	}//end storeFailure()

	/**
	 * The 404 for an object the store does not hold.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function notFound(): JSONResponse {
		return $this->storeFailures()->notFound();
	}//end notFound()

	/**
	 * The store failure sorter, built on first use.
	 *
	 * @return StoreFailureAnswer
	 */
	private function storeFailures(): StoreFailureAnswer {
		$this->storeFailures ??= new StoreFailureAnswer(logger: $this->logger);

		return $this->storeFailures;
	}//end storeFailures()
}//end class
