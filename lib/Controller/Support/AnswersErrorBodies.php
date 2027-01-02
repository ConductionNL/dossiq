<?php

/**
 * Dossiq AnswersErrorBodies support trait.
 *
 * The 400 and 500 JSON answers that carry an `error` key, shared by the
 * controllers that answer this shape.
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
 * @spec exclude shared error answers of several controllers, covered by their own specs
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * A 400 or a 500 carrying an `error` body.
 *
 * @spec exclude shared error answers of several controllers, covered by their own specs
 */
trait AnswersErrorBodies {

	/**
	 * A 400 carrying the error.
	 *
	 * @param string $error What the request lacks or got wrong.
	 *
	 * @return JSONResponse
	 */
	private function badRequest(string $error): JSONResponse {
		return new JSONResponse(['error' => $error], Http::STATUS_BAD_REQUEST);
	}//end badRequest()

	/**
	 * A 500 carrying the error.
	 *
	 * @param string $error What went wrong.
	 *
	 * @return JSONResponse
	 */
	private function serverError(string $error): JSONResponse {
		return new JSONResponse(['error' => $error], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end serverError()
}//end trait
