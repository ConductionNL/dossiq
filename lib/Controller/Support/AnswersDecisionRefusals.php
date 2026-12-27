<?php

/**
 * The words and statuses of a decision document's domain refusals.
 *
 * Moved out of BeschikkingController unchanged, so the controller stays under
 * the class-complexity ceiling.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\InvalidTransitionException;
use OCP\AppFramework\Http;
use RuntimeException;

/**
 * The HTTP status and message a decision document's refusal code answers with.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
trait AnswersDecisionRefusals {

	/**
	 * The message a domain refusal answers with; a refused transition also names the allowed next states.
	 *
	 * @param RuntimeException $refusal The domain refusal.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-invalid-state-transition-is-rejected
	 */
	private function refusalMessage(RuntimeException $refusal): string {
		$message = $this->runtimeMessage(code: $refusal->getMessage());
		if ($refusal instanceof InvalidTransitionException) {
			$message .= $refusal->allowedNextSentence();
		}

		return $message;
	}//end refusalMessage()

	/**
	 * The HTTP status a domain refusal code answers with.
	 *
	 * @param string $code The refusal code.
	 *
	 * @return int The status.
	 */
	private function runtimeStatus(string $code): int {
		return match ($code) {
			'not_found' => Http::STATUS_NOT_FOUND,
			'mandaat_insufficient' => Http::STATUS_FORBIDDEN,
			// Signing_in_progress: signing through filinq (signing-through-filinq).
			'immutable', 'invalid_transition', 'signing_in_progress' => Http::STATUS_CONFLICT,
			'zaakId_required' => Http::STATUS_BAD_REQUEST,
			'signing_unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
			default => Http::STATUS_INTERNAL_SERVER_ERROR,
		};
	}//end runtimeStatus()

	/**
	 * The message a domain refusal code answers with.
	 *
	 * @param string $code The refusal code.
	 *
	 * @return string The message.
	 */
	private function runtimeMessage(string $code): string {
		return match ($code) {
			'not_found' => 'Beschikking not found',
			'mandaat_insufficient' => 'Insufficient mandaat for this decision',
			'immutable' => 'Beschikking is immutable in its current status',
			'invalid_transition' => 'Transition not allowed from the current status',
			'zaakId_required' => 'zaakId is required',
			'signing_unavailable' => 'Signing is not available: filinq must be installed, and its signing provider must offer the configured signature level',
			'signing_in_progress' => 'A signing request for this beschikking is open; wait until filinq concludes it',
			default => 'Could not complete the request',
		};
	}//end runtimeMessage()
}
