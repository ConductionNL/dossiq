<?php

/**
 * The answer for a failure a controller did not expect: OpenRegister's refusal as such, anything else a logged 500.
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers a caught failure: a caller OpenRegister refuses is 403, a record it refuses 400, anything else 500.
 */
trait AnswersUnexpectedFailures {
	use AnswersOpenRegisterRefusals;

	/**
	 * The answer for a failure: OpenRegister's refusal, or the logged generic 500.
	 *
	 * @param string          $context What failed, for the log line.
	 * @param Throwable       $failure The failure.
	 * @param LoggerInterface $logger  Where an unexpected failure is logged.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function unexpectedFailure(string $context, Throwable $failure, LoggerInterface $logger): JSONResponse {
		$refusal = $this->openRegisterRefusal(failure: $failure);
		if ($refusal !== null) {
			return $refusal;
		}

		$logger->error($context . ' failed', ['exception' => $failure->getMessage()]);
		return new JSONResponse(['error' => 'Could not complete the request'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end unexpectedFailure()
}//end trait
