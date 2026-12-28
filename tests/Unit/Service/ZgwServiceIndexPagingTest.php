<?php

/**
 * ZgwService lists one page of a ZGW resource: the window, the search, the mapping and the envelope.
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
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\PlainEntitiesFieldMapping;

/**
 * Characterisation of `handleIndex()` through its public entry, written on the single class first.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwQueryFilters::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceList::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
final class ZgwServiceIndexPagingTest extends TestCase {

	/**
	 * The search parameters the store was asked for.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $searches = [];

	/**
	 * The arguments the pagination envelope was built with.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $wraps = [];

	/**
	 * The service over a store answering $answer, or throwing when $answer is a Throwable.
	 *
	 * @param array|\Throwable     $answer  The store's search answer.
	 * @param array<string, mixed> $mapping The mapping configuration.
	 *
	 * @return ZgwService
	 */
	private function service(array|\Throwable $answer, array $mapping = []): ZgwService {
		$searches = &$this->searches;
		$wraps    = &$this->wraps;

		$store = new class($answer, $searches) {
			/**
			 * @param array|\Throwable $answer   The answer.
			 * @param array            $searches The recorded searches.
			 */
			public function __construct(private array|\Throwable $answer, private array &$searches) {
			}

			/**
			 * @param array $requestParams The parameters.
			 * @param mixed $register      The register.
			 * @param mixed $schema        The schema.
			 *
			 * @return array The query.
			 */
			public function buildSearchQuery(array $requestParams, mixed $register = null, mixed $schema = null): array {
				return ['params' => $requestParams, 'register' => $register, 'schema' => $schema];
			}

			/**
			 * @param array $query The query.
			 *
			 * @return array The answer.
			 */
			public function searchObjectsPaginated(array $query): array {
				$this->searches[] = $query;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};

		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(
			array_merge(
				[
					'sourceRegister' => '5',
					'sourceSchema' => '50',
					'zgwResource' => 'zaak',
					'queryParameterMapping' => ['identificatie' => ['field' => 'identifier']],
				],
				$mapping
			)
		);

		$pagination = $this->createMock(originalClassName: ZgwPaginationHelper::class);
		$pagination->method('wrapResults')->willReturnCallback(
			static function (array $mappedObjects, int $totalCount, int $page, int $pageSize, string $baseUrl, array $queryParams) use (&$wraps): array {
				$wraps[] = ['page' => $page, 'pageSize' => $pageSize, 'baseUrl' => $baseUrl, 'queryParams' => $queryParams];
				return ['count' => $totalCount, 'results' => $mappedObjects];
			}
		);

		$service = (new \ReflectionClass(objectOrClass: IndexPagingZgwService::class))->newInstanceWithoutConstructor();
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);
		\Closure::bind(
			static function () use ($service, $store, $logger, $mappings, $pagination): void {
				$service->logger            = $logger;
				$service->objectService     = $store;
				$service->zgwMappingService = $mappings;
				$service->operations = new \OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory(pagination: $pagination, rules: (new \ReflectionClass(objectOrClass: \OCA\Dossiq\Service\ZgwBusinessRulesService::class))->newInstanceWithoutConstructor(), logger: $logger);
				$service->fieldMapping      = new ZgwFieldMapping(mappingService: null);
			},
			null,
			ZgwService::class
		)();

		return $service;
	}//end service()

	/**
	 * A list request with these parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getRequestUri')->willReturn('/index.php/apps/dossiq/api/zgw/zaken/v1/zaken');
		$request->method('getServerHost')->willReturn('host.example');
		$request->method('getServerProtocol')->willReturn('https');

		return $request;
	}//end request()

	/**
	 * A page below one and a size over a hundred are clamped; serialisable objects are mapped; no total counts the page.
	 *
	 * @return void
	 */
	public function testTheWindowIsClampedAndEachObjectIsMapped(): void {
		$row = new class implements \JsonSerializable {
			/**
			 * @return array The row.
			 */
			public function jsonSerialize(): array {
				return ['id' => 'b', 'identifier' => 'Z-2'];
			}
		};
		$service = $this->service(answer: ['results' => [['id' => 'a', 'identifier' => 'Z-1'], $row]]);

		$response = $service->resources()->index($this->request(params: ['page' => '0', 'pageSize' => '500', 'identificatie' => 'Z-1']), 'zaken', 'zaken');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(
			expected: ['params' => ['identifier' => 'Z-1', '_limit' => 100, '_offset' => 0], 'register' => '5', 'schema' => '50'],
			actual: $this->searches[0]
		);
		self::assertSame(expected: 1, actual: $this->wraps[0]['page']);
		self::assertSame(expected: 100, actual: $this->wraps[0]['pageSize']);
		self::assertStringEndsWith(suffix: '/zaken/v1/zaken', string: $this->wraps[0]['baseUrl']);
		self::assertSame(expected: 2, actual: $response->getData()['count']);
		self::assertSame(
			expected: [['mapped' => 'a', 'via' => 'out'], ['mapped' => 'b', 'via' => 'out']],
			actual: $response->getData()['results']
		);
	}//end testTheWindowIsClampedAndEachObjectIsMapped()

	/**
	 * The third page of ten starts at twenty and the store's total is the count.
	 *
	 * @return void
	 */
	public function testALaterPageOffsetsTheSearch(): void {
		$service = $this->service(answer: ['results' => [], 'total' => 31]);

		$response = $service->resources()->index($this->request(params: ['page' => '3', 'pageSize' => '10']), 'zaken', 'zaken');

		self::assertSame(expected: 20, actual: $this->searches[0]['params']['_offset']);
		self::assertSame(expected: 10, actual: $this->searches[0]['params']['_limit']);
		self::assertSame(expected: 3, actual: $this->wraps[0]['page']);
		self::assertSame(expected: 31, actual: $response->getData()['count']);
	}//end testALaterPageOffsetsTheSearch()

	/**
	 * A failing search is a 500 that names nothing of the failure; a disabled mapping is a 404 and never searches.
	 *
	 * @return void
	 */
	public function testAFailingSearchIsA500AndADisabledMappingA404(): void {
		$failing = $this->service(answer: new \RuntimeException('database gone'));
		$response = $failing->resources()->index($this->request(params: []), 'zaken', 'zaken');
		self::assertSame(expected: 500, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'Internal server error'], actual: $response->getData());

		$this->searches = [];
		$disabled = $this->service(answer: ['results' => []], mapping: ['enabled' => false]);
		$response = $disabled->resources()->index($this->request(params: []), 'zaken', 'zaken');
		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'ZGW mapping for zaken/zaken is disabled'], actual: $response->getData());
		self::assertSame(expected: [], actual: $this->searches);
	}//end testAFailingSearchIsA500AndADisabledMappingA404()
}//end class

/**
 * ZgwService whose mapping is a marker, so the list path is seen without OpenRegister's mapping engine.
 */
class IndexPagingZgwService extends ZgwService {
	/**
	 * The field mapping whose outbound entity is the marker.
	 *
	 * @var ZgwFieldMapping|null
	 */
	private ?ZgwFieldMapping $plainMapping = null;

	/**
	 * @return ZgwFieldMapping The field mapping with a marker outbound entity.
	 */
	public function fieldMapping(): ZgwFieldMapping {
		return $this->plainMapping ??= new PlainEntitiesFieldMapping(
			inner: parent::fieldMapping(),
			outbound: fn (array $mappingConfig): object => (object)['name' => 'out'],
			run: static fn (array $objectData, ZgwOutboundMapping $outbound): array => ['mapped' => $objectData['id'], 'via' => $outbound->mapping->name],
		);
	}
}//end class
