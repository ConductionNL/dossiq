<?php

/**
 * AcController coverage: the caller's own applicatie and the failures behind show and destroy.
 *
 * Pins what `GET applicaties/consumer` answers when the consumer service is
 * gone, when the token names no client and when the list cannot be read, and
 * how a lookup or delete that throws is answered.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/zgw-autorisaties-api/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AcController;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The own-applicatie read and the failing lookups.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\ApplicatieDirectory::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ApplicatieRepresentation::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AutorisatieHandler::class)]
#[CoversClass(\OCA\Dossiq\Controller\AcController::class)]
class AcControllerCoverageTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwService&MockObject
	 */
	private ZgwService $zgwService;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The Authorization header the request carries.
	 *
	 * @var string
	 */
	private string $authorization = '';

	/**
	 * The consumer mapper the service answers, or null when it is not available.
	 *
	 * @var object|null
	 */
	private ?object $mapper = null;

	/**
	 * Build the collaborators; every caller verifies and holds every scope.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->authorization = 'Bearer aaa.' . rtrim(strtr(base64_encode((string)json_encode(['client_id' => 'app-one'])), '+/', '-_'), '=') . '.ccc';
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->zgwService    = $this->createMock(ZgwService::class);
		$this->authOf($this->zgwService)->method('refusal')->willReturn(null);
		$this->authOf($this->zgwService)->method('hasScope')->willReturn(true);
		$this->authOf($this->zgwService)->method('consumers')->willReturnCallback(fn () => $this->mapper);
		$this->partsOf($this->zgwService)->method('baseUrl')->willReturn('https://host/autorisaties/v1/applicaties');
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return AcController
	 */
	private function controller(): AcController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($name === 'Authorization' ? $this->authorization : ''));

		return new AcController('dossiq', $request, $this->zgwService, $this->createMock(IL10N::class), $this->logger);
	}//end controller()

	/**
	 * A consumer the representation can map.
	 *
	 * @param string $uuid The uuid.
	 * @param string $name The primary clientId.
	 *
	 * @return object
	 */
	private static function consumer(string $uuid, string $name): object {
		return new class($uuid, $name) {
			/**
			 * @param string $uuid The uuid.
			 * @param string $name The name.
			 */
			public function __construct(public string $uuid, public string $name) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => $this->uuid, 'name' => $this->name, 'description' => 'Label'];
			}

			/**
			 * @return array<string, mixed>|null
			 */
			public function getAuthorizationConfiguration(): ?array {
				return null;
			}
		};
	}//end consumer()

	/**
	 * A mapper whose findAll answers the callback and whose delete may throw.
	 *
	 * @param \Closure(array<string, mixed>): array<int, object> $findAll The findAll answer.
	 * @param \Throwable|null                                     $failDelete What delete throws, if anything.
	 *
	 * @return object
	 */
	private static function mapper(\Closure $findAll, ?\Throwable $failDelete = null): object {
		return new class($findAll, $failDelete) {
			/**
			 * Entities deleted.
			 *
			 * @var array<int, object>
			 */
			public array $deleted = [];

			/**
			 * @param \Closure        $findAll    The findAll answer.
			 * @param \Throwable|null $failDelete What delete throws.
			 */
			public function __construct(private \Closure $findAll, private ?\Throwable $failDelete) {
			}

			/**
			 * @param array<string, mixed> $filters The filters.
			 *
			 * @return array<int, object>
			 */
			public function findAll(array $filters = []): array {
				return ($this->findAll)($filters);
			}

			/**
			 * @param object $entity The entity.
			 *
			 * @return void
			 */
			public function delete(object $entity): void {
				if ($this->failDelete !== null) {
					throw $this->failDelete;
				}

				$this->deleted[] = $entity;
			}
		};
	}//end mapper()

	/**
	 * The caller's own applicatie is the consumer its token names.
	 *
	 * @return void
	 */
	public function testOwnApplicatieListsTheCallersConsumer(): void {
		$this->mapper = self::mapper(
			static fn (array $filters): array => ($filters === ['name' => 'app-one'] || $filters === [] ? [self::consumer('u-1', 'app-one')] : [])
		);

		$response = $this->controller()->show('consumer');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $response->getData()['count']);
		$this->assertSame('https://host/autorisaties/v1/applicaties/u-1', $response->getData()['results'][0]['url']);
	}//end testOwnApplicatieListsTheCallersConsumer()

	/**
	 * Without a consumer service the own applicatie is a 503.
	 *
	 * @return void
	 */
	public function testOwnApplicatieWithoutTheConsumerServiceIsUnavailable(): void {
		$response = $this->controller()->show('consumer');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['detail' => 'Consumer service not available'], $response->getData());
	}//end testOwnApplicatieWithoutTheConsumerServiceIsUnavailable()

	/**
	 * A token that names no client is a 404 and lists nothing.
	 *
	 * @return void
	 */
	public function testOwnApplicatieOfAnUnreadableTokenIsNotFound(): void {
		$this->authorization = 'Bearer not-a-jwt';
		$this->mapper        = self::mapper(static fn (array $filters): array => throw new RuntimeException('must not list'));

		$response = $this->controller()->show('consumer');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['detail' => 'Not found'], $response->getData());
	}//end testOwnApplicatieOfAnUnreadableTokenIsNotFound()

	/**
	 * A list that cannot be read is logged and answered as a 500.
	 *
	 * @return void
	 */
	public function testOwnApplicatieThatCannotBeListedIsAServerError(): void {
		$failure      = new RuntimeException('db gone');
		$this->mapper = self::mapper(static fn (array $filters): array => throw $failure);
		$this->logger->expects($this->once())->method('error')->with('AC consumer error: db gone', ['exception' => $failure]);

		$response = $this->controller()->show('consumer');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['detail' => 'Internal server error'], $response->getData());
	}//end testOwnApplicatieThatCannotBeListedIsAServerError()

	/**
	 * A lookup that throws is logged and answered as a 404.
	 *
	 * @return void
	 */
	public function testShowOfALookupThatThrowsIsNotFound(): void {
		$failure      = new RuntimeException('db gone');
		$this->mapper = self::mapper(static fn (array $filters): array => throw $failure);
		$this->logger->expects($this->once())->method('error')->with('AC show error: db gone', ['exception' => $failure]);

		$response = $this->controller()->show('u-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['detail' => 'Not found'], $response->getData());
	}//end testShowOfALookupThatThrowsIsNotFound()

	/**
	 * A delete that throws is logged and answered as a 400 with its message.
	 *
	 * @return void
	 */
	public function testDestroyThatThrowsIsABadRequest(): void {
		$failure      = new RuntimeException('still referenced');
		$this->mapper = self::mapper(
			static fn (array $filters): array => ($filters === ['uuid' => 'u-1'] ? [self::consumer('u-1', 'app-one')] : []),
			$failure
		);
		$this->logger->expects($this->once())->method('error')->with('AC delete error: still referenced', ['exception' => $failure]);

		$response = $this->controller()->destroy('u-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['detail' => 'still referenced'], $response->getData());
		$this->assertSame([], $this->mapper->deleted);
	}//end testDestroyThatThrowsIsABadRequest()
}//end class
