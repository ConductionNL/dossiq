<?php

/**
 * Dossiq AnswersRegisterLookups trait
 *
 * What the BRK and WOZ lookup controllers answer with: the 401 for a caller
 * without a session, a request parameter that is a non-empty string, and one
 * lookup call answered as its lookup status, entity, dormant flag and extras,
 * or as a logged 500 when it throws.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared private step; each using controller carries its own spec
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The shared answers of the register lookup controllers.
 *
 * Needs `$this->request` (an `IRequest`), `$this->userSession` (an `IUserSession`)
 * and `$this->logger` (a `LoggerInterface`) next to it.
 *
 * @spec exclude shared private step; each using controller carries its own spec
 */
trait AnswersRegisterLookups {
	/**
	 * Require an active user session.
	 *
	 * @return JSONResponse|null A 401 response when unauthenticated, else null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function requireUser(): ?JSONResponse {
		return (new SignedIn())->refusal(session: $this->userSession);
	}//end requireUser()

	/**
	 * A request parameter when it is a non-empty string, else null.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null
	 */
	private function nonEmptyString(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()

	/**
	 * Run one lookup and answer it as a 200 carrying the adapter's own `lookupStatus`.
	 *
	 * The adapter's status (LOOKUP_DEFERRED, NOT_FOUND, INVALID_INPUT, LOOKUP_ERROR) carries the
	 * outcome; "not configured" and "not found" are never an HTTP error. A lookup that throws is a
	 * logged 500.
	 *
	 * @param callable $lookup     Runs the adapter call and returns its result object.
	 * @param string   $entityKey  The result's entity property, also the key it is answered under.
	 * @param string   $logLabel   What failed, for the log line: 'BRK parcel lookup'.
	 * @param string   $failureMsg The error text of the 500.
	 *
	 * @return JSONResponse
	 */
	private function lookupResponse(callable $lookup, string $entityKey, string $logLabel, string $failureMsg): JSONResponse {
		try {
			$result = get_object_vars($lookup());
		} catch (Throwable $e) {
			$this->logger->error('Dossiq ' . $logLabel . ' failed: ' . $e->getMessage());
			return new JSONResponse(['error' => $failureMsg], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(
			[
				'lookupStatus' => $result['lookupStatus'],
				$entityKey => $result[$entityKey],
				'dormant' => $result['dormant'],
				'extras' => $result['extras'],
			]
		);
	}//end lookupResponse()
}//end trait
