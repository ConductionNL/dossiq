<?php

/**
 * The answer for OpenRegister's own refusal of a write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/specs/kcc-klantcontact-integratie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Turns OpenRegister's refusal of the caller into 403 and a record that breaks its schema into 400.
 */
trait AnswersOpenRegisterRefusals {

	/**
	 * The answer for an OpenRegister refusal, or null when the failure is something else.
	 *
	 * @param Throwable $failure What the write threw.
	 *
	 * @return JSONResponse|null 403 for a refused caller, 400 for an invalid record, null otherwise.
	 *
	 * @spec openspec/specs/kcc-klantcontact-integratie/spec.md
	 */
	private function openRegisterRefusal(Throwable $failure): ?JSONResponse {
		if ($failure instanceof NotAuthorizedException) {
			return new JSONResponse(['error' => 'You may not do this'], Http::STATUS_FORBIDDEN);
		}

		if ($failure instanceof ValidationException || $failure instanceof CustomValidationException) {
			return new JSONResponse(['error' => $failure->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end openRegisterRefusal()
}//end trait
