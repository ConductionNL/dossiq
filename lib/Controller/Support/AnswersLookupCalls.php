<?php

/**
 * Dossiq AnswersLookupCalls support trait.
 *
 * The session check and the 200 envelope the register lookup controllers
 * (BRK, WOZ) share. The using class provides `$userSession` (IUserSession).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec exclude shared plumbing of the BRK and WOZ lookup controllers, covered by their own specs
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Session check and lookup envelope for the register lookup controllers.
 *
 * @spec exclude shared plumbing of the BRK and WOZ lookup controllers, covered by their own specs
 */
trait AnswersLookupCalls {

	/**
	 * Require an active user session.
	 *
	 * @return JSONResponse|null A 401 response when unauthenticated, else
	 *                           null.
	 */
	private function requireUser(): ?JSONResponse {
		return (new SignedIn())->refusal(session: $this->userSession);
	}//end requireUser()

	/**
	 * Wrap an adapter result as a 200 JSON response.
	 *
	 * The adapter's own `lookupStatus` (FOUND / NOT_FOUND / INVALID_INPUT /
	 * LOOKUP_DEFERRED / LOOKUP_ERROR) carries the outcome; the controller
	 * never turns "not configured" or "not found" into an HTTP error.
	 *
	 * @param string $lookupStatus The adapter's outcome.
	 * @param string $objectKey Envelope key of the register object (parcel, wozObject).
	 * @param array<string,mixed> $object The normalised register object.
	 * @param bool $dormant TRUE when the adapter was dormant.
	 * @param array<string,mixed> $extras Provider-specific extras.
	 *
	 * @return JSONResponse
	 */
	private function lookupEnvelope(
		string $lookupStatus,
		string $objectKey,
		array $object,
		bool $dormant,
		array $extras,
	): JSONResponse {
		return new JSONResponse(
			[
				'lookupStatus' => $lookupStatus,
				$objectKey => $object,
				'dormant' => $dormant,
				'extras' => $extras,
			]
		);
	}//end lookupEnvelope()
}//end trait
