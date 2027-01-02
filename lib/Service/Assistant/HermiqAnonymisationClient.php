<?php

/**
 * Dossiq Hermiq Anonymisation Client.
 *
 * The single thin HTTP boundary for every outbound call this app makes to
 * Hermiq's structured PII-span-detection surface
 * (`POST /api/assistant/detect-pii`, woo-llm-anonymisation). Hermiq is
 * called as a local peer app on the same Nextcloud instance via
 * OCP\Http\Client\IClientService — the SAME pattern `HermiqAssistantClient`
 * already establishes for the case-assistant-surface.
 *
 * FLEET RULE: AI functionality lives in Hermiq. This client carries NO
 * prompt-building, model selection, or LLM-calling logic of its own — it
 * only forwards an already-authorized document text + context to Hermiq's
 * endpoint and relays the result. `AnonymisationAssist` is the
 * ONLY caller; it merges this client's proposed spans with
 * `AiService::detectDeterministicPiiSpans()`'s deterministic "rules floor"
 * and never lets the LLM component remove a rule-detected span.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Assistant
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
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Assistant;

/**
 * Thin HTTP client for Hermiq's local structured PII-detection API.
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-1
 */
class HermiqAnonymisationClient {
	use ReachesHermiq;

	/**
	 * Hermiq's structured, tool-free PII-span-detection endpoint
	 * (woo-llm-anonymisation, hermiq side).
	 *
	 * @var string
	 */
	private const DETECT_PII_PATH = '/index.php/apps/hermiq/api/assistant/detect-pii';

	/**
	 * Run one structured PII-span detection call against Hermiq.
	 *
	 * @param string $text The document text to scan (already length-capped by the caller).
	 * @param array $context `{app, objectType, objectRef}` — same shape `HermiqAssistantClient`
	 *                       forwards.
	 *
	 * @return array{spans: array<int, array<string, mixed>>, usage: array<string, int|float>}
	 *
	 * @throws HermiqAssistantException On misconfiguration, transport failure, or any non-2xx
	 *                                  response from Hermiq (reused — same coded-failure shape
	 *                                  `HermiqAssistantClient` already throws).
	 *
	 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-1
	 */
	public function detectPii(string $text, array $context): array {
		[$call, $response] = $this->postToHermiq(
			caller: 'HermiqAnonymisationClient',
			path: self::DETECT_PII_PATH,
			payload: ['text' => $text, 'context' => $context],
		);

		return $this->decodeResponse(call: $call, response: $response);
	}//end detectPii()

	/**
	 * Decode a Hermiq response, translating a non-2xx status into a coded exception.
	 *
	 * @param HermiqServiceCall          $call     The call the response answers.
	 * @param \OCP\Http\Client\IResponse $response The HTTP response.
	 *
	 * @return array{spans: array<int, array<string, mixed>>, usage: array<string, int|float>}
	 *
	 * @throws HermiqAssistantException On a non-2xx status or an undecodable body.
	 */
	private function decodeResponse(HermiqServiceCall $call, \OCP\Http\Client\IResponse $response): array {
		$decoded = $call->decoded(response: $response);

		return [
			'spans' => $call->listOf(decoded: $decoded, key: 'spans'),
			'usage' => $call->listOf(decoded: $decoded, key: 'usage'),
		];
	}//end decodeResponse()
}//end class
