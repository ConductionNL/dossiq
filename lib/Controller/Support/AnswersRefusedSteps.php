<?php

/**
 * Dossiq AnswersRefusedSteps support trait.
 *
 * Runs a step and answers a refusal it throws with the refusal's own status, rule and sentence.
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
 * @spec openspec/specs/accruing-amount/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * A step whose refusal answers `{error, message}` with the refusal's status.
 *
 * @spec openspec/specs/accruing-amount/spec.md
 */
trait AnswersRefusedSteps {

	/**
	 * Run the step; a refusal it throws becomes its answer.
	 *
	 * @param callable(): JSONResponse $step The step.
	 *
	 * @return JSONResponse The step's answer, or the refusal's rule and sentence at its own status.
	 *
	 * @spec openspec/specs/accruing-amount/spec.md
	 */
	private function refusable(callable $step): JSONResponse {
		try {
			return $step();
		} catch (RefusedException $e) {
			return new JSONResponse(['error' => $e->getRule(), 'message' => $e->getSentence()], $e->getStatus());
		}
	}//end refusable()

	/**
	 * Run the step; a refusal answers at its own status, any other failure is a 400 with its message.
	 *
	 * @param callable(): JSONResponse $step The step.
	 *
	 * @return JSONResponse The step's answer, the refusal, or the 400.
	 *
	 * @spec openspec/specs/accruing-amount/spec.md
	 */
	private function refusableOrBadRequest(callable $step): JSONResponse {
		return $this->refusable(step: static function () use ($step): JSONResponse {
			try {
				return $step();
			} catch (RefusedException $e) {
				throw $e;
			} catch (Throwable $e) {
				return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
			}
		});
	}//end refusableOrBadRequest()
}//end trait
