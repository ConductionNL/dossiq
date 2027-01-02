<?php

/**
 * Dossiq Hermiq Assistant Client.
 *
 * The single thin HTTP boundary for every outbound call this app makes to
 * Hermiq's case-assistant surface (`POST /api/assistant/converse`). Hermiq is
 * called as a local peer app on the same Nextcloud instance via
 * OCP\Http\Client\IClientService.
 *
 * FLEET RULE: AI functionality lives in Hermiq. This client carries NO
 * prompt-building, model selection, or LLM-calling logic of its own — it only
 * forwards an already-authorized message + context to Hermiq's endpoint and
 * relays the result. Dossiq's own `AiService` (classify/extract/ask/
 * summarize) is a separate, pre-existing discrete-operation surface and is
 * unaffected by this change.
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
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Assistant;

use OCA\Dossiq\Kernel\Contracts\HermiqAssistantClientInterface;

/**
 * Thin HTTP client for Hermiq's local case-assistant-surface API.
 *
 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
 */
class HermiqAssistantClient implements HermiqAssistantClientInterface {
	use ReachesHermiq;

	/**
	 * Hermiq's minimal, tool-free conversational endpoint (case-assistant-surface).
	 *
	 * @var string
	 */
	private const CONVERSE_PATH = '/index.php/apps/hermiq/api/assistant/converse';

	/**
	 * Run one conversational turn against Hermiq's case-assistant surface.
	 *
	 * @param string|null $sessionId Hermiq conversation UUID from a prior turn, or null to start one.
	 * @param string $message The user's message text (already length-capped by the caller).
	 * @param array $context `{app, objectType, objectRef, contextData}` — the caller is
	 *                       responsible for ensuring `contextData` only contains fields
	 *                       the requesting user is authorized to see.
	 *
	 * @return array{sessionId: string, reply: string, usage: array<string, int|float>}
	 *
	 * @throws HermiqAssistantException On misconfiguration, transport failure, or any non-2xx
	 *                                  response from Hermiq (`getStatusCode()`/`getErrorCode()`
	 *                                  carry the mapped detail).
	 *
	 * @spec openspec/specs/case-assistant-via-hermiq/spec.md
	 */
	public function converse(?string $sessionId, string $message, array $context): array {
		$payload = ['message' => $message, 'context' => $context];
		if ($sessionId !== null && $sessionId !== '') {
			$payload['sessionId'] = $sessionId;
		}
		[$call, $response] = $this->postToHermiq(
			caller: 'HermiqAssistantClient',
			path: self::CONVERSE_PATH,
			payload: $payload,
		);

		return $this->decodeResponse(call: $call, response: $response);
	}//end converse()

	/**
	 * Decode a Hermiq response, translating a non-2xx status into a coded exception.
	 *
	 * @param HermiqServiceCall          $call     The call the response answers.
	 * @param \OCP\Http\Client\IResponse $response The HTTP response.
	 *
	 * @return array{sessionId: string, reply: string, usage: array<string, int|float>}
	 *
	 * @throws HermiqAssistantException On a non-2xx status or an undecodable body.
	 */
	private function decodeResponse(HermiqServiceCall $call, \OCP\Http\Client\IResponse $response): array {
		$decoded = $call->decoded(response: $response);

		return [
			'sessionId' => (string)($decoded['sessionId'] ?? ''),
			'reply' => (string)($decoded['reply'] ?? ''),
			'usage' => $call->listOf(decoded: $decoded, key: 'usage'),
		];
	}//end decodeResponse()
}//end class
