<?php

/**
 * Tests for TenantBillingService against the store: reading a month's events,
 * writing a usage event, stamping the exported ones, and the export refusal.
 *
 * TenantBillingServiceTest covers the pricing with the store mocked away; here
 * the real read and write paths run against a fake OpenRegister object service,
 * so the queries and payloads sent are asserted, and every store failure is
 * asserted to stay soft (logged, nothing billed twice, nothing thrown).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Dossiq\Service\ShillinqIntegrationService;
use OCA\Dossiq\Service\TenantBillingService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The store paths of tenant billing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TenantBillingService::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
class TenantBillingServiceStoreTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The finance bridge.
	 *
	 * @var ShillinqIntegrationService&MockObject
	 */
	private ShillinqIntegrationService&MockObject $shillinq;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->shillinq = $this->createMock(ShillinqIntegrationService::class);
	}//end setUp()

	/**
	 * The service over the given object service (null: OpenRegister not installed).
	 *
	 * @param object|null $objectService The fake store.
	 * @param bool        $containerThrows Whether resolving the store throws.
	 *
	 * @return TenantBillingService
	 */
	private function service(?object $objectService, bool $containerThrows = false): TenantBillingService {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($objectService === null && $containerThrows === false ? ['dossiq'] : ['dossiq', 'openregister']);
		$container = $this->createMock(ContainerInterface::class);
		if ($containerThrows === true) {
			$container->method('get')->willThrowException(new RuntimeException('not registered'));
		} else {
			$container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($objectService);
		}

		return new TenantBillingService(appManager: $apps, container: $container, logger: $this->logger, shillinq: $this->shillinq);
	}//end service()

	/**
	 * A fake object service.
	 *
	 * @param mixed                  $rows What findAll() answers (a Throwable is thrown).
	 * @param callable(array): mixed $save What saveObject() does with the object.
	 *
	 * @return object
	 */
	private function store(mixed $rows = [], ?callable $save = null): object {
		$save = ($save ?? static fn (array $o): array => $o + ['id' => 'ev-new']);

		return new class($rows, $save) {
			/**
			 * Saved objects with their options.
			 *
			 * @var array<int, array{object: array<string, mixed>, options: ObjectSaveOptions}>
			 */
			public array $saved = [];

			/**
			 * Queries asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $rows The findAll answer.
			 * @param mixed $save The save behaviour.
			 */
			public function __construct(private mixed $rows, private $save) {
			}//end __construct()

			/**
			 * Find many.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $query): mixed {
				$this->queries[] = $query;
				if ($this->rows instanceof \Throwable) {
					throw $this->rows;
				}
				return $this->rows;
			}//end findAll()

			/**
			 * Save one.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				$this->saved[] = ['object' => $object, 'options' => $options];
				return ($this->save)($object);
			}//end saveObject()
		};
	}//end store()

	/**
	 * The month's events are read for the tenant and filtered on the month.
	 *
	 * @return void
	 */
	public function testTheMonthsEventsAreReadAndFiltered(): void {
		$store = $this->store(
			rows: [
				['uuid' => 'e-1', 'eventType' => 'case_created', 'occurredAt' => '2026-10-02T09:00:00+00:00'],
				['uuid' => 'e-2', 'eventType' => 'case_created', 'occurredAt' => '2026-11-02T09:00:00+00:00'],
				['uuid' => 'e-3', 'eventType' => 'case_closed'],
			]
		);

		$events = $this->service(objectService: $store)->fetchEventsForMonth('t-1', '2026-10');

		self::assertSame(['e-1'], array_column($events, 'uuid'));
		self::assertSame(
			[
				'filters' => ['register' => 'dossiq', 'schema' => 'tenantBillingEvent', 'tenantRef' => 't-1'],
				'limit' => 5000,
				'offset' => 0,
			],
			$store->queries[0]
		);
	}//end testTheMonthsEventsAreReadAndFiltered()

	/**
	 * A failing read, or an answer that is not a list, is no events.
	 *
	 * @return void
	 */
	public function testAFailingOrOddReadIsNoEvents(): void {
		self::assertSame([], $this->service(objectService: $this->store(rows: new RuntimeException('down')))->fetchEventsForMonth('t-1', '2026-10'));
		self::assertSame([], $this->service(objectService: $this->store(rows: 'nope'))->fetchEventsForMonth('t-1', '2026-10'));
	}//end testAFailingOrOddReadIsNoEvents()

	/**
	 * A store that cannot be resolved is no events and no write.
	 *
	 * @return void
	 */
	public function testAnUnresolvableStoreIsNoEventsAndNoWrite(): void {
		$service = $this->service(objectService: null, containerThrows: true);

		self::assertSame([], $service->fetchEventsForMonth('t-1', '2026-10'));
		self::assertNull($service->emitEvent('t-1', 'case_created'));
		self::assertSame(0, $service->markExported([['uuid' => 'e-1']], 'INV-1'));
	}//end testAnUnresolvableStoreIsNoEventsAndNoWrite()

	/**
	 * Without OpenRegister nothing is stamped.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsStamped(): void {
		self::assertSame(0, $this->service(objectService: null)->markExported([['uuid' => 'e-1']], 'INV-1'));
	}//end testWithoutOpenRegisterNothingIsStamped()

	/**
	 * An emitted event is written unbilled, stamped with its time, to the billing schema.
	 *
	 * @return void
	 */
	public function testAnEmittedEventIsWrittenUnbilled(): void {
		$store = $this->store();

		$amount = ['quantity' => 3.0, 'unitPrice' => 0.25, 'currency' => 'USD'];
		$saved  = $this->service(objectService: $store)->emitEvent('t-1', 'storage_increment', $amount);

		self::assertSame('ev-new', $saved['id']);
		$object = $store->saved[0]['object'];
		self::assertSame(
			['tenantRef' => 't-1', 'eventType' => 'storage_increment', 'quantity' => 3.0, 'unitPrice' => 0.25, 'currency' => 'USD', 'invoiceRef' => null],
			array_diff_key($object, ['occurredAt' => true])
		);
		self::assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $object['occurredAt']));
		self::assertSame('dossiq', $store->saved[0]['options']->target->register);
		self::assertSame('tenantBillingEvent', $store->saved[0]['options']->target->schema);
	}//end testAnEmittedEventIsWrittenUnbilled()

	/**
	 * A case-created event is one unit, in euro, unbilled, priced by the caller.
	 *
	 * @return void
	 */
	public function testACaseCreatedEventIsOneEuroUnitWithNoInvoice(): void {
		$store = $this->store();

		$this->service(objectService: $store)->emitEvent('t-1', 'case_created', ['unitPrice' => 4.5]);

		$object = $store->saved[0]['object'];
		self::assertSame(
			['tenantRef' => 't-1', 'eventType' => 'case_created', 'quantity' => 1.0, 'unitPrice' => 4.5, 'currency' => 'EUR', 'invoiceRef' => null],
			array_diff_key($object, ['occurredAt' => true])
		);
		self::assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $object['occurredAt']));
	}//end testACaseCreatedEventIsOneEuroUnitWithNoInvoice()

	/**
	 * A refused event write is logged and answers null.
	 *
	 * @return void
	 */
	public function testARefusedEventWriteIsNull(): void {
		$store = $this->store(save: static fn (array $o): mixed => throw new RuntimeException('quota'));
		$this->logger->expects($this->once())->method('error')
			->with('Dossiq: emitEvent failed', ['eventType' => 'api_burst', 'exception' => 'quota']);

		self::assertNull($this->service(objectService: $store)->emitEvent('t-1', 'api_burst'));
	}//end testARefusedEventWriteIsNull()

	/**
	 * Only unbilled events are stamped, each addressed by its uuid (or id).
	 *
	 * @return void
	 */
	public function testOnlyUnbilledEventsAreStampedByTheirUuid(): void {
		$store = $this->store();

		$count = $this->service(objectService: $store)->markExported(
			[
				['uuid' => 'e-1', 'invoiceRef' => null],
				['uuid' => 'e-2', 'invoiceRef' => 'INV-OLD'],
				['id' => 'e-3'],
				['eventType' => 'case_created'],
			],
			'INV-NEW'
		);

		self::assertSame(3, $count);
		self::assertSame(['INV-NEW', 'INV-NEW', 'INV-NEW'], array_map(static fn (array $s): string => $s['object']['invoiceRef'], $store->saved));
		self::assertSame(['e-1', 'e-3', null], array_map(static fn (array $s): ?string => $s['options']->uuid, $store->saved));
	}//end testOnlyUnbilledEventsAreStampedByTheirUuid()

	/**
	 * A stamp that fails is logged and not counted.
	 *
	 * @return void
	 */
	public function testAFailedStampIsNotCounted(): void {
		$store = $this->store(save: static fn (array $o): mixed => ($o['uuid'] === 'e-bad' ? throw new RuntimeException('locked') : $o));
		$this->logger->expects($this->once())->method('error')
			->with('Dossiq: markExported write failed', ['exception' => 'locked']);

		self::assertSame(1, $this->service(objectService: $store)->markExported([['uuid' => 'e-bad'], ['uuid' => 'e-ok']], 'INV-1'));
	}//end testAFailedStampIsNotCounted()

	/**
	 * A month that is not YYYY-MM is refused before anything is read.
	 *
	 * @return void
	 */
	public function testABadMonthIsRefused(): void {
		$store = $this->store();

		try {
			$this->service(objectService: $store)->runInvoicing('t-1', '2026-13');
			self::fail('expected a refusal');
		} catch (InvalidArgumentException $e) {
			self::assertSame('Month must be YYYY-MM: 2026-13', $e->getMessage());
		}

		self::assertSame([], $store->queries);
	}//end testABadMonthIsRefused()

	/**
	 * A refused export leaves the events unbilled and reports the finance app's error.
	 *
	 * @return void
	 */
	public function testARefusedExportStampsNothing(): void {
		$store = $this->store(rows: [['uuid' => 'e-1', 'eventType' => 'case_created', 'quantity' => 2, 'unitPrice' => 1.5, 'currency' => 'EUR', 'occurredAt' => '2026-10-02T09:00:00+00:00']]);
		$this->shillinq->method('buildInvoicePayload')->willReturn(['lines' => []]);
		$this->shillinq->method('exportInvoice')->willReturn(['success' => false, 'lastError' => 'shillinq unreachable']);

		$result = $this->service(objectService: $store)->runInvoicing('t-1', '2026-10');

		self::assertFalse($result['exported']);
		self::assertSame('shillinq unreachable', $result['error']);
		self::assertSame(3.0, $result['amount']);
		self::assertSame([], $store->saved);
	}//end testARefusedExportStampsNothing()

	/**
	 * A refused export without a reason still says it failed.
	 *
	 * @return void
	 */
	public function testARefusedExportWithoutAReasonSaysSo(): void {
		$store = $this->store(rows: [['uuid' => 'e-1', 'eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 1, 'occurredAt' => '2026-10-02']]);
		$this->shillinq->method('buildInvoicePayload')->willReturn([]);
		$this->shillinq->method('exportInvoice')->willReturn(['success' => false]);

		self::assertSame('export failed', $this->service(objectService: $store)->runInvoicing('t-1', '2026-10')['error']);
	}//end testARefusedExportWithoutAReasonSaysSo()

	/**
	 * A successful export stamps every billed event in the store with the invoice ref.
	 *
	 * @return void
	 */
	public function testASuccessfulExportStampsTheEventsInTheStore(): void {
		$store = $this->store(rows: [
			['uuid' => 'e-1', 'eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 2, 'currency' => 'EUR', 'occurredAt' => '2026-10-02', 'invoiceRef' => null],
			['uuid' => 'e-2', 'eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 2, 'currency' => 'EUR', 'occurredAt' => '2026-10-03', 'invoiceRef' => 'INV-OLD'],
		]);
		$this->shillinq->expects($this->once())->method('buildInvoicePayload')
			->with('t-1', '2026-10', $this->callback(static fn (array $events): bool => array_column($events, 'uuid') === ['e-1']))
			->willReturn(['lines' => []]);
		$this->shillinq->method('exportInvoice')->willReturn(['success' => true, 'invoiceRef' => 'INV-2026-10']);

		$result = $this->service(objectService: $store)->runInvoicing('t-1', '2026-10');

		self::assertTrue($result['exported']);
		self::assertSame('INV-2026-10', $result['invoiceRef']);
		self::assertCount(1, $store->saved);
		self::assertSame('e-1', $store->saved[0]['options']->uuid);
		self::assertSame('INV-2026-10', $store->saved[0]['object']['invoiceRef']);
	}//end testASuccessfulExportStampsTheEventsInTheStore()
}//end class
