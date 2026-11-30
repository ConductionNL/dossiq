<?php

/**
 * Own test for ZrcCaseDecisions, the besluiten of a zaak as the ZRC lists them
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcCaseDecisions;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The besluiten of one zaak, read by its `case` and mapped with the besluiten URL.
 *
 * @covers \OCA\Dossiq\Controller\Support\ZrcCaseDecisions
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class ZrcCaseDecisionsTest extends TestCase {

	/**
	 * The besluiten mapping.
	 */
	private const MAPPING = ['sourceRegister' => 'r', 'sourceSchema' => 'b'];

	/**
	 * The zaak's besluiten are searched by its uuid and each is mapped with the besluiten base URL.
	 *
	 * @return void
	 */
	public function testTheZaaksBesluitenAreMappedWithTheirUrl(): void {
		$store = new class {
			/**
			 * The query asked for.
			 *
			 * @var array<string, mixed>
			 */
			public array $asked = [];

			/**
			 * The search query, as asked.
			 *
			 * @param array  $requestParams The filter.
			 * @param string $register      The register.
			 * @param string $schema        The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				$this->asked = ['params' => $requestParams, 'register' => $register, 'schema' => $schema];
				return $this->asked;
			}//end buildSearchQuery()

			/**
			 * Two stored besluiten.
			 *
			 * @param array $query The query.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => [['uuid' => 'b-1'], ['uuid' => 'b-2']]];
			}//end searchObjectsPaginated()
		};

		$zgw = $this->zgw(store: $store);
		$zgw->method('applyOutboundMapping')->willReturnCallback(
			static fn (array $objectData, mixed $mapping, array $mappingConfig, string $baseUrl): array => ['url' => $baseUrl . '/' . $objectData['uuid']]
		);

		$response = (new ZrcCaseDecisions(zgwService: $zgw, request: $this->createMock(originalClassName: IRequest::class)))
			->decisionsOfCaseResponse(zaakUuid: 'zaak-1', mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: [['url' => 'https://nc/besluiten/b-1'], ['url' => 'https://nc/besluiten/b-2']],
			actual: $response->getData()
		);
		$this->assertSame(expected: ['params' => ['case' => 'zaak-1'], 'register' => 'r', 'schema' => 'b'], actual: $store->asked);
	}//end testTheZaaksBesluitenAreMappedWithTheirUrl()

	/**
	 * The besluiten decidiq holds for the zaak come first, and a local besluit migrated
	 * into decidiq is listed once, from decidiq.
	 *
	 * @spec openspec/changes/brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 *
	 * @return void
	 */
	public function testTheBesluitenDecidiqHoldsAreListedFirstAndOnce(): void {
		$store = new class {
			/**
			 * The search query.
			 *
			 * @param array  $requestParams The filter.
			 * @param string $register      The register.
			 * @param string $schema        The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				return [];
			}//end buildSearchQuery()

			/**
			 * Two local besluiten, the first migrated into decidiq.
			 *
			 * @param array $query The query.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => [['uuid' => 'migrated'], ['uuid' => 'b-2']]];
			}//end searchObjectsPaginated()
		};

		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->method('available')->willReturn(true);
		$records->method('isDecidiqSchema')->willReturn(false);
		$records->expects($this->once())->method('page')->with(['case' => 'zaak-1'], 0, 500)
			->willReturn(['results' => [['uuid' => 'd-1']], 'total' => 1]);
		$records->method('migratedSources')->willReturn(['migrated']);

		$zgw = $this->zgw(store: $store);
		$zgw->method('applyOutboundMapping')->willReturnCallback(
			static fn (array $objectData, mixed $mapping, array $mappingConfig, string $baseUrl): array => ['url' => $baseUrl . '/' . $objectData['uuid']]
		);

		$response = (new ZrcCaseDecisions(zgwService: $zgw, request: $this->createMock(originalClassName: IRequest::class), records: $records))
			->decisionsOfCaseResponse(zaakUuid: 'zaak-1', mappingConfig: self::MAPPING);

		$this->assertSame(
			expected: [['url' => 'https://nc/besluiten/d-1'], ['url' => 'https://nc/besluiten/b-2']],
			actual: $response->getData()
		);
	}//end testTheBesluitenDecidiqHoldsAreListedFirstAndOnce()

	/**
	 * A read that fails answers a 500 that does not carry the failure's message.
	 *
	 * @return void
	 */
	public function testAFailedReadIsA500WithoutItsMessage(): void {
		$store = new class {
			/**
			 * The search query cannot be built.
			 *
			 * @param mixed ...$args The arguments.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(mixed ...$args): array {
				throw new \RuntimeException('secret detail');
			}//end buildSearchQuery()
		};

		$response = (new ZrcCaseDecisions(zgwService: $this->zgw(store: $store), request: $this->createMock(originalClassName: IRequest::class)))
			->decisionsOfCaseResponse(zaakUuid: 'zaak-1', mappingConfig: self::MAPPING);

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['detail' => 'Internal server error'], actual: $response->getData());
	}//end testAFailedReadIsA500WithoutItsMessage()

	/**
	 * Without a store the list is the service's 503; without a besluiten mapping it is a 404; with both it is read.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testTheListAsksForTheStoreAndTheBesluitenMappingFirst(): void {
		$request = $this->createMock(originalClassName: IRequest::class);

		$noStore = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$noStore->method('getObjectService')->willReturn(null);
		$noStore->method('unavailableResponse')->willReturn(new JSONResponse(data: ['detail' => 'down'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE));
		$noStore->expects($this->never())->method('loadMappingConfig');
		$down = (new ZrcCaseDecisions(zgwService: $noStore, request: $request))->decisionsOfCase(zaakUuid: 'zaak-1');
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $down->getStatus());

		$store = new class {
			/** @var array<string, mixed>|null */
			public ?array $asked = null;

			/**
			 * The search query, as asked.
			 *
			 * @param array  $requestParams The filter.
			 * @param string $register      The register.
			 * @param string $schema        The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
				$this->asked = ['params' => $requestParams, 'register' => $register, 'schema' => $schema];
				return $this->asked;
			}//end buildSearchQuery()

			/**
			 * No stored besluiten.
			 *
			 * @param array $query The query.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsPaginated(array $query): array {
				return ['results' => []];
			}//end searchObjectsPaginated()
		};

		$unmapped = $this->zgw(store: $store);
		$unmapped->method('loadMappingConfig')->with('besluiten', 'besluiten')->willReturn(null);
		$missing = (new ZrcCaseDecisions(zgwService: $unmapped, request: $request))->decisionsOfCase(zaakUuid: 'zaak-1');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		$this->assertSame(expected: ['detail' => 'Besluit mapping not configured'], actual: $missing->getData());
		$this->assertNull(actual: $store->asked);

		$mapped = $this->zgw(store: $store);
		$mapped->method('loadMappingConfig')->with('besluiten', 'besluiten')->willReturn(self::MAPPING);
		$read = (new ZrcCaseDecisions(zgwService: $mapped, request: $request))->decisionsOfCase(zaakUuid: 'zaak-1');
		$this->assertSame(expected: Http::STATUS_OK, actual: $read->getStatus());
		$this->assertSame(expected: ['params' => ['case' => 'zaak-1'], 'register' => 'r', 'schema' => 'b'], actual: $store->asked);
	}//end testTheListAsksForTheStoreAndTheBesluitenMappingFirst()

	/**
	 * A ZGW service over the given store.
	 *
	 * @param object $store The object store.
	 *
	 * @return ZgwServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function zgw(object $store): ZgwServiceInterface {
		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$zgw->method('getObjectService')->willReturn($store);
		$zgw->method('buildBaseUrl')->willReturn('https://nc/besluiten');
		$zgw->method('createOutboundMapping')->willReturn(new \stdClass());
		$zgw->method('getLogger')->willReturn($this->createMock(originalClassName: LoggerInterface::class));

		return $zgw;
	}//end zgw()
}//end class
