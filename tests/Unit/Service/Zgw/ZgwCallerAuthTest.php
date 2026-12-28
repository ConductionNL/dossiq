<?php

/**
 * ZgwCallerAuthTest
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ApiCredentialResolver;
use OCA\Dossiq\Service\Zgw\ZgwCallerAuth;
use OCA\Dossiq\Service\ZgwAuthValidationException;
use OCA\Dossiq\Tests\Support\ConnectionRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The credential check and the scope answers of a ZGW caller.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwCallerAuth::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ConsumerScopes::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\CredentialRefusal::class)]
class ZgwCallerAuthTest extends TestCase {

	/**
	 * The warnings logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * The auth over a resolver double and a mapper that knows `client-a` with these scopes.
	 *
	 * @param ApiCredentialResolver $resolver   The resolver double.
	 * @param array|null            $authConfig The consumer's configuration, or null for no mapper.
	 *
	 * @return ZgwCallerAuth
	 */
	private function auth(ApiCredentialResolver $resolver, ?array $authConfig = null): ZgwCallerAuth {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		$mapper = null;
		if ($authConfig !== null) {
			$mapper = new class ($authConfig) {
				/**
				 * Constructor.
				 *
				 * @param array $config The configuration.
				 */
				public function __construct(private array $config) {
				}

				/**
				 * The consumers with this name.
				 *
				 * @param array<string, mixed> $filters The filters.
				 *
				 * @return array<int, object>
				 */
				public function findAll(array $filters): array {
					if ($filters['name'] !== 'client-a') {
						return [];
					}

					return [new class ($this->config) {
						/**
						 * Constructor.
						 *
						 * @param array $config The configuration.
						 */
						public function __construct(private array $config) {
						}

						/**
						 * The configuration.
						 *
						 * @return array
						 */
						public function getAuthorizationConfiguration(): array {
							return $this->config;
						}
					},
					];
				}
			};
		}//end if

		return new ZgwCallerAuth(credentials: $resolver, consumerMapper: $mapper, logger: $logger);
	}//end auth()

	/**
	 * A request whose bearer token carries these claims.
	 *
	 * @param array $claims The JWT claims.
	 *
	 * @return ConnectionRequest
	 */
	private static function request(array $claims = []): ConnectionRequest {
		$token = 'eyJhbGciOiJIUzI1NiJ9.' . base64_encode((string)json_encode($claims)) . '.sig';
		return new ConnectionRequest(headers: ['Authorization' => 'Bearer ' . $token]);
	}//end request()

	/**
	 * A caller that resolves is let through.
	 *
	 * @return void
	 */
	public function testResolvedCallerIsLetThrough(): void {
		$resolver = $this->createMock(originalClassName: ApiCredentialResolver::class);
		$resolver->method('resolve')->willReturn(new \stdClass());

		$this->assertNull(actual: $this->auth(resolver: $resolver)->refusal(request: self::request()));
		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testResolvedCallerIsLetThrough()

	/**
	 * No credential at all is a 401 in the ZGW error shape, with nothing logged.
	 *
	 * @return void
	 */
	public function testNoCredentialIsA401(): void {
		$resolver = $this->createMock(originalClassName: ApiCredentialResolver::class);
		$resolver->method('resolve')->willReturn(null);

		$response = $this->auth(resolver: $resolver)->refusal(request: self::request());

		$this->assertSame(expected: 401, actual: $response?->getStatus());
		$this->assertSame(
			expected: [
				'type' => 'NotAuthenticated',
				'code' => 'not_authenticated',
				'title' => 'Authenticatiegegevens zijn niet geldig.',
				'status' => 401,
				'detail' => 'Authenticatiegegevens zijn niet opgegeven.',
			],
			actual: $response?->getData()
		);
		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testNoCredentialIsA401()

	/**
	 * A refused credential is a 401 naming why, and the failure is logged.
	 *
	 * @return void
	 */
	public function testRefusedCredentialNamesWhy(): void {
		$resolver = $this->createMock(originalClassName: ApiCredentialResolver::class);
		$resolver->method('resolve')->willThrowException(new ZgwAuthValidationException(message: 'Unknown API key'));

		$response = $this->auth(resolver: $resolver)->refusal(request: self::request());

		$this->assertSame(expected: 401, actual: $response?->getStatus());
		$this->assertSame(expected: 'The API key is not known.', actual: $response?->getData()['detail']);
		$this->assertSame(expected: ['ZGW authentication failed: Unknown API key'], actual: $this->warnings);
	}//end testRefusedCredentialNamesWhy()

	/**
	 * The scope answers come from the consumer the token names; an unknown one gets nothing.
	 *
	 * @return void
	 */
	public function testScopesAreTheNamedConsumers(): void {
		$zrc  = ['component' => 'zrc', 'scopes' => ['zaken.lezen']];
		$auth = $this->auth(resolver: $this->createMock(originalClassName: ApiCredentialResolver::class), authConfig: ['scopes' => [$zrc]]);

		$known   = self::request(claims: ['client_id' => 'client-a']);
		$unknown = self::request(claims: ['client_id' => 'client-b']);

		$this->assertTrue(condition: $auth->hasScope(request: $known, component: 'zrc', scope: 'zaken.lezen'));
		$this->assertFalse(condition: $auth->hasScope(request: $known, component: 'drc', scope: 'zaken.lezen'));
		$this->assertSame(expected: [$zrc], actual: $auth->authorisaties(request: $known, component: 'zrc'));
		$this->assertFalse(condition: $auth->hasScope(request: $unknown, component: 'zrc', scope: 'zaken.lezen'));
	}//end testScopesAreTheNamedConsumers()

	/**
	 * Without OpenRegister's mapper nothing is granted.
	 *
	 * @return void
	 */
	public function testNoMapperGrantsNothing(): void {
		$auth = $this->auth(resolver: $this->createMock(originalClassName: ApiCredentialResolver::class));

		$this->assertFalse(condition: $auth->hasScope(request: self::request(claims: ['client_id' => 'client-a']), component: 'zrc', scope: 'zaken.lezen'));
	}//end testNoMapperGrantsNothing()

	/**
	 * The consumer store it was built with is the one callers read and write.
	 *
	 * @return void
	 */
	public function testConsumersIsTheMapperItWasBuiltWith(): void {
		$mapper = new \stdClass();
		$auth   = new ZgwCallerAuth(
			credentials: $this->createMock(originalClassName: ApiCredentialResolver::class),
			consumerMapper: $mapper,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: $mapper, actual: $auth->consumers());
		$this->assertNull(actual: $this->auth(resolver: $this->createMock(originalClassName: ApiCredentialResolver::class))->consumers());
	}//end testConsumersIsTheMapperItWasBuiltWith()
}//end class
