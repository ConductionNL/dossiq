<?php

/**
 * ZgwJwtValidator: building it resolves OpenRegister's services from the
 * server, and a mapper that fails reads as an unknown issuer.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ZgwAuthValidationException;
use OCA\Dossiq\Service\ZgwJwtValidator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The validator's construction and its issuer lookup failing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ZgwJwtValidator::class)]
final class ZgwJwtValidatorCoverageTest extends TestCase {

	/**
	 * The shared secret.
	 *
	 * @var string
	 */
	private const SECRET = 'gedeeld-geheim';

	/**
	 * The server container before the test.
	 *
	 * @var object
	 */
	private object $server;

	/**
	 * Keep the server.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->server = \OC::$server;
	}//end setUp()

	/**
	 * Put the server back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server = $this->server;
		parent::tearDown();
	}//end tearDown()

	/**
	 * A server answering the given services by name.
	 *
	 * @param array<string, object> $services The services.
	 *
	 * @return object
	 */
	private function serverWith(array $services): object {
		return new class($services) {
			/**
			 * Constructor.
			 *
			 * @param array<string, object> $services The services.
			 */
			public function __construct(private array $services) {
			}//end __construct()

			/**
			 * Resolve a service, or fail.
			 *
			 * @param string $name The service.
			 *
			 * @return object
			 */
			public function get(string $name): object {
				if (isset($this->services[$name]) === false) {
					throw new RuntimeException('Could not resolve '.$name);
				}

				return $this->services[$name];
			}//end get()
		};
	}//end serverWith()

	/**
	 * A signed token.
	 *
	 * @param array<string, mixed> $payload The claims.
	 *
	 * @return string The Authorization header value.
	 */
	private function token(array $payload): string {
		$b64    = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
		$header = $b64((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$body   = $b64((string)json_encode($payload));

		return 'Bearer '.$header.'.'.$body.'.'.$b64(hash_hmac('sha256', $header.'.'.$body, self::SECRET, true));
	}//end token()

	/**
	 * A consumer holding the shared secret, and a mapper that finds it for any issuer.
	 *
	 * @return array{0: object, 1: object}
	 */
	private function consumerAndMapper(): array {
		$consumer = new class(self::SECRET) {
			/**
			 * Constructor.
			 *
			 * @param string $secret The secret.
			 */
			public function __construct(private string $secret) {
			}//end __construct()

			/**
			 * The configuration.
			 *
			 * @return array<string, string>
			 */
			public function getAuthorizationConfiguration(): array {
				return ['publicKey' => $this->secret];
			}//end getAuthorizationConfiguration()
		};
		$mapper = new class($consumer) {
			/**
			 * The filters asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param object $consumer The consumer.
			 */
			public function __construct(private object $consumer) {
			}//end __construct()

			/**
			 * Find consumers.
			 *
			 * @param array<string, mixed> $filters The filters.
			 *
			 * @return array<int, object>
			 */
			public function findAll(array $filters): array {
				$this->asked[] = $filters;
				return [$this->consumer];
			}//end findAll()
		};

		return [$consumer, $mapper];
	}//end consumerAndMapper()

	/**
	 * Without OpenRegister the validator logs once and refuses every token as unavailable.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItLogsAndRefuses(): void {
		\OC::$server = $this->serverWith(services: []);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ZgwJwtValidator: OpenRegister services not available',
			['exception' => 'Could not resolve OCA\OpenRegister\Db\ConsumerMapper']
		);

		$validator = new ZgwJwtValidator(logger: $logger);

		$this->expectException(ZgwAuthValidationException::class);
		$this->expectExceptionMessage('Authorization service is unavailable');
		$validator->consumerFor($this->token(['iss' => 'client-a', 'iat' => time()]));
	}//end testWithoutOpenRegisterItLogsAndRefuses()

	/**
	 * With OpenRegister the validator finds the consumer through the resolved mapper and times the token on the platform.
	 *
	 * @return void
	 */
	public function testTheResolvedServicesAreUsed(): void {
		[$consumer, $mapper] = $this->consumerAndMapper();
		$authorization = new class {
			/**
			 * The payloads checked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $checked = [];

			/**
			 * Record the payload.
			 *
			 * @param array<string, mixed> $payload The payload.
			 *
			 * @return void
			 */
			public function validatePayload(array $payload): void {
				$this->checked[] = $payload;
			}//end validatePayload()
		};
		\OC::$server = $this->serverWith(
			services: [
				'OCA\OpenRegister\Db\ConsumerMapper' => $mapper,
				'OCA\OpenRegister\Service\AuthorizationService' => $authorization,
			]
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$payload = ['iss' => 'client-a', 'iat' => 1];
		$this->assertSame($consumer, (new ZgwJwtValidator(logger: $logger))->consumerFor($this->token($payload)));
		$this->assertSame([['name' => 'client-a']], $mapper->asked);
		$this->assertSame([$payload], $authorization->checked);
	}//end testTheResolvedServicesAreUsed()

	/**
	 * A mapper that fails is logged and the issuer reads as unknown.
	 *
	 * @return void
	 */
	public function testAFailingMapperReadsAsAnUnknownIssuer(): void {
		$mapper = new class {
			/**
			 * Always fails.
			 *
			 * @param array<string, mixed> $filters Ignored.
			 *
			 * @return never
			 */
			public function findAll(array $filters): never {
				throw new RuntimeException('database gone');
			}//end findAll()
		};
		\OC::$server = $this->serverWith(
			services: [
				'OCA\OpenRegister\Db\ConsumerMapper' => $mapper,
				'OCA\OpenRegister\Service\AuthorizationService' => new \stdClass(),
			]
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ZgwJwtValidator: failed to find consumer for issuer client-a',
			['exception' => 'database gone']
		);

		$this->expectException(ZgwAuthValidationException::class);
		$this->expectExceptionMessage('Unknown issuer');
		(new ZgwJwtValidator(logger: $logger))->consumerFor($this->token(['iss' => 'client-a', 'iat' => time()]));
	}//end testAFailingMapperReadsAsAnUnknownIssuer()

	/**
	 * An authorisation service offering neither timing check leaves the local check in charge.
	 *
	 * @return void
	 */
	public function testAPlatformWithoutATimingCheckFallsBackToTheLocalCheck(): void {
		[, $mapper] = $this->consumerAndMapper();
		\OC::$server = $this->serverWith(
			services: [
				'OCA\OpenRegister\Db\ConsumerMapper' => $mapper,
				'OCA\OpenRegister\Service\AuthorizationService' => new \stdClass(),
			]
		);
		$validator = new ZgwJwtValidator(logger: $this->createMock(LoggerInterface::class));

		$this->expectException(ZgwAuthValidationException::class);
		$this->expectExceptionMessage('The token has no time of creation');
		$validator->consumerFor($this->token(['iss' => 'client-a']));
	}//end testAPlatformWithoutATimingCheckFallsBackToTheLocalCheck()
}//end class
