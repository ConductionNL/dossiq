<?php

/**
 * The ZGW scopes of the consumer a request's bearer JWT names.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Answers which ZGW scopes the consumer behind a request holds, failing closed.
 *
 * No mapper, a malformed JWT, no client_id/iss, no matching consumer and an
 * error while reading all deny: never a scope, never the unrestricted answer.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ConsumerScopes {

	/**
	 * Constructor.
	 *
	 * @param object|null     $consumerMapper OpenRegister's ConsumerMapper, null when OpenRegister is absent.
	 * @param LoggerInterface $logger         The logger.
	 */
	public function __construct(
		private readonly ?object $consumerMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the consumer holds this scope for this component.
	 *
	 * @param IRequest $request   The request object
	 * @param string   $component The ZGW component (e.g. 'zrc', 'ztc', 'brc', 'drc')
	 * @param string   $scope     The required scope
	 *
	 * @return bool True if the consumer has the scope or heeftAlleAutorisaties
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function hasScope(IRequest $request, string $component, string $scope): bool {
		try {
			// H2: Fail closed — no mapper, a malformed JWT, no client_id/iss or no matching
			// consumer all deny, never grant.
			return $this->grants(authConfig: $this->authConfig(request: $request), wanted: ['component' => $component, 'scope' => $scope]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Could not check consumer scope: ' . $e->getMessage()
			);
			// Fail closed (CWE-863): on error, deny the scope rather than grant it.
			return false;
		}//end try
	}//end hasScope()

	/**
	 * The consumer's autorisaties for a component, or null when it is unrestricted.
	 *
	 * @param IRequest $request   The request object
	 * @param string   $component The ZGW component (e.g. 'zrc')
	 *
	 * @return array|null Array of autorisatie entries, or null if unrestricted
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function authorisaties(IRequest $request, string $component): ?array {
		try {
			// H2: Fail closed — no mapper, a malformed JWT, no client_id/iss or no matching
			// consumer all return the empty set (restricted), never null (unrestricted).
			return $this->restrictions(authConfig: $this->authConfig(request: $request), component: $component);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Could not get consumer autorisaties: ' . $e->getMessage()
			);
			// Fail closed (CWE-863): on error, return an empty authorisation set
			// (caller treats [] as "no scopes granted" → deny) rather than null,
			// which the caller treats as "unrestricted / allow all".
			return [];
		}//end try
	}//end authorisaties()

	/**
	 * Whether one of the consumer's autorisaties for the component lists the scope.
	 *
	 * @param array|null           $authConfig The consumer's authorisation configuration, null when none matches
	 * @param array<string, string> $wanted     The ZGW `component` and the required `scope`
	 *
	 * @return bool True when a scope entry of the component holds the scope
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function grants(?array $authConfig, array $wanted): bool {
		if ($authConfig === null) {
			return false;
		}

		if (($authConfig['superuser'] ?? false) === true) {
			return true;
		}

		$holding = array_filter(
			$this->entriesOf(authConfig: $authConfig, component: $wanted['component']),
			static fn(mixed $auth): bool => in_array($wanted['scope'], $auth['scopes'] ?? [], true) === true
		);

		return $holding !== [];
	}//end grants()

	/**
	 * The autorisaties a consumer is restricted to: none without a consumer, null for a superuser.
	 *
	 * @param array|null $authConfig The consumer's authorisation configuration, null when none matches
	 * @param string     $component  The ZGW component
	 *
	 * @return array|null The entries, [] when nothing is granted, null when unrestricted
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function restrictions(?array $authConfig, string $component): ?array {
		if ($authConfig === null) {
			return [];
		}

		if (($authConfig['superuser'] ?? false) === true) {
			return null;
		}

		return $this->entriesOf(authConfig: $authConfig, component: $component);
	}//end restrictions()

	/**
	 * The consumer's autorisatie entries for one component.
	 *
	 * @param array  $authConfig The consumer's authorisation configuration
	 * @param string $component  The ZGW component
	 *
	 * @return array The entries naming the component
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function entriesOf(array $authConfig, string $component): array {
		$result = [];
		foreach (($authConfig['scopes'] ?? []) as $auth) {
			if (($auth['component'] ?? '') === $component) {
				$result[] = $auth;
			}
		}

		return $result;
	}//end entriesOf()

	/**
	 * The authorisation configuration of the consumer a request's bearer JWT names.
	 *
	 * Errors from the mapper propagate, so each caller keeps its own fail-closed answer.
	 *
	 * @param IRequest $request The request object
	 *
	 * @return array|null The configuration (empty when the consumer declares none), or null when
	 *                    the mapper is unavailable, the JWT is malformed, it names no client, or
	 *                    no consumer matches
	 */
	private function authConfig(IRequest $request): ?array {
		if ($this->consumerMapper === null) {
			return null;
		}

		$clientId = $this->clientIdOf(request: $request);
		if ($clientId === null) {
			return null;
		}

		$consumers = $this->consumerMapper->findAll(filters: ['name' => $clientId]);
		if (empty($consumers) === true) {
			return null;
		}

		return $this->configOf(consumer: $consumers[0]);
	}//end authConfig()

	/**
	 * The authorisation configuration one consumer declares.
	 *
	 * @param object $consumer The consumer.
	 *
	 * @return array The configuration, empty when the consumer declares none.
	 */
	private function configOf(object $consumer): array {
		if (method_exists($consumer, 'getAuthorizationConfiguration') === false) {
			return [];
		}

		return $consumer->getAuthorizationConfiguration() ?? [];
	}//end configOf()

	/**
	 * The client the request's bearer token names, from its (unverified) payload.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return mixed The `client_id` (else `iss`) claim, or null when the token is malformed or names none.
	 */
	private function clientIdOf(IRequest $request): mixed {
		$parts = explode('.', str_replace('Bearer ', '', $request->getHeader('Authorization')));
		if (count($parts) !== 3) {
			return null;
		}

		$payload = json_decode(base64_decode($parts[1]), true);

		return ($payload['client_id'] ?? ($payload['iss'] ?? null));
	}//end clientIdOf()
}//end class
