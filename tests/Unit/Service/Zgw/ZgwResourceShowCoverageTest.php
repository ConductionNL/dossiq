<?php

/**
 * ZgwResourceShow failure-path and entity-object tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use JsonSerializable;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwResourceShow;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The store failure answer, the mapping failure 404 and entity objects.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceShow::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
final class ZgwResourceShowCoverageTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The ZGW service.
	 *
	 * @var ZgwService&MockObject
	 */
	private ZgwService $zgw;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire the ZGW service and the logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->partsOf(zgw: $this->zgw)->method('baseUrl')->willReturn('https://host.example/besluiten');
	}//end setUp()

	/**
	 * A route on one besluit.
	 *
	 * @return ResourceRoute
	 */
	private function route(): ResourceRoute {
		return new ResourceRoute(
			request: $this->createMock(originalClassName: IRequest::class),
			api: 'besluiten',
			resource: 'besluiten',
			uuid: 'abc'
		);
	}//end route()

	/**
	 * A store whose find answers the given callable.
	 *
	 * @param callable $find The find behaviour.
	 *
	 * @return object
	 */
	private function store(callable $find): object {
		return new class($find) {
			/**
			 * @var callable
			 */
			private $find;

			/**
			 * @param callable $find The find behaviour.
			 */
			public function __construct(callable $find) {
				$this->find = $find;
			}

			/**
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return mixed The row.
			 */
			public function find(string $id, mixed $options = null): mixed {
				return ($this->find)($id);
			}
		};
	}//end store()

	/**
	 * A store that throws answers the ZGW service's store failure for `ZGW show`.
	 *
	 * @return void
	 */
	public function testStoreFailureIsTheServiceAnswer(): void {
		$error = new RuntimeException('db down');
		$marker = new JSONResponse(data: ['detail' => 'store'], statusCode: 503);
		$this->answersOf(zgw: $this->zgw)->expects($this->once())
			->method('storeFailure')
			->with($error, 'ZGW show', 'besluiten abc')
			->willReturn($marker);

		$show = new ZgwResourceShow(
			zgw: $this->zgw,
			objectService: $this->store(find: static fn () => throw $error),
			logger: $this->logger
		);

		$response = $show->show(route: $this->route(), mappingConfig: ['sourceRegister' => '1', 'sourceSchema' => '2'], records: null);

		$this->assertSame(expected: $marker, actual: $response);
	}//end testStoreFailureIsTheServiceAnswer()

	/**
	 * A mapping that throws is logged and answered with a 404.
	 *
	 * @return void
	 */
	public function testMappingFailureIsLoggedAsNotFound(): void {
		$this->mappingOf(zgw: $this->zgw)->method('outboundEntity')->willThrowException(new RuntimeException('no mapping'));
		$this->logger->expects($this->once())
			->method('error')
			->with('ZGW show error: no mapping', $this->callback(callback: static fn (array $ctx): bool => $ctx['exception'] instanceof RuntimeException));

		$show = new ZgwResourceShow(
			zgw: $this->zgw,
			objectService: $this->store(find: static fn (): array => ['id' => 'abc']),
			logger: $this->logger
		);

		$response = $show->show(route: $this->route(), mappingConfig: ['sourceRegister' => '1', 'sourceSchema' => '2'], records: null);

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Not found'], actual: $response->getData());
	}//end testMappingFailureIsLoggedAsNotFound()

	/**
	 * An entity object is serialised before it is mapped outbound.
	 *
	 * @return void
	 */
	public function testEntityObjectIsSerialisedBeforeMapping(): void {
		$this->mappingOf(zgw: $this->zgw)->method('outboundEntity')->willReturn((object)['name' => 'out']);
		$this->mappingOf(zgw: $this->zgw)->expects($this->once())
			->method('outbound')
			->willReturnCallback(static fn (array $objectData): array => ['mapped' => $objectData['id']]);

		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'entity-abc'];
			}
		};

		$show = new ZgwResourceShow(
			zgw: $this->zgw,
			objectService: $this->store(find: static fn (): object => $entity),
			logger: $this->logger
		);

		$response = $show->show(route: $this->route(), mappingConfig: ['sourceRegister' => '1', 'sourceSchema' => '2'], records: null);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['mapped' => 'entity-abc'], actual: $response->getData());
	}//end testEntityObjectIsSerialisedBeforeMapping()
}//end class
