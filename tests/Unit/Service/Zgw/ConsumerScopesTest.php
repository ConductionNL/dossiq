<?php

/**
 * Consumer scopes test.
 *
 * The scopes of the consumer a bearer JWT names, built straight on the
 * reader rather than through ZgwService (ZgwServiceConsumerScopeTest covers
 * that path): every way the consumer cannot be established fails closed, a
 * superuser is unrestricted, and a scoped consumer holds its own component's
 * scopes only. The consumer is looked up by `client_id`, else by `iss`.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ConsumerScopes;
use OCA\Dossiq\Tests\Support\ConnectionRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\ConsumerScopes::class)]
class ConsumerScopesTest extends TestCase {

	/**
	 * The warnings logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Every name the mapper was asked for.
	 *
	 * @var array<int, mixed>
	 */
	public array $askedNames = [];

	/**
	 * The reader over a mapper that knows one consumer, named `client-a`.
	 *
	 * @param array|null|false $authConfig The consumer's configuration; null for no consumer, false for a consumer
	 *                                     without getAuthorizationConfiguration().
	 * @param bool             $throws     Whether the mapper fails.
	 * @param bool             $noMapper   Whether OpenRegister is absent.
	 *
	 * @return ConsumerScopes
	 */
	private function scopes(array|null|false $authConfig, bool $throws = false, bool $noMapper = false): ConsumerScopes {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});
		if ($noMapper === true) {
			return new ConsumerScopes(consumerMapper: null, logger: $logger);
		}

		$mapper = new class ($authConfig, $throws, $this) {
			/**
			 * Constructor.
			 *
			 * @param array|null|false   $authConfig The configuration.
			 * @param bool               $throws     Whether findAll fails.
			 * @param ConsumerScopesTest $test       The test, to record the lookups.
			 */
			public function __construct(private array|null|false $authConfig, private bool $throws, private ConsumerScopesTest $test) {
			}

			/**
			 * The consumers with this name.
			 *
			 * @param array<string, mixed> $filters The filters.
			 *
			 * @return array<int, object>
			 */
			public function findAll(array $filters): array {
				$this->test->askedNames[] = $filters['name'];
				if ($this->throws === true) {
					throw new RuntimeException('db down');
				}

				if ($this->authConfig === null || $filters['name'] !== 'client-a') {
					return [];
				}

				if ($this->authConfig === false) {
					return [new \stdClass()];
				}

				return [new class ($this->authConfig) {
					/**
					 * Constructor.
					 *
					 * @param array<string, mixed> $config The configuration.
					 */
					public function __construct(private array $config) {
					}

					/**
					 * The configuration.
					 *
					 * @return array<string, mixed>
					 */
					public function getAuthorizationConfiguration(): array {
						return $this->config;
					}
				},
				];
			}
		};

		return new ConsumerScopes(consumerMapper: $mapper, logger: $logger);
	}//end scopes()

	/**
	 * A request whose bearer token carries these claims, or a malformed token.
	 *
	 * @param array<string, mixed>|null $claims The claims, null for a token that is no JWT.
	 *
	 * @return ConnectionRequest
	 */
	private static function request(?array $claims): ConnectionRequest {
		$token = 'not-a-jwt';
		if ($claims !== null) {
			$token = 'eyJhbGciOiJIUzI1NiJ9.' . base64_encode((string)json_encode($claims)) . '.sig';
		}

		return new ConnectionRequest(headers: ['Authorization' => 'Bearer ' . $token]);
	}//end request()

	/**
	 * No mapper, a malformed token, no client, an unknown client and a failing mapper all deny on both answers.
	 *
	 * @return void
	 */
	public function testEveryUnestablishedConsumerIsDenied(): void {
		$scoped = ['scopes' => [['component' => 'zrc', 'scopes' => ['zaken.lezen']]]];
		$cases  = [
			'no mapper' => [$this->scopes(authConfig: $scoped, noMapper: true), ['client_id' => 'client-a']],
			'malformed' => [$this->scopes(authConfig: $scoped), null],
			'no client' => [$this->scopes(authConfig: $scoped), ['sub' => 'x']],
			'unknown client' => [$this->scopes(authConfig: $scoped), ['client_id' => 'client-b']],
			'mapper throws' => [$this->scopes(authConfig: $scoped, throws: true), ['client_id' => 'client-a']],
		];

		foreach ($cases as $name => [$scopes, $claims]) {
			$this->assertFalse(condition: $scopes->hasScope(request: self::request(claims: $claims), component: 'zrc', scope: 'zaken.lezen'), message: $name);
			$this->assertSame(expected: [], actual: $scopes->authorisaties(request: self::request(claims: $claims), component: 'zrc'), message: $name);
		}

		$this->assertSame(
			expected: ['Could not check consumer scope: db down', 'Could not get consumer autorisaties: db down'],
			actual: $this->warnings
		);
	}//end testEveryUnestablishedConsumerIsDenied()

	/**
	 * A superuser holds every scope and is unrestricted.
	 *
	 * @return void
	 */
	public function testASuperuserIsUnrestricted(): void {
		$scopes = $this->scopes(authConfig: ['superuser' => true]);

		$this->assertTrue(condition: $scopes->hasScope(request: self::request(claims: ['client_id' => 'client-a']), component: 'drc', scope: 'anything'));
		$this->assertNull(actual: $scopes->authorisaties(request: self::request(claims: ['client_id' => 'client-a']), component: 'drc'));
	}//end testASuperuserIsUnrestricted()

	/**
	 * A scoped consumer holds its component's scopes only, and its autorisaties are that component's entries.
	 *
	 * @return void
	 */
	public function testAScopedConsumerHoldsItsComponentsScopes(): void {
		$zrc    = ['component' => 'zrc', 'scopes' => ['zaken.lezen', 'zaken.aanmaken']];
		$drc    = ['component' => 'drc', 'scopes' => ['documenten.lezen']];
		$scopes = $this->scopes(authConfig: ['superuser' => 'yes', 'scopes' => [$zrc, $drc, ['scopes' => ['zaken.lezen']]]]);
		$request = self::request(claims: ['client_id' => 'client-a']);

		$this->assertTrue(condition: $scopes->hasScope(request: $request, component: 'zrc', scope: 'zaken.aanmaken'));
		$this->assertFalse(condition: $scopes->hasScope(request: $request, component: 'zrc', scope: 'documenten.lezen'));
		$this->assertFalse(condition: $scopes->hasScope(request: $request, component: 'brc', scope: 'zaken.lezen'));
		$this->assertSame(expected: [$zrc], actual: $scopes->authorisaties(request: $request, component: 'zrc'));
		$this->assertSame(expected: [], actual: $scopes->authorisaties(request: $request, component: 'ztc'));
	}//end testAScopedConsumerHoldsItsComponentsScopes()

	/**
	 * The consumer is looked up by client_id, else by iss.
	 *
	 * @return void
	 */
	public function testTheConsumerIsNamedByClientIdElseIssuer(): void {
		$scopes = $this->scopes(authConfig: ['superuser' => true]);

		$this->assertTrue(condition: $scopes->hasScope(request: self::request(claims: ['iss' => 'client-a']), component: 'zrc', scope: 'x'));
		$both = self::request(claims: ['client_id' => 'client-b', 'iss' => 'client-a']);
		$this->assertFalse(condition: $scopes->hasScope(request: $both, component: 'zrc', scope: 'x'));
		$this->assertSame(expected: ['client-a', 'client-b'], actual: $this->askedNames);
	}//end testTheConsumerIsNamedByClientIdElseIssuer()

	/**
	 * A consumer that declares no configuration, or cannot answer one, holds nothing and is restricted.
	 *
	 * @return void
	 */
	public function testAConsumerWithoutConfigurationHoldsNothing(): void {
		foreach ([[], false] as $config) {
			$scopes = $this->scopes(authConfig: $config);

			$request = self::request(claims: ['client_id' => 'client-a']);
			$this->assertFalse(condition: $scopes->hasScope(request: $request, component: 'zrc', scope: 'zaken.lezen'));
			$this->assertSame(expected: [], actual: $scopes->authorisaties(request: $request, component: 'zrc'));
		}

		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testAConsumerWithoutConfigurationHoldsNothing()
}//end class
