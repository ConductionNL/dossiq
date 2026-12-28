<?php

/**
 * Tests for ZgwResourceList: one page of a ZGW resource.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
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

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\Zgw\ResourceRoute;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCA\Dossiq\Service\Zgw\ZgwResourceList;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * The window, the store searched, the mapping asked of the ZGW service and the envelope.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwResourceList::class)]
final class ZgwResourceListTest extends TestCase {

	use StubsZgwServiceParts;

	/**
	 * The queries the store searched.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $searched = [];

	/**
	 * The page and page size the envelope was built with.
	 *
	 * @var array<int, array{0: int, 1: int}>
	 */
	private array $windows = [];

	/**
	 * The errors logged through the ZGW service's logger.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * The lister over a store holding one row, a ZGW service whose answers are markers, and a recording envelope.
	 *
	 * @return ZgwResourceList
	 */
	private function lister(): ZgwResourceList {
		$searched = &$this->searched;
		$windows  = &$this->windows;

		$store = new class($searched) {
			/**
			 * @param array $searched The recorded queries.
			 */
			public function __construct(private array &$searched) {
			}

			/**
			 * @param array $requestParams The parameters.
			 * @param mixed $register      The register.
			 * @param mixed $schema        The schema.
			 *
			 * @return array The query.
			 */
			public function buildSearchQuery(array $requestParams, mixed $register = null, mixed $schema = null): array {
				return $requestParams + ['@register' => $register, '@schema' => $schema];
			}

			/**
			 * @param array $query The query.
			 *
			 * @return array The one stored row.
			 */
			public function searchObjectsPaginated(array $query): array {
				$this->searched[] = $query;
				return ['results' => [['id' => 'local']], 'total' => 1];
			}
		};

		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->mappingOf($zgw)->method('queryFilters')->willReturn(['status' => 'open']);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://host.example/zaken');
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn((object)['name' => 'out']);
		$this->mappingOf($zgw)->method('outbound')->willReturnCallback(
			static fn (array $objectData, ZgwOutboundMapping $outbound): array => ['url' => $objectData['id'], 'via' => $outbound->mapping->name]
		);

		$errors = &$this->errors;
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string $message) use (&$errors): void {
				$errors[] = $message;
			}
		);

		$pagination = $this->createMock(originalClassName: ZgwPaginationHelper::class);
		$pagination->method('wrapResults')->willReturnCallback(
			static function (array $mappedObjects, int $totalCount, int $page, int $pageSize) use (&$windows): array {
				$windows[] = [$page, $pageSize];
				return ['count' => $totalCount, 'results' => $mappedObjects];
			}
		);

		return new ZgwResourceList(zgw: $zgw, pagination: $pagination, objectService: $store, logger: $logger);
	}//end lister()

	/**
	 * A route on the zaken collection with these parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return ResourceRoute
	 */
	private function route(array $params): ResourceRoute {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);

		return new ResourceRoute(request: $request, api: 'zaken', resource: 'zaken');
	}//end route()

	/**
	 * Without decidiq's records the mapped schema is searched in the clamped window.
	 *
	 * @return void
	 */
	public function testWithoutRecordsTheMappedSchemaIsSearchedInTheWindow(): void {
		$response = $this->lister()->page(
			route: $this->route(params: ['page' => '2', 'pageSize' => '250']),
			mappingConfig: ['sourceRegister' => '5', 'sourceSchema' => '50'],
			records: null
		);

		self::assertSame(
			expected: [['status' => 'open', '_limit' => 100, '_offset' => 100, '@register' => '5', '@schema' => '50']],
			actual: $this->searched
		);
		self::assertSame(expected: [[2, 100]], actual: $this->windows);
		self::assertSame(expected: ['count' => 1, 'results' => [['url' => 'local', 'via' => 'out']]], actual: $response->getData());
	}//end testWithoutRecordsTheMappedSchemaIsSearchedInTheWindow()

	/**
	 * With decidiq's records both stores are paged, the local one through the mapped schema.
	 *
	 * @return void
	 */
	public function testWithRecordsBothStoresArePaged(): void {
		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->expects(self::once())->method('pageOverBothStores')->willReturnCallback(
			static function (array $filters, int $offset, int $limit, callable $localSearch): array {
				$local = $localSearch(['_limit' => $limit, '_offset' => $offset]);
				return ['results' => array_merge([['id' => 'decidiq']], $local['results'])];
			}
		);

		$response = $this->lister()->page(
			route: $this->route(params: []),
			mappingConfig: ['sourceRegister' => '5', 'sourceSchema' => '50'],
			records: $records
		);

		self::assertSame(expected: [['_limit' => 20, '_offset' => 0, '@register' => '5', '@schema' => '50']], actual: $this->searched);
		self::assertSame(expected: [[1, 20]], actual: $this->windows);
		self::assertSame(expected: 2, actual: $response->getData()['count']);
		self::assertSame(expected: ['decidiq', 'local'], actual: array_column($response->getData()['results'], 'url'));
	}//end testWithRecordsBothStoresArePaged()

	/**
	 * A listed entity is mapped from what it serialises to.
	 *
	 * @return void
	 */
	public function testAListedEntityIsMappedFromItsSerialisedForm(): void {
		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->method('pageOverBothStores')->willReturn(
			[
				'results' => [
					new class implements \JsonSerializable {
						/**
						 * @return array<string, string>
						 */
						public function jsonSerialize(): array {
							return ['id' => 'entity'];
						}
					},
				],
			]
		);

		$response = $this->lister()->page(
			route: $this->route(params: []),
			mappingConfig: ['sourceRegister' => '5', 'sourceSchema' => '50'],
			records: $records
		);

		self::assertSame(expected: [['url' => 'entity', 'via' => 'out']], actual: $response->getData()['results']);
	}//end testAListedEntityIsMappedFromItsSerialisedForm()

	/**
	 * A disabled mapping is a 404 naming the route, and neither store is read.
	 *
	 * @return void
	 */
	public function testADisabledMappingIsA404AndReadsNothing(): void {
		$asked    = 0;
		$response = $this->lister()->answer(
			route: $this->route(params: []),
			mappingConfig: ['enabled' => false],
			records: static function () use (&$asked): ?DecidiqBesluitRecords {
				$asked++;
				return null;
			}
		);

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'ZGW mapping for zaken/zaken is disabled'], actual: $response->getData());
		self::assertSame(expected: 0, actual: $asked);
		self::assertSame(expected: [], actual: $this->searched);
	}//end testADisabledMappingIsA404AndReadsNothing()

	/**
	 * An enabled mapping answers the page, with the records the route was given.
	 *
	 * @return void
	 */
	public function testAnEnabledMappingAnswersThePage(): void {
		$response = $this->lister()->answer(
			route: $this->route(params: []),
			mappingConfig: ['sourceRegister' => '5', 'sourceSchema' => '50'],
			records: static fn (): ?DecidiqBesluitRecords => null
		);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['local'], actual: array_column($response->getData()['results'], 'url'));
		self::assertSame(expected: [], actual: $this->errors);
	}//end testAnEnabledMappingAnswersThePage()

	/**
	 * A failure, also while reading decidiq's records, is a 500 that names nothing of it; the failure is logged.
	 *
	 * @return void
	 */
	public function testAFailureIsA500ThatNamesNothing(): void {
		$response = $this->lister()->answer(
			route: $this->route(params: []),
			mappingConfig: [],
			records: static function (): ?DecidiqBesluitRecords {
				throw new \RuntimeException('decidiq down');
			}
		);

		self::assertSame(expected: 500, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'Internal server error'], actual: $response->getData());
		self::assertSame(expected: ['ZGW list error: decidiq down'], actual: $this->errors);
		self::assertSame(expected: [], actual: $this->searched);
	}//end testAFailureIsA500ThatNamesNothing()
}//end class
