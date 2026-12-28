<?php

/**
 * ZgwService reads a besluit from decidiq first and from the local schema second.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\NotificatieService;
use OCA\Dossiq\Service\Zgw\DecidiqBesluitRecords;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCA\Dossiq\Tests\Unit\Support\ZgwWriteCheckArguments;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use OCA\Dossiq\Tests\Support\PlainEntitiesFieldMapping;

/**
 * Show, update, patch, destroy and index with a besluit in only one of the two stores.
 *
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
 */
#[UsesClass(\OCA\Dossiq\Repair\Support\ZgwMappingFiles::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceRoute::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RuleFlags::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\StoreFailureAnswer::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwErrorAnswers::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwNotifications::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwPatchMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwQueryFilters::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwReadOnlyEcho::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceDestroy::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceList::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperations::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceShow::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwResourceWrite::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwStoredObject::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwStoredStringFields::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwWriteStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[CoversClass(\OCA\Dossiq\Service\ZgwService::class)]
final class ZgwServiceBesluitBothStoresTest extends TestCase {

	/**
	 * A besluit only decidiq holds.
	 *
	 * @var string
	 */
	private const IN_DECIDIQ = '11111111-1111-4111-8111-111111111111';

	/**
	 * A besluit only the local schema holds.
	 *
	 * @var string
	 */
	private const LOCAL = '22222222-2222-4222-8222-222222222222';

	/**
	 * The local object store.
	 *
	 * @var LocalBesluitObjects
	 */
	private LocalBesluitObjects $local;

	/**
	 * The service over a local store holding LOCAL and decidiq records holding IN_DECIDIQ.
	 *
	 * @param DecidiqBesluitRecords $records  The decidiq records double.
	 * @param string                $resource The BRC resource.
	 *
	 * @return ZgwService
	 */
	private function service(DecidiqBesluitRecords $records, string $resource = 'besluiten'): ZgwService {
		$this->local = new LocalBesluitObjects();
		$this->local->rows[self::LOCAL] = ['id' => self::LOCAL, 'title' => 'Lokaal besluit'];

		$mapper = new class {
			/**
			 * @param object $mapping The mapping.
			 * @param array  $input   The input.
			 *
			 * @return array The input.
			 */
			public function executeMapping(object $mapping, array $input): array {
				unset($input['_valueMappings'], $input['_baseUrl']);
				return $input;
			}
		};

		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(
			['sourceRegister' => '5', 'sourceSchema' => '50', 'zgwResource' => 'besluit', 'propertyMapping' => [], 'reverseMapping' => []]
		);
		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturnCallback(ZgwWriteCheckArguments::spread(callback:
			static fn (string $zgwApi, string $resource, string $action, array $body): array => [
				'valid' => true,
				'status' => 200,
				'detail' => '',
				'enrichedBody' => $body,
			]
		));
		$pagination = $this->createMock(originalClassName: ZgwPaginationHelper::class);
		$pagination->method('wrapResults')->willReturnCallback(
			static fn (array $mappedObjects, int $totalCount): array => ['count' => $totalCount, 'results' => $mappedObjects]
		);

		$service = (new \ReflectionClass(objectOrClass: BothStoresZgwService::class))->newInstanceWithoutConstructor();
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$notifications = $this->createMock(originalClassName: NotificatieService::class);
		$local = $this->local;
		\Closure::bind(
			static function () use ($service, $local, $logger, $mappings, $rules, $notifications, $mapper, $records, $pagination): void {
				$service->logger               = $logger;
				$service->objectService        = $local;
				$service->zgwMappingService    = $mappings;
				$service->operations = new \OCA\Dossiq\Service\Zgw\ZgwResourceOperationsFactory(pagination: $pagination, rules: $rules, logger: $logger, besluitRecords: $records);
				$service->notifications        = new \OCA\Dossiq\Service\Zgw\ZgwNotifications(notificationService: $notifications, logger: $logger);
				$service->fieldMapping         = new ZgwFieldMapping(mappingService: $mapper);
			},
			null,
			ZgwService::class
		)();

		return $service;
	}//end service()

	/**
	 * decidiq records that hold IN_DECIDIQ only.
	 *
	 * @param bool $available Whether decidiq carries its decision schema.
	 *
	 * @return DecidiqBesluitRecords&MockObject
	 */
	private function records(bool $available = true): DecidiqBesluitRecords {
		$records = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$records->method('readsBeside')->willReturn($available);
		$records->method('find')->willReturnCallback(
			static fn (string $uuid): ?array => match ($uuid) {
				self::IN_DECIDIQ => ['id' => self::IN_DECIDIQ, 'title' => 'Besluit in decidiq'],
				default => null,
			}
		);

		return $records;
	}//end records()

	/**
	 * A request on one besluit.
	 *
	 * @param string               $uuid   The besluit, '' for the collection.
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return IRequest
	 */
	private function request(string $uuid = '', array $params = []): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getRequestUri')->willReturn('/index.php/apps/dossiq/api/zgw/besluiten/v1/besluiten/'.$uuid);
		$request->method('getServerHost')->willReturn('host.example');
		$request->method('getServerProtocol')->willReturn('https');

		return $request;
	}//end request()

	/**
	 * GET one besluit.
	 *
	 * @param ZgwService $service The service.
	 * @param string     $uuid    The besluit.
	 *
	 * @return JSONResponse
	 */
	private function show(ZgwService $service, string $uuid): JSONResponse {
		return $service->resources()->show($this->request(uuid: $uuid), 'besluiten', 'besluiten', $uuid);
	}//end show()

	/**
	 * PUT, or PATCH when partial, one besluit.
	 *
	 * @param ZgwService           $service The service.
	 * @param string               $uuid    The besluit.
	 * @param array<string, mixed> $params  The body.
	 * @param bool                 $partial Whether this is a PATCH.
	 *
	 * @return JSONResponse
	 */
	private function update(ZgwService $service, string $uuid, array $params, bool $partial = false): JSONResponse {
		$request = $this->request(uuid: $uuid, params: $params);

		return $service->resources()->update($request, 'besluiten', 'besluiten', $uuid, $partial, null, null, true);
	}//end update()

	/**
	 * DELETE one besluit and answer the status.
	 *
	 * @param ZgwService $service The service.
	 * @param string     $uuid    The besluit.
	 *
	 * @return int The status
	 */
	private function destroy(ZgwService $service, string $uuid): int {
		return $service->resources()->destroy($this->request(uuid: $uuid), 'besluiten', 'besluiten', $uuid, null, null, true)->getStatus();
	}//end destroy()

	/**
	 * A besluit only decidiq holds is shown from decidiq.
	 *
	 * @return void
	 */
	public function testShowReadsDecidiqFirst(): void {
		$response = $this->show(service: $this->service(records: $this->records()), uuid: self::IN_DECIDIQ);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 'Besluit in decidiq', actual: $response->getData()['title']);
		self::assertSame(expected: [], actual: $this->local->found, message: 'the local schema is not asked');
	}//end testShowReadsDecidiqFirst()

	/**
	 * An old besluit stays reachable from the local schema.
	 *
	 * @return void
	 */
	public function testShowFallsBackToTheLocalSchema(): void {
		$response = $this->show(service: $this->service(records: $this->records()), uuid: self::LOCAL);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 'Lokaal besluit', actual: $response->getData()['title']);
	}//end testShowFallsBackToTheLocalSchema()

	/**
	 * A UUID in neither store is not found.
	 *
	 * @return void
	 */
	public function testShowOfAnUnknownBesluitIs404(): void {
		$uuid     = '33333333-3333-4333-8333-333333333333';
		$response = $this->show(service: $this->service(records: $this->records()), uuid: $uuid);

		self::assertSame(expected: 404, actual: $response->getStatus());
	}//end testShowOfAnUnknownBesluitIs404()

	/**
	 * An update of a besluit decidiq holds is stored in decidiq, not locally.
	 *
	 * @return void
	 */
	public function testUpdateOfADecidiqBesluitIsStoredInDecidiq(): void {
		$records = $this->records();
		$records->expects(self::once())->method('save')
			->with(self::IN_DECIDIQ, self::callback(callback: static fn (array $data): bool => $data['titel'] === 'Gewijzigd'))
			->willReturn(['id' => self::IN_DECIDIQ, 'title' => 'Gewijzigd']);

		$response = $this->update(service: $this->service(records: $records), uuid: self::IN_DECIDIQ, params: ['titel' => 'Gewijzigd']);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 'Gewijzigd', actual: $response->getData()['title']);
		self::assertSame(expected: [], actual: $this->local->saved);
	}//end testUpdateOfADecidiqBesluitIsStoredInDecidiq()

	/**
	 * A patch of a besluit decidiq holds merges over decidiq's row and is stored there.
	 *
	 * @return void
	 */
	public function testPatchOfADecidiqBesluitIsStoredInDecidiq(): void {
		$records = $this->records();
		$records->expects(self::once())->method('save')
			->with(self::IN_DECIDIQ, self::callback(callback: static fn (array $data): bool => $data['title'] === 'Besluit in decidiq'))
			->willReturn(['id' => self::IN_DECIDIQ, 'title' => 'Besluit in decidiq']);

		$service  = $this->service(records: $records);
		$response = $this->update(service: $service, uuid: self::IN_DECIDIQ, params: ['toelichting' => 'Aangevuld'], partial: true);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: [], actual: $this->local->saved);
	}//end testPatchOfADecidiqBesluitIsStoredInDecidiq()

	/**
	 * An update of a local besluit stays in the local schema.
	 *
	 * @return void
	 */
	public function testUpdateOfALocalBesluitStaysLocal(): void {
		$records = $this->records();
		$records->expects(self::never())->method('save');

		$response = $this->update(service: $this->service(records: $records), uuid: self::LOCAL, params: ['titel' => 'Gewijzigd']);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertCount(expectedCount: 1, haystack: $this->local->saved);
	}//end testUpdateOfALocalBesluitStaysLocal()

	/**
	 * A besluit decidiq holds can be deleted; a UUID in neither store is 404.
	 *
	 * @return void
	 */
	public function testDestroyFindsTheBesluitInEitherStore(): void {
		$service = $this->service(records: $this->records());

		self::assertSame(expected: 204, actual: $this->destroy(service: $service, uuid: self::IN_DECIDIQ));
		self::assertSame(expected: 204, actual: $this->destroy(service: $service, uuid: self::LOCAL));
		self::assertSame(expected: [self::IN_DECIDIQ, self::LOCAL], actual: $this->local->deleted);

		$unknown = '33333333-3333-4333-8333-333333333333';
		self::assertSame(expected: 404, actual: $this->destroy(service: $service, uuid: $unknown));
	}//end testDestroyFindsTheBesluitInEitherStore()

	/**
	 * The index lists both stores through the records.
	 *
	 * @return void
	 */
	public function testIndexListsBothStores(): void {
		$records = $this->records();
		$records->expects(self::once())->method('pageOverBothStores')->willReturnCallback(
			static function (array $filters, int $offset, int $limit, callable $localSearch): array {
				$local = $localSearch(['_limit' => $limit, '_offset' => $offset]);
				return ['results' => array_merge([['id' => self::IN_DECIDIQ]], $local['results']), 'total' => 1 + $local['total']];
			}
		);

		$response = $this->service(records: $records)->resources()->index($this->request(), 'besluiten', 'besluiten');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: 2, actual: $response->getData()['count']);
		self::assertSame(expected: [self::IN_DECIDIQ, self::LOCAL], actual: array_column($response->getData()['results'], 'id'));
	}//end testIndexListsBothStores()

	/**
	 * Without decidiq every route reads the local schema alone.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqOnlyTheLocalSchemaIsRead(): void {
		$records = $this->records(available: false);
		$records->expects(self::never())->method('find');
		$records->expects(self::never())->method('pageOverBothStores');
		$service = $this->service(records: $records);

		self::assertSame(expected: 404, actual: $this->show(service: $service, uuid: self::IN_DECIDIQ)->getStatus());
		self::assertSame(expected: 1, actual: $service->resources()->index($this->request(), 'besluiten', 'besluiten')->getData()['count']);
	}//end testWithoutDecidiqOnlyTheLocalSchemaIsRead()

	/**
	 * Another BRC resource never reads decidiq.
	 *
	 * @return void
	 */
	public function testAnotherResourceReadsTheLocalSchemaAlone(): void {
		$records = $this->records();
		$records->expects(self::never())->method('readsBeside');
		$records->expects(self::never())->method('find');

		$response = $this->service(records: $records)->resources()->show($this->request(uuid: self::LOCAL), 'besluiten', 'besluitinformatieobjecten', self::LOCAL);

		self::assertSame(expected: 200, actual: $response->getStatus());
	}//end testAnotherResourceReadsTheLocalSchemaAlone()

	/**
	 * The BRC's own routes get decidiq's besluiten only for a mapping that reads decidiq beside its schema.
	 *
	 * @return void
	 */
	public function testDecidiqBesluitenAreOfferedForALocalMappingOnly(): void {
		$beside = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$beside->method('readsBeside')->willReturn(true);
		$own = $this->createMock(originalClassName: DecidiqBesluitRecords::class);
		$own->method('readsBeside')->willReturn(false);

		self::assertSame(expected: $beside, actual: $this->service(records: $beside)->resources()->decidiqBesluiten(mappingConfig: ['sourceSchema' => '50']));
		self::assertNull(actual: $this->service(records: $own)->resources()->decidiqBesluiten(mappingConfig: ['sourceSchema' => '77']));
	}//end testDecidiqBesluitenAreOfferedForALocalMappingOnly()
}//end class

/**
 * An in-memory stand-in for OpenRegister's object service over the local schema.
 */
class LocalBesluitObjects {

	/**
	 * Stored objects by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * Ids looked up.
	 *
	 * @var string[]
	 */
	public array $found = [];

	/**
	 * Objects saved.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saved = [];

	/**
	 * Ids deleted.
	 *
	 * @var string[]
	 */
	public array $deleted = [];

	/**
	 * @param string $id      The id.
	 * @param mixed  $options The find options.
	 *
	 * @return array<string, mixed>|null The object.
	 */
	public function find(string $id, mixed $options = null): ?array {
		$this->found[] = $id;
		return ($this->rows[$id] ?? null);
	}

	/**
	 * @param array<string, mixed> $object  The object.
	 * @param mixed                $options The save options.
	 *
	 * @return array<string, mixed> The stored object.
	 */
	public function saveObject(array $object, mixed $options = null): array {
		$this->saved[] = $object;
		return $object;
	}

	/**
	 * @param object $deletion The deletion.
	 *
	 * @return bool True.
	 */
	public function deleteObject(object $deletion): bool {
		$this->deleted[] = $deletion->uuid;
		return true;
	}

	/**
	 * @param array $requestParams The parameters.
	 * @param mixed $register      The register.
	 * @param mixed $schema        The schema.
	 *
	 * @return array The query.
	 */
	public function buildSearchQuery(array $requestParams, mixed $register = null, mixed $schema = null): array {
		return $requestParams;
	}

	/**
	 * @param array $query The query.
	 *
	 * @return array{results: array, total: int} The matches.
	 */
	public function searchObjectsPaginated(array $query): array {
		return ['results' => array_values($this->rows), 'total' => count($this->rows)];
	}
}//end class

/**
 * ZgwService whose mappings are plain objects, so no OpenRegister Mapping is needed.
 */
class BothStoresZgwService extends ZgwService {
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
			outbound: fn (array $mappingConfig): object => (object)['name' => 'out', 'mapping' => []],
			inbound: fn (array $mappingConfig): object => (object)['name' => 'in', 'mapping' => []],
		);
	}
}//end class
