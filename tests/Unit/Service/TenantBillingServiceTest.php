<?php

/**
 * TenantBillingService Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-10-billing-shillinq/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Dossiq\Service\TenantBillingService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\TenantBillingService::class)]
#[UsesClass(\OCA\Dossiq\Service\ShillinqIntegrationService::class)]
class TenantBillingServiceTest extends TestCase {
	private TenantBillingService $svc;

	protected function setUp(): void {
		parent::setUp();
		$this->svc = new TenantBillingService(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			shillinq: $this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class),
		);
	}

	public function testTierMonthlyPriceResolvesKnownTiersAndDefaultsToZero(): void {
		$this->assertSame(450.0, $this->svc->tierMonthlyPrice('basic'));
		$this->assertSame(900.0, $this->svc->tierMonthlyPrice('standard'));
		$this->assertSame(1800.0, $this->svc->tierMonthlyPrice('enterprise'));
		$this->assertSame(0.0, $this->svc->tierMonthlyPrice('unknown'));
	}

	public function testRunInvoicingComputesNonZeroAmountAndExports(): void {
		// A tenant with one activation event at the standard tier price.
		$events = [
			['uuid' => 'e-1', 'tenantRef' => 't-1', 'eventType' => 'user_activated', 'quantity' => 1.0, 'unitPrice' => 900.0, 'currency' => 'EUR', 'occurredAt' => '2026-07-05T10:00:00+00:00', 'invoiceRef' => null],
		];

		$shillinq = $this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class);
		$shillinq->method('buildInvoicePayload')->willReturn(['tenantId' => 't-1', 'period' => '2026-07', 'lines' => []]);
		$shillinq->expects($this->once())
			->method('exportInvoice')
			->willReturn(['success' => true, 'invoiceRef' => 'INV-2026-07-t1', 'attempts' => 1]);

		$svc = $this->getMockBuilder(TenantBillingService::class)
			->setConstructorArgs([
				$this->createMock(IAppManager::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class),
				$shillinq,
			])
			->onlyMethods(['fetchEventsForMonth', 'markExported'])
			->getMock();
		$svc->method('fetchEventsForMonth')->willReturn($events);
		$svc->expects($this->once())->method('markExported')->willReturn(1);

		$result = $svc->runInvoicing('t-1', '2026-07');

		$this->assertGreaterThan(0.0, $result['amount'], 'invoice amount must be non-zero for real usage');
		$this->assertSame(900.0, $result['amount']);
		$this->assertTrue($result['exported']);
		$this->assertSame('INV-2026-07-t1', $result['invoiceRef']);
		$this->assertSame(1, $result['eventCount']);
	}

	/**
	 * Running a month twice hands one invoice to the finance app (REQ-TQ-BILL-01).
	 *
	 * @return void
	 */
	public function testRunningAMonthTwiceExportsOneInvoice(): void {
		$events = [
			['uuid' => 'e-1', 'tenantRef' => 't-1', 'eventType' => 'case_created', 'quantity' => 1.0, 'unitPrice' => 1.2, 'currency' => 'EUR', 'occurredAt' => '2026-10-13T10:00:00+00:00', 'invoiceRef' => null],
		];

		$shillinq = $this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class);
		$shillinq->method('buildInvoicePayload')->willReturn(['tenantId' => 't-1', 'period' => '2026-10', 'lines' => []]);
		$shillinq->expects($this->once())
			->method('exportInvoice')
			->willReturn(['success' => true, 'invoiceRef' => 'INV-2026-10-t1', 'attempts' => 1]);

		$svc = $this->getMockBuilder(TenantBillingService::class)
			->setConstructorArgs([
				$this->createMock(IAppManager::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class),
				$shillinq,
			])
			->onlyMethods(['fetchEventsForMonth', 'markExported'])
			->getMock();
		$svc->method('fetchEventsForMonth')->willReturnCallback(static function () use (&$events): array {
			return $events;
		});
		$svc->method('markExported')->willReturnCallback(static function (array $billed, string $invoiceRef) use (&$events): int {
			foreach (array_keys($events) as $index) {
				$events[$index]['invoiceRef'] = $invoiceRef;
			}

			return count($billed);
		});

		$first = $svc->runInvoicing('t-1', '2026-10');
		$second = $svc->runInvoicing('t-1', '2026-10');

		$this->assertTrue($first['exported']);
		$this->assertFalse($second['exported']);
		$this->assertSame('no unbilled events', $second['error']);
	}

	/**
	 * `previous` runs the month before the current one.
	 *
	 * @return void
	 */
	public function testPreviousRunsLastMonth(): void {
		$svc = $this->getMockBuilder(TenantBillingService::class)
			->setConstructorArgs([
				$this->createMock(IAppManager::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class),
				$this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class),
			])
			->onlyMethods(['fetchEventsForMonth'])
			->getMock();
		$svc->expects($this->once())
			->method('fetchEventsForMonth')
			->with('t-1', (new \DateTimeImmutable('first day of last month'))->format('Y-m'))
			->willReturn([]);

		$result = $svc->runInvoicing('t-1', TenantBillingService::PREVIOUS_MONTH);

		$this->assertSame((new \DateTimeImmutable('first day of last month'))->format('Y-m'), $result['month']);
	}

	public function testEmitEventRejectsUnknownType(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->svc->emitEvent('t-1', 'not-a-real-type');
	}

	public function testAggregateNetsRefundsAgainstCharges(): void {
		$events = [
			['eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 10.0],
			['eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 10.0],
			['eventType' => 'case_refund',  'quantity' => -1, 'unitPrice' => 10.0],
		];
		$r = $this->svc->aggregate($events);
		$this->assertSame(3, $r['eventCount']);
		$this->assertSame(10.0, $r['totalAmount']);
		$this->assertSame(2.0, $r['byType']['case_created']['count']);
		$this->assertSame(-1.0, $r['byType']['case_refund']['count']);
	}

	public function testAggregateGroupsByEventType(): void {
		$events = [
			['eventType' => 'case_created', 'quantity' => 5, 'unitPrice' => 2.0],
			['eventType' => 'user_activated', 'quantity' => 1, 'unitPrice' => 0.0],
		];
		$r = $this->svc->aggregate($events);
		$this->assertSame(5.0, $r['byType']['case_created']['count']);
		$this->assertSame(10.0, $r['byType']['case_created']['amount']);
	}

	public function testGetMonthBillingRejectsBadMonth(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->svc->getMonthBilling('t-1', '2026-13');
	}

	public function testGetMonthBillingReturnsEmptyWhenOrUnavailable(): void {
		$r = $this->svc->getMonthBilling('t-1', '2026-06');
		$this->assertSame(0, $r['eventCount']);
		$this->assertSame(0.0, $r['totalAmount']);
	}

	public function testEmitEventReturnsNullWhenOrUnavailable(): void {
		$this->assertNull($this->svc->emitEvent('t-1', 'case_created'));
	}

	public function testAllowedEventTypesIncludesRefund(): void {
		$this->assertContains('case_refund', TenantBillingService::ALLOWED_EVENT_TYPES);
	}

	/**
	 * The monthly package fee is a billing event of its own, in the service and in the schema it writes to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-the-monthly-package-fee-is-a-billing-event
	 */
	public function testTheMonthlyPackageFeeIsAnEventType(): void {
		$this->assertContains(needle: 'subscription_fee', haystack: TenantBillingService::ALLOWED_EVENT_TYPES);

		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/dossiq_register.json'), true);
		$enum     = $register['components']['schemas']['tenantBillingEvent']['properties']['eventType']['enum'];
		$this->assertSame(expected: TenantBillingService::ALLOWED_EVENT_TYPES, actual: $enum);
	}//end testTheMonthlyPackageFeeIsAnEventType()

	public function testAnEventWithNoReadablePriceIsCountedNotBilledAtZero(): void {
		$events = [
			['eventType' => 'case_created', 'quantity' => 2.0, 'unitPrice' => 5.0],
			['eventType' => 'case_created', 'quantity' => 2.0, 'unitPrice' => 'op aanvraag'],
			['eventType' => 'user_activated', 'quantity' => null, 'unitPrice' => 900.0],
		];

		$summary = $this->svc->aggregate($events);

		// 10.00 is the priceable line alone. The other two used to add 0.00
		// each, so the tenant underpaid and the invoice looked complete.
		$this->assertSame(10.0, $summary['totalAmount']);
		$this->assertSame(2, $summary['unpricedCount']);

		// And they leave no row behind. Casting them to zero created a
		// user_activated bucket of 0.00, which reads as a type that was
		// billed and cost nothing.
		$this->assertArrayNotHasKey('user_activated', $summary['byType']);
	}

	public function testNoInvoiceIsExportedWhileAnyEventCannotBePriced(): void {
		$events = [
			['uuid' => 'e-1', 'tenantRef' => 't-1', 'eventType' => 'user_activated', 'quantity' => 1.0, 'unitPrice' => 900.0, 'currency' => 'EUR', 'occurredAt' => '2026-07-05T10:00:00+00:00', 'invoiceRef' => null],
			['uuid' => 'e-2', 'tenantRef' => 't-1', 'eventType' => 'case_created', 'quantity' => 3.0, 'unitPrice' => null, 'currency' => 'EUR', 'occurredAt' => '2026-07-06T10:00:00+00:00', 'invoiceRef' => null],
		];

		$shillinq = $this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class);
		$shillinq->expects($this->never())->method('exportInvoice');

		$svc = $this->getMockBuilder(TenantBillingService::class)
			->setConstructorArgs([
				$this->createMock(IAppManager::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(LoggerInterface::class),
				$shillinq,
			])
			->onlyMethods(['fetchEventsForMonth', 'markExported'])
			->getMock();
		$svc->method('fetchEventsForMonth')->willReturn($events);

		// 🔑 NOTHING IS STAMPED. An event carrying an invoiceRef is never
		// picked up again, so stamping these writes the difference off for
		// good; leaving them unbilled lets the month invoice correctly once
		// the rows are fixed.
		$svc->expects($this->never())->method('markExported');

		$result = $svc->runInvoicing('t-1', '2026-07');

		$this->assertFalse($result['exported']);
		$this->assertStringContainsString('no readable price', (string)$result['error']);
	}

	public function testAnInvoiceLineIsNeverPricedByDefault(): void {
		$svc = new \OCA\Dossiq\Service\ShillinqIntegrationService(
			$this->createMock(\OCP\EventDispatcher\IEventDispatcher::class),
			$this->createMock(\OCA\Dossiq\Service\TenantAuditTrailService::class),
			$this->createMock(LoggerInterface::class),
		);

		$this->expectException(InvalidArgumentException::class);

		$svc->buildInvoicePayload('t-1', '2026-07', [['eventType' => 'case_created', 'quantity' => 2]]);
	}
}
