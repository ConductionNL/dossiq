<?php

/**
 * Who calls a ZGW endpoint: the credential check and the consumer's scopes.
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

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Answers whether a ZGW request's caller resolves to an OpenRegister consumer
 * (a 401 in the ZGW error shape when it does not) and which scopes that
 * consumer holds.
 *
 * Asks the same resolver the ZGW middleware asks, so a caller the middleware
 * let through with an API key or certificate is accepted here too; within one
 * request the consumer is resolved and bound once.
 *
 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md#requirement-the-caller-may-present-a-jwt-an-api-key-or-a-client-certificate-req-paa-02
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwCallerAuth {

	/**
	 * The scope reader over the ConsumerMapper, built on first use.
	 *
	 * @var ConsumerScopes|null
	 */
	private ?ConsumerScopes $scopes = null;

	/**
	 * Constructor.
	 *
	 * @param ApiCredentialResolver $credentials    Resolves a JWT, API key or certificate to a consumer.
	 * @param object|null           $consumerMapper OpenRegister's ConsumerMapper, null when OpenRegister is absent.
	 * @param LoggerInterface       $logger         The logger.
	 */
	public function __construct(
		private readonly ApiCredentialResolver $credentials,
		private readonly ?object $consumerMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * OpenRegister's ConsumerMapper, the store of the registered API callers.
	 *
	 * @return object|null The mapper, or null when OpenRegister is absent.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function consumers(): ?object {
		return $this->consumerMapper;
	}//end consumers()

	/**
	 * The 401 answer for a request whose caller does not resolve, or null when it resolves.
	 *
	 * @param IRequest $request The request object
	 *
	 * @return JSONResponse|null 401 response on failure, null on success
	 *
	 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md#requirement-the-caller-may-present-a-jwt-an-api-key-or-a-client-certificate-req-paa-02
	 */
	public function refusal(IRequest $request): ?JSONResponse {
		try {
			$consumer = $this->credentials->resolve(request: $request);
		} catch (\Throwable $e) {
			$this->logger->warning('ZGW authentication failed: ' . $e->getMessage(), ['app' => 'dossiq']);
			return $this->notAuthenticated(detail: (new CredentialRefusal())->messageFor(failure: $e));
		}

		if ($consumer === null) {
			return $this->notAuthenticated(detail: 'Authenticatiegegevens zijn niet opgegeven.');
		}

		return null;
	}//end refusal()

	/**
	 * Whether the consumer behind the request holds this scope for this component.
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
		return $this->scopes()->hasScope(request: $request, component: $component, scope: $scope);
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
		return $this->scopes()->authorisaties(request: $request, component: $component);
	}//end authorisaties()

	/**
	 * A 401 answer in the ZGW error shape.
	 *
	 * @param string $detail What the caller is told.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md#requirement-a-calling-system-is-an-openregister-consumer-req-paa-01
	 */
	private function notAuthenticated(string $detail): JSONResponse {
		return new JSONResponse(
			data: [
				'type' => 'NotAuthenticated',
				'code' => 'not_authenticated',
				'title' => 'Authenticatiegegevens zijn niet geldig.',
				'status' => 401,
				'detail' => $detail,
			],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notAuthenticated()

	/**
	 * The scope reader over the ConsumerMapper; built on first use.
	 *
	 * @return ConsumerScopes
	 */
	private function scopes(): ConsumerScopes {
		if ($this->scopes === null) {
			$this->scopes = new ConsumerScopes(consumerMapper: $this->consumerMapper, logger: $this->logger);
		}

		return $this->scopes;
	}//end scopes()
}//end class
