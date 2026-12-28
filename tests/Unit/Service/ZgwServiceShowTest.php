<?php

/**
 * ZgwService shows one object of a ZGW resource: the read, the not-found and failure answers and the mapping.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\StoreFailureAnswer;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Tests\Support\PlainEntitiesFieldMapping;

/**
 * Characterisation of `handleShow()` through its public entry, written on the single class first.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\StoreFailureAnswer::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwErrorAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceShow::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
final class ZgwServiceShowTest extends TestCase {

	/**
	 * The object asked for.
	 *
	 * @var string
	 */
	private const UUID = '33333333-3333-4333-8333-333333333333';

	/**
	 * What the logger was told, as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * The store the last service reads.
	 *
	 * @var object|null
	 */
	private ?object $store = null;

	/**
	 * The service over a store answering $answer (a Throwable is thrown) and a mapping that fails when $mappingFails.
	 *
	 * @param mixed $answer       The store's find answer.
	 * @param bool  $mappingFails Whether the outbound mapping throws.
	 *
	 * @return ZgwService
	 */
	private function service(mixed $answer, bool $mappingFails = false): ZgwService {
		$store = new class($answer) {
			/**
			 * The ids and find options asked for.
			 *
			 * @var array<int, array{0: string, 1: mixed}>
			 */
			public array $found = [];

			/**
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The find options.
			 *
			 * @return mixed The answer.
			 */
			public function find(string $id, mixed $options = null): mixed {
				$this->found[] = [$id, $options];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};

		$this->store = $store;

		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(
			['sourceRegister' => '5', 'sourceSchema' => '50', 'zgwResource' => 'zaak', 'mappingFails' => $mappingFails]
		);

		$logged = &$this->logged;
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['error', 'warning', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string|\Stringable $message) use (&$logged, $level): void {
					$logged[] = [$level, (string)$message];
				}
			);
		}

		$service = (new \ReflectionClass(objectOrClass: ShowZgwService::class))->newInstanceWithoutConstructor();
		\Closure::bind(
			static function () use ($service, $store, $logger, $mappings): void {
				$service->fieldMapping = new ZgwFieldMapping(mappingService: null);
				$service->logger            = $logger;
				$service->objectService     = $store;
				$service->zgwMappingService = $mappings;
				$service->operations = new \OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory(pagination: (new \ReflectionClass(objectOrClass: \OCA\Dossiq\Service\ZgwPaginationHelper::class))->newInstanceWithoutConstructor(), rules: (new \ReflectionClass(objectOrClass: \OCA\Dossiq\Service\ZgwBusinessRulesService::class))->newInstanceWithoutConstructor(), logger: $logger);
			},
			null,
			ZgwService::class
		)();

		return $service;
	}//end service()

	/**
	 * A show request on UUID.
	 *
	 * @return IRequest
	 */
	private function request(): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn([]);
		$request->method('getServerHost')->willReturn('host.example');
		$request->method('getServerProtocol')->willReturn('https');

		return $request;
	}//end request()

	/**
	 * A stored object, array or serialised, is read in the mapping's register and schema and mapped with the base URL.
	 *
	 * @return void
	 */
	public function testAStoredObjectIsReadAndMapped(): void {
		$row = new class implements \JsonSerializable {
			/**
			 * @return array The row.
			 */
			public function jsonSerialize(): array {
				return ['id' => ZgwServiceShowTest::uuid()];
			}
		};
		$service = $this->service(answer: $row);

		$response = $service->resources()->show($this->request(), 'zaken', 'zaken', self::UUID);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(
			expected: ['mapped' => self::UUID, 'baseUrl' => 'https://host.example/index.php/apps/dossiq/api/zgw/zaken/v1/zaken'],
			actual: $response->getData()
		);
		$store = $this->store;
		self::assertSame(expected: self::UUID, actual: $store->found[0][0]);
		self::assertSame(expected: '5', actual: $store->found[0][1]->register);
		self::assertSame(expected: '50', actual: $store->found[0][1]->schema);
	}//end testAStoredObjectIsReadAndMapped()

	/**
	 * Nothing stored is the 404; a failing read is the store failure answer for 'ZGW show' of that object.
	 *
	 * @return void
	 */
	public function testNothingStoredIsA404AndAFailingReadTheStoreFailureAnswer(): void {
		$missing = $this->service(answer: null)->resources()->show($this->request(), 'zaken', 'zaken', self::UUID);
		self::assertSame(expected: 404, actual: $missing->getStatus());
		self::assertSame(expected: ['detail' => 'Not found'], actual: $missing->getData());

		$error = new \RuntimeException('database gone');
		$failed = $this->service(answer: $error)->resources()->show($this->request(), 'zaken', 'zaken', self::UUID);
		$expected = (new StoreFailureAnswer(logger: new NullLogger()))->respond(error: $error, operation: 'ZGW show', object: 'zaken '.self::UUID);
		self::assertSame(expected: $expected->getStatus(), actual: $failed->getStatus());
		self::assertSame(expected: $expected->getData(), actual: $failed->getData());
	}//end testNothingStoredIsA404AndAFailingReadTheStoreFailureAnswer()

	/**
	 * A mapping that fails is a 404 and an error in the log.
	 *
	 * @return void
	 */
	public function testAFailingMappingIsA404(): void {
		$response = $this->service(answer: ['id' => self::UUID], mappingFails: true)->resources()->show($this->request(), 'zaken', 'zaken', self::UUID);

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'Not found'], actual: $response->getData());
		self::assertContains(needle: ['error', 'ZGW show error: mapping broke'], haystack: $this->logged);
	}//end testAFailingMappingIsA404()

	/**
	 * The object asked for, for the serialised row.
	 *
	 * @return string
	 */
	public static function uuid(): string {
		return self::UUID;
	}//end uuid()
}//end class

/**
 * ZgwService whose mapping is a marker, so the show path is seen without OpenRegister's mapping engine.
 */
class ShowZgwService extends ZgwService {
	/**
	 * The field mapping with plain entities.
	 *
	 * @var ZgwFieldMapping|null
	 */
	private ?ZgwFieldMapping $plainMapping = null;

	/**
	 * @return ZgwFieldMapping The field mapping whose entities are plain objects.
	 */
	public function fieldMapping(): ZgwFieldMapping {
		return $this->plainMapping ??= new PlainEntitiesFieldMapping(
			inner: parent::fieldMapping(),
			outbound: fn (array $mappingConfig): object => (object)['name' => 'out'],
			run: static function (array $objectData, ZgwOutboundMapping $outbound): array {
				if (($outbound->mappingConfig['mappingFails'] ?? false) === true) {
					throw new \RuntimeException('mapping broke');
				}

				return ['mapped' => $objectData['id'], 'baseUrl' => $outbound->baseUrl];
			},
		);
	}
}//end class
