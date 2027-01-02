<?php

/**
 * Dossiq AnswersHalLookup trait
 *
 * What a HAL register adapter answers a lookup with: the status, the entity and
 * the extras of the result, for a search answer, a single-object answer and a
 * failed HTTP status. The using adapter builds its own result object from them.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared private step; each using class carries its own spec
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use OCA\Dossiq\Service\External\HalResponseBody;
use OCA\Dossiq\Service\External\IntegrationMode;
use OCP\Http\Client\IResponse;

/**
 * The lookup outcome of a HAL register answer.
 *
 * Needs `$this->mode` (an `IntegrationMode`), `$this->mapper` (with `map()` and
 * `mapMany()`) and `$this->logger` next to it. An outcome is
 * `['lookupStatus' => string, 'entity' => array, 'extras' => array]`.
 *
 * @spec exclude shared private step; each using class carries its own spec
 */
trait AnswersHalLookup {
	/**
	 * The outcome of a search answer: an error for a non-2xx status, else NOT_FOUND or FOUND.
	 *
	 * @param IResponse            $response    The search answer.
	 * @param string               $integration The integration, for the tier and the log.
	 * @param string               $listKey     The `_embedded` key of the list.
	 * @param array<string, mixed> $context     Caller context for the log.
	 *
	 * @return array{lookupStatus: string, entity: array<string, mixed>, extras: array<string, mixed>}
	 */
	private function halSearchOutcome(IResponse $response, string $integration, string $listKey, array $context): array {
		$status = (int)$response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			return $this->halFailure(status: $status, integration: $integration, context: $context);
		}

		$raw = (new HalResponseBody())->embeddedList(body: (string)$response->getBody(), key: $listKey);
		if ($raw === []) {
			return $this->halOutcome(lookupStatus: 'NOT_FOUND');
		}

		$matches = $this->mapper->mapMany(rawList: $raw);

		return $this->halOutcome(
			lookupStatus: 'FOUND',
			entity: $matches[0],
			extras: [
				'tier' => $this->halTier(integration: $integration),
				'count' => count($matches),
				'matches' => $matches,
			]
		);
	}//end halSearchOutcome()

	/**
	 * The outcome of a single-object answer.
	 *
	 * A 404 and an answer without an object are NOT_FOUND; any other status outside 2xx is a LOOKUP_ERROR.
	 *
	 * @param IResponse            $response    The answer.
	 * @param string               $integration The integration, for the tier and the log.
	 * @param string               $objectKey   The key the object may be wrapped under.
	 * @param array<string, mixed> $context     Caller context for the log.
	 *
	 * @return array{lookupStatus: string, entity: array<string, mixed>, extras: array<string, mixed>}
	 */
	private function halObjectOutcome(IResponse $response, string $integration, string $objectKey, array $context): array {
		$object = (new HalResponseBody())->objectOf(response: $response, key: $objectKey);
		if (is_int($object) === true) {
			return $this->halFailure(status: $object, integration: $integration, context: $context);
		}

		if ($object === []) {
			return $this->halOutcome(lookupStatus: 'NOT_FOUND');
		}

		return $this->halOutcome(
			lookupStatus: 'FOUND',
			entity: $this->mapper->map($object),
			extras: ['tier' => $this->halTier(integration: $integration)]
		);
	}//end halObjectOutcome()

	/**
	 * The LOOKUP_ERROR outcome of a non-2xx, non-404 HTTP status, logged as a warning.
	 *
	 * @param int                  $status      The HTTP status code.
	 * @param string               $integration The integration, for the log.
	 * @param array<string, mixed> $context     Caller context for the log.
	 *
	 * @return array{lookupStatus: string, entity: array<string, mixed>, extras: array<string, mixed>}
	 */
	private function halFailure(int $status, string $integration, array $context): array {
		$this->logger->warning(
			'Dossiq ' . strtoupper($integration) . ' lookup returned a non-success status',
			['status' => $status, 'context' => $context]
		);

		return $this->halOutcome(lookupStatus: 'LOOKUP_ERROR', extras: ['reason' => 'http-' . $status]);
	}//end halFailure()

	/**
	 * One lookup outcome.
	 *
	 * @param string               $lookupStatus The lookup status.
	 * @param array<string, mixed> $entity       The mapped entity; empty unless FOUND.
	 * @param array<string, mixed> $extras       The provider extras.
	 *
	 * @return array{lookupStatus: string, entity: array<string, mixed>, extras: array<string, mixed>}
	 */
	private function halOutcome(string $lookupStatus, array $entity = [], array $extras = []): array {
		return ['lookupStatus' => $lookupStatus, 'entity' => $entity, 'extras' => $extras];
	}//end halOutcome()

	/**
	 * The tier the integration is configured for.
	 *
	 * @param string $integration The integration.
	 *
	 * @return string The tier.
	 */
	private function halTier(string $integration): string {
		return $this->mode->resolve(integration: $integration, allowed: [IntegrationMode::TEST, IntegrationMode::LIVE]);
	}//end halTier()
}//end trait
