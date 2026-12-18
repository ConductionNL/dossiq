<?php

/**
 * ZGW JWT Validator.
 *
 * Self-contained JWT (HMAC) validation for the ZGW API surface.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\ZgwJwtValidatorInterface;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Validates ZGW JWT bearer tokens against OpenRegister Consumer credentials.
 *
 * OpenRegister's AuthorizationService::authorizeJwt() is a protected method and
 * cannot be invoked from dossiq. Calling it externally raises a PHP Error
 * ("Call to protected method") which is not an Exception, so the previous
 * try/catch (\Exception) blocks did not catch it — every authenticated ZGW
 * request therefore failed with a 500. This validator reproduces the JWT HMAC
 * verification contract locally, using the Consumer's stored shared secret
 * (publicKey) and OpenRegister's public validatePayload() for iat/exp checks.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */
class ZgwJwtValidator implements ZgwJwtValidatorInterface {
	/**
	 * Map of JWT algorithm names to hash_hmac algorithm strings.
	 *
	 * @var array<string, string>
	 */
	private const HMAC_MAP = [
		'HS256' => 'sha256',
		'HS384' => 'sha384',
		'HS512' => 'sha512',
	];

	/**
	 * The OpenRegister ConsumerMapper (loaded dynamically).
	 *
	 * @var object|null
	 */
	private $consumerMapper = null;

	/**
	 * The OpenRegister AuthorizationService (loaded dynamically, for validatePayload).
	 *
	 * @var object|null
	 */
	private $authorizationService = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
		$this->loadOpenRegisterServices();
	}//end __construct()

	/**
	 * Load OpenRegister services dynamically.
	 *
	 * @return void
	 */
	private function loadOpenRegisterServices(): void {
		try {
			$container = \OC::$server;

			$this->consumerMapper = $container->get('OCA\OpenRegister\Db\ConsumerMapper');
			$this->authorizationService = $container->get('OCA\OpenRegister\Service\AuthorizationService');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwJwtValidator: OpenRegister services not available',
				['exception' => $e->getMessage()]
			);
		}
	}//end loadOpenRegisterServices()

	/**
	 * The consumer a JWT bearer token belongs to, verified, without binding its user.
	 *
	 * Decodes the token, finds the consumer named by its issuer, checks the
	 * signature against that consumer's shared secret and checks `iat`/`exp`.
	 * The caller decides what to do with the consumer; ApiCredentialResolver
	 * binds its user once, whatever the credential.
	 *
	 * @param string $authorization The full Authorization header value
	 *
	 * @return object The OpenRegister consumer
	 *
	 * @throws ZgwAuthValidationException If the token is missing, malformed,
	 *                                    or the signature/payload is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md#requirement-the-caller-may-present-a-jwt-an-api-key-or-a-client-certificate-req-paa-02
	 */
	#[Override]
	public function consumerFor(string $authorization): object {
		if ($this->consumerMapper === null) {
			throw new ZgwAuthValidationException(message: 'Authorization service is unavailable');
		}

		$token = $this->decodeToken(authorization: $authorization);

		if (isset($token['payload']['iss']) === false || empty($token['payload']['iss']) === true) {
			throw new ZgwAuthValidationException(message: 'No issuer mentioned');
		}

		$consumer = $this->findIssuer(issuer: $token['payload']['iss']);
		if ($consumer === null) {
			throw new ZgwAuthValidationException(message: 'Unknown issuer');
		}

		$this->verifySignature(token: $token, authConf: $consumer->getAuthorizationConfiguration());

		// Validate iat/exp via OpenRegister's public payload validator when available,
		// otherwise fall back to a local check.
		$this->validatePayloadTiming(payload: $token['payload']);

		return $consumer;
	}//end consumerFor()

	/**
	 * Split and decode a bearer JWT.
	 *
	 * @param string $authorization The full Authorization header value
	 *
	 * @return array{header: array, payload: array, headerB64: string, payloadB64: string, signatureB64: string}
	 *
	 * @throws ZgwAuthValidationException When the token is missing, not three parts, or its
	 *                                    header or payload does not decode
	 */
	private function decodeToken(string $authorization): array {
		[$headerB64, $payloadB64, $signatureB64] = $this->tokenParts(authorization: $authorization);
		$header = $this->decodedHeader(headerB64: $headerB64);
		$payload = $this->decodedPayload(payloadB64: $payloadB64);

		return [
			'header'       => $header,
			'payload'      => $payload,
			'headerB64'    => $headerB64,
			'payloadB64'   => $payloadB64,
			'signatureB64' => $signatureB64,
		];
	}//end decodeToken()

	/**
	 * The three dot-separated parts of the bearer token.
	 *
	 * @param string $authorization The Authorization header.
	 *
	 * @return array<int, string> The header, payload and signature, base64url encoded.
	 *
	 * @throws ZgwAuthValidationException When there is no token or it is not a JWT.
	 */
	private function tokenParts(string $authorization): array {
		$token = substr(string: $authorization, offset: strlen(string: 'Bearer '));
		if ($token === '') {
			throw new ZgwAuthValidationException(message: 'No token has been provided');
		}

		$parts = explode(separator: '.', string: $token);
		if (count(value: $parts) !== 3) {
			throw new ZgwAuthValidationException(message: 'Invalid JWT format');
		}

		return $parts;
	}//end tokenParts()

	/**
	 * The token's decoded header, which must name its algorithm.
	 *
	 * @param string $headerB64 The base64url encoded header.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws ZgwAuthValidationException When the header is not a JSON object with alg.
	 */
	private function decodedHeader(string $headerB64): array {
		$header = json_decode(json: $this->base64urlDecode(data: $headerB64), associative: true);
		if (is_array(value: $header) === false || isset($header['alg']) === false) {
			throw new ZgwAuthValidationException(message: 'Invalid token header');
		}

		return $header;
	}//end decodedHeader()

	/**
	 * The token's decoded payload.
	 *
	 * @param string $payloadB64 The base64url encoded payload.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws ZgwAuthValidationException When the payload is not a JSON object.
	 */
	private function decodedPayload(string $payloadB64): array {
		$payload = json_decode(json: $this->base64urlDecode(data: $payloadB64), associative: true);
		if (is_array(value: $payload) === false) {
			throw new ZgwAuthValidationException(message: 'Invalid token payload');
		}

		return $payload;
	}//end decodedPayload()

	/**
	 * Check the token's HMAC signature against the consumer's shared secret.
	 *
	 * The consumer's configured algorithm wins over the token header's.
	 *
	 * @param array $token The decoded token (see decodeToken())
	 * @param array|null $authConf The consumer's authorisation configuration
	 *
	 * @return void
	 *
	 * @throws ZgwAuthValidationException When the algorithm is unsupported or the signature differs
	 */
	private function verifySignature(array $token, ?array $authConf): void {
		$algorithm = $authConf['algorithm'] ?? $token['header']['alg'];
		if (isset(self::HMAC_MAP[$algorithm]) === false) {
			throw new ZgwAuthValidationException(message: 'Unsupported token algorithm');
		}

		$signature = $this->base64urlDecode(data: $token['signatureB64']);
		$expected = hash_hmac(self::HMAC_MAP[$algorithm], $token['headerB64'] . '.' . $token['payloadB64'], $authConf['publicKey'] ?? '', true);
		if (hash_equals($expected, $signature) === false) {
			throw new ZgwAuthValidationException(message: 'The token does not match the shared secret');
		}
	}//end verifySignature()

	/**
	 * Validate the iat/exp timing of the payload.
	 *
	 * Delegates to OpenRegister's public validatePayload() when available; this
	 * keeps the expiry window semantics in lock-step with the platform. Falls
	 * back to an equivalent local check if the service is unavailable.
	 *
	 * @param array $payload The decoded JWT payload
	 *
	 * @return void
	 *
	 * @throws ZgwAuthValidationException If the token is expired or missing iat.
	 */
	private function validatePayloadTiming(array $payload): void {
		$check = $this->platformTimingCheck();
		if ($check !== null) {
			try {
				$this->authorizationService->{$check}($payload);
				return;
			} catch (\Throwable $e) {
				throw new ZgwAuthValidationException(message: $e->getMessage());
			}
		}

		if (isset($payload['iat']) === false) {
			throw new ZgwAuthValidationException(message: 'The token has no time of creation');
		}

		$now = time();
		$exp = ($payload['exp'] ?? ((int)$payload['iat'] + 3600));
		if ((int)$exp < $now) {
			throw new ZgwAuthValidationException(message: 'The token has expired');
		}
	}//end validatePayloadTiming()

	/**
	 * The OpenRegister timing check a ZGW token goes through, or null for the local check.
	 *
	 * ZGW clients (VNG practice, Open Zaak) sign `iat` up to a few minutes
	 * ahead, so OpenRegister offers `validateZgwPayload()` with a 300 s
	 * allowance for ZGW consumers; every other consumer keeps the 60 s of
	 * `validatePayload()`. An OpenRegister without the ZGW check falls back to
	 * `validatePayload()`, and without either to the local check.
	 *
	 * @return string|null The method name on the authorisation service, or null when it offers neither.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function platformTimingCheck(): ?string {
		if ($this->authorizationService === null) {
			return null;
		}

		foreach (['validateZgwPayload', 'validatePayload'] as $method) {
			if (method_exists($this->authorizationService, $method) === true) {
				return $method;
			}
		}

		return null;
	}//end platformTimingCheck()

	/**
	 * Find a Consumer entity by issuer name.
	 *
	 * @param string $issuer The JWT issuer (maps to Consumer name)
	 *
	 * @return object|null The Consumer entity or null
	 */
	private function findIssuer(string $issuer): ?object {
		try {
			$consumers = $this->consumerMapper->findAll(filters: ['name' => $issuer]);
			if (count(value: $consumers) > 0) {
				return $consumers[0];
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'ZgwJwtValidator: failed to find consumer for issuer ' . $issuer,
				['exception' => $e->getMessage()]
			);
		}

		return null;
	}//end findIssuer()

	/**
	 * Base64url-decode a string per RFC 7515.
	 *
	 * @param string $data The base64url-encoded string
	 *
	 * @return string The decoded data
	 */
	private function base64urlDecode(string $data): string {
		return (string)base64_decode(string: strtr($data, '-_', '+/'));
	}//end base64urlDecode()
}//end class
