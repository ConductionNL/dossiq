<?php

/**
 * Dossiq Tenant Billing Service
 *
 * Emits insert-only `tenantBillingEvent` rows and aggregates them for the
 * billing dashboard / Shillinq export.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-10-billing-shillinq/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\TenantBillingServiceInterface;
use OCA\Dossiq\Service\Support\ResolvesInstalledObjectService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Billing event service.
 *
 * @spec openspec/specs/tenant-billing/spec.md
 */
class TenantBillingService implements TenantBillingServiceInterface {

	use ResolvesInstalledObjectService;
	/**
	 * The month value that names the month before the current one.
	 */
	public const PREVIOUS_MONTH = 'previous';

	/**
	 * Allowed event types (mirrors the schema enum).
	 *
	 * @var array<int, string>
	 */
	public const ALLOWED_EVENT_TYPES = [
		'case_created',
		'case_closed',
		'user_activated',
		'storage_increment',
		'api_burst',
		'quota_exceeded',
		'case_refund',
		'subscription_fee',
	];

	/**
	 * Monthly subscription price per tier, in EUR. Drives the `user_activated`
	 * billing line emitted at tenant go-live.
	 *
	 * @var array<string, float>
	 */
	public const TIER_MONTHLY_PRICE = [
		'basic' => 450.0,
		'standard' => 900.0,
		'enterprise' => 1800.0,
	];

	/**
	 * Resolve the monthly subscription price for a tier (0.0 when unknown).
	 *
	 * @param string $tier Tier slug.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/tenant-billing/spec.md
	 */
	public function tierMonthlyPrice(string $tier): float {
		return (float)(self::TIER_MONTHLY_PRICE[$tier] ?? 0.0);
	}//end tierMonthlyPrice()

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager App manager.
	 * @param ContainerInterface $container Service container.
	 * @param LoggerInterface $logger Logger.
	 * @param ShillinqIntegrationService $shillinq Shillinq invoice exporter.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a findAll() row, entity or array, as an array.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ShillinqIntegrationService $shillinq,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * Run the end-to-end monthly invoicing for one tenant: collect the month's
	 * unbilled usage events, compute the amount, export a Shillinq invoice, and
	 * stamp the events with the returned invoice reference.
	 *
	 * This is the orchestration the billing pipeline lacked: emitEvent /
	 * aggregate / groupForInvoicing / buildInvoicePayload / exportInvoice /
	 * markExported all existed but nothing chained them, so every tenant
	 * invoice was EUR0 and exportInvoice had zero callers (procest#223
	 * finding 2 — orphaned billing capability).
	 *
	 * Running a month twice hands one invoice to the finance app: the first
	 * run stamps every event it bills, and a stamped event is never billed
	 * again.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $month YYYY-MM, or `previous` for the month before this one.
	 *
	 * @return array{tenantId:string, month:string, eventCount:int, amount:float, currency:string, exported:bool, invoiceRef:?string, error:?string}
	 *
	 * @throws InvalidArgumentException When month is malformed.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function runInvoicing(string $tenantId, string $month): array {
		$month = $this->invoiceMonth(month: $month);

		$events = $this->fetchEventsForMonth(tenantId: $tenantId, month: $month);
		$unbilled = array_values(array_filter($events, static fn ($e) => ($e['invoiceRef'] ?? null) === null));
		$summary = $this->aggregate(events: $unbilled);
		$result = $this->invoiceResult(tenantId: $tenantId, month: $month, unbilled: $unbilled, summary: $summary);

		if ($unbilled === []) {
			$result['error'] = 'no unbilled events';
			return $result;
		}

		// Nothing is exported and nothing is stamped while any event cannot be
		// priced. Stamping them writes off the difference for good: an event
		// carrying an invoiceRef is never picked up again, so the money is gone
		// the moment a EUR0 line ships. Leaving them unbilled means the month
		// invoices correctly once the rows are fixed.
		if ((int)($summary['unpricedCount'] ?? 0) > 0) {
			$result['error'] = sprintf(
				'%d usage event(s) carry no readable price, so no invoice was exported for this month.',
				(int)$summary['unpricedCount']
			);

			return $result;
		}

		return $this->exportUnbilled(tenantId: $tenantId, month: $month, unbilled: $unbilled, result: $result);
	}//end runInvoicing()

	/**
	 * The month to invoice, with `previous` resolved, checked.
	 *
	 * @param string $month YYYY-MM, or `previous` for the month before this one.
	 *
	 * @return string The month as YYYY-MM.
	 *
	 * @throws InvalidArgumentException When month is malformed.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	private function invoiceMonth(string $month): string {
		if ($month === self::PREVIOUS_MONTH) {
			$month = (new DateTimeImmutable('first day of last month'))->format('Y-m');
		}

		if (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
			throw new InvalidArgumentException('Month must be YYYY-MM: ' . $month);
		}

		return $month;
	}//end invoiceMonth()

	/**
	 * The invoicing answer before anything is exported.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $month YYYY-MM.
	 * @param array<int, array<string, mixed>> $unbilled The month's unbilled events.
	 * @param array<string, mixed> $summary The aggregate of the unbilled events.
	 *
	 * @return array{tenantId:string, month:string, eventCount:int, amount:float, currency:string, exported:bool, invoiceRef:?string, error:?string}
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	private function invoiceResult(string $tenantId, string $month, array $unbilled, array $summary): array {
		$amount = (float)$summary['totalAmount'];
		$currency = 'EUR';
		if ($unbilled !== []) {
			$currency = (string)($unbilled[0]['currency'] ?? 'EUR');
		}

		return [
			'tenantId' => $tenantId,
			'month' => $month,
			'eventCount' => count($unbilled),
			'amount' => $amount,
			'currency' => $currency,
			'exported' => false,
			'invoiceRef' => null,
			'error' => null,
		];
	}//end invoiceResult()

	/**
	 * Export the unbilled events as one invoice and stamp them.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $month YYYY-MM.
	 * @param array<int, array<string, mixed>> $unbilled The month's unbilled events.
	 * @param array<string, mixed> $result The answer so far, in the shape this method returns.
	 *
	 * @return array{tenantId:string, month:string, eventCount:int, amount:float, currency:string, exported:bool, invoiceRef:?string, error:?string}
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	private function exportUnbilled(string $tenantId, string $month, array $unbilled, array $result): array {
		$payload = $this->shillinq->buildInvoicePayload(tenantId: $tenantId, month: $month, events: $unbilled);
		$exportRc = $this->shillinq->exportInvoice(payload: $payload);
		if ($exportRc['success'] !== true) {
			$result['error'] = (string)($exportRc['lastError'] ?? 'export failed');
			return $result;
		}

		$invoiceRef = (string)($exportRc['invoiceRef'] ?? '');
		$result['exported'] = true;
		$result['invoiceRef'] = $invoiceRef;
		$this->markExported(events: $unbilled, invoiceRef: $invoiceRef);

		return $result;
	}//end exportUnbilled()

	/**
	 * Emit a billing event. Insert-only — invoiceRef stays NULL until the
	 * Shillinq exporter sets it.
	 *
	 * @param string                                                      $tenantId  Tenant UUID.
	 * @param string                                                      $eventType Event type (must be in ALLOWED_EVENT_TYPES).
	 * @param array{quantity?: float, unitPrice?: float, currency?: string} $amount    The quantity (default 1; negative for
	 *                                                                             refunds), the unit price (default 0) and
	 *                                                                             the currency (default EUR).
	 *
	 * @return array<string,mixed>|null Persisted event row.
	 *
	 * @throws InvalidArgumentException On invalid event type.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	public function emitEvent(string $tenantId, string $eventType, array $amount = []): ?array {
		if (in_array($eventType, self::ALLOWED_EVENT_TYPES, true) === false) {
			throw new InvalidArgumentException('Unknown billing event type: ' . $eventType);
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$event = ['tenantRef' => $tenantId, 'eventType' => $eventType] + $this->amountFields(amount: $amount);

		return $this->insertEvent(objectService: $objectService, event: $event);
	}//end emitEvent()

	/**
	 * The quantity, unit price and currency of an event, defaulted to 1, 0 and EUR.
	 *
	 * @param array{quantity?: float, unitPrice?: float, currency?: string} $amount The given amount.
	 *
	 * @return array{quantity: float, unitPrice: float, currency: string}
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	private function amountFields(array $amount): array {
		$amount = $amount + ['quantity' => 1.0, 'unitPrice' => 0.0, 'currency' => 'EUR'];

		return [
			'quantity' => (float)$amount['quantity'],
			'unitPrice' => (float)$amount['unitPrice'],
			'currency' => (string)$amount['currency'],
		];
	}//end amountFields()

	/**
	 * Insert one billing event row, stamped now and not yet invoiced.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $event         The tenantRef, eventType, quantity, unitPrice and currency.
	 *
	 * @return array<string,mixed>|null Persisted event row, or null when the save failed.
	 */
	private function insertEvent(object $objectService, array $event): ?array {
		$event['occurredAt'] = (new DateTimeImmutable('now'))->format(DATE_ATOM);
		$event['invoiceRef'] = null;
		$eventType = $event['eventType'];

		try {
			return $objectService->saveObject(
				object: $event,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: 'tenantBillingEvent'))
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: emitEvent failed', ['eventType' => $eventType, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end insertEvent()

	/**
	 * Aggregate billing for a month.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $month YYYY-MM.
	 *
	 * @return array{eventCount:int, totalAmount:float, byType:array<string, array{count:float, amount:float}>, unpricedCount:int}
	 *
	 * @throws InvalidArgumentException When month is malformed.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	public function getMonthBilling(string $tenantId, string $month): array {
		if (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
			throw new InvalidArgumentException('Month must be YYYY-MM: ' . $month);
		}

		$events = $this->fetchEventsForMonth(tenantId: $tenantId, month: $month);
		return $this->aggregate(events: $events);
	}//end getMonthBilling()

	/**
	 * Compute the net effect across events (refunds reduce totals).
	 *
	 * @param array<int, array<string,mixed>> $events Event rows.
	 *
	 * @return array{eventCount:int, totalAmount:float, byType:array<string, array{count:float, amount:float}>, unpricedCount:int}
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-billing-event-emission-on-case-lifecycle-req-007-a
	 */
	public function aggregate(array $events): array {
		$byType = [];
		$totalAmount = 0.0;
		$unpriced = 0;
		foreach ($events as $event) {
			$type = (string)($event['eventType'] ?? 'unknown');

			// 🔴 AN EVENT NOBODY CAN PRICE IS COUNTED, NOT BILLED AT ZERO. The
			// casts below used to turn a missing or malformed quantity or unit
			// price into 0, and the line was invoiced for nothing: the tenant
			// underpays and the invoice looks complete. The comment on
			// runInvoicing() already records that every tenant invoice was once
			// EUR0; this is the quiet version of the same failure, one line at
			// a time.
			$quantity = ($event['quantity'] ?? null);
			$unit = ($event['unitPrice'] ?? null);
			if (is_numeric($quantity) === false || is_numeric($unit) === false) {
				++$unpriced;
				continue;
			}

			$amount = ((float)$quantity * (float)$unit);

			if (isset($byType[$type]) === false) {
				$byType[$type] = ['count' => 0.0, 'amount' => 0.0];
			}

			$byType[$type]['count'] += (float)$quantity;
			$byType[$type]['amount'] += $amount;
			$totalAmount += $amount;
		}

		return [
			'eventCount' => count($events),
			'totalAmount' => round($totalAmount, 2),
			'byType' => $byType,
			// A total with unpriced events behind it is a floor, not a total.
			'unpricedCount' => $unpriced,
		];
	}//end aggregate()

	/**
	 * Mark a batch of events as exported under a single invoice reference.
	 *
	 * @param array<int, array<string,mixed>> $events Event rows.
	 * @param string $invoiceRef Shillinq invoice ref.
	 *
	 * @return int Number of events updated.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	public function markExported(array $events, string $invoiceRef): int {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return 0;
		}

		$updated = 0;
		foreach ($events as $event) {
			if (($event['invoiceRef'] ?? null) !== null) {
				// Already exported — idempotent skip.
				continue;
			}

			$event['invoiceRef'] = $invoiceRef;
			$updated += $this->writeExported(objectService: $objectService, event: $event);
		}

		return $updated;
	}//end markExported()

	/**
	 * Write one exported event back, counting it when the write succeeds.
	 *
	 * @param object               $objectService The OpenRegister object service.
	 * @param array<string, mixed> $event         The event row, invoice ref set.
	 *
	 * @return int 1 when the event was written, 0 when the write failed.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	private function writeExported(object $objectService, array $event): int {
		try {
			$uuidArg = $this->uuidArgOf(event: $event);

			$objectService->saveObject(
				object: $event,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: 'tenantBillingEvent'),
					uuid: $uuidArg
				)
			);
			return 1;
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: markExported write failed', ['exception' => $e->getMessage()]);
		}

		return 0;
	}//end writeExported()

	/**
	 * The uuid an event row is saved under, or null for a row that has none.
	 *
	 * @param array<string, mixed> $event The event row.
	 *
	 * @return string|null The uuid, or null.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	private function uuidArgOf(array $event): ?string {
		$uuid = (string)($event['uuid'] ?? $event['id'] ?? '');
		$uuidArg = null;
		if ($uuid !== '') {
			$uuidArg = $uuid;
		}

		return $uuidArg;
	}//end uuidArgOf()

	/**
	 * Fetch all events for a given month for a tenant.
	 *
	 * `findAll()` returns `ObjectEntity` objects. The month filter below used
	 * to index them as arrays, outside any catch, so every billing figure and
	 * every invoice run for a tenant with events died on the first row. Each
	 * row is read as an array first, and a row that carries nothing readable
	 * has no `occurredAt` and so falls outside every month.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $month YYYY-MM.
	 *
	 * @return array<int, array<string,mixed>>
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	public function fetchEventsForMonth(string $tenantId, string $month): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$rows = $objectService->findAll($this->eventsQuery(tenantId: $tenantId));
		} catch (Throwable $e) {
			return [];
		}

		return $this->eventsInMonth(rows: $rows, month: $month);
	}//end fetchEventsForMonth()

	/**
	 * The findAll() config that reads a tenant's billing events.
	 *
	 * ObjectService::findAll() takes a single $config array — the previous
	 * named-argument form threw "Unknown named parameter $register" and
	 * was swallowed by the catch. Register/schema live inside
	 * `filters`; limit/offset are top-level config keys.
	 *
	 * @param string $tenantId Tenant UUID.
	 *
	 * @return array<string, mixed> The config.
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	private function eventsQuery(string $tenantId): array {
		return [
			'filters' => [
				'register' => AppIdentity::REGISTER_SLUG,
				'schema' => 'tenantBillingEvent',
				'tenantRef' => $tenantId,
			],
			'limit' => 5000,
			'offset' => 0,
		];
	}//end eventsQuery()

	/**
	 * The rows, read as events, that occurred in the month.
	 *
	 * @param mixed  $rows  What findAll() answered.
	 * @param string $month YYYY-MM.
	 *
	 * @return array<int, array<string,mixed>>
	 *
	 * @spec openspec/specs/tenant-billing/spec.md#requirement-daily-billing-export-to-shillinq-req-007-b
	 */
	private function eventsInMonth(mixed $rows, string $month): array {
		if (is_array($rows) === false) {
			$rows = [];
		}

		$events = array_map(
			fn (mixed $row): array => $this->rowNormaliser->normalise(row: $row)['data'],
			$rows
		);

		return array_values(
			array_filter($events, static fn (array $e): bool => str_starts_with((string)($e['occurredAt'] ?? ''), $month))
		);
	}//end eventsInMonth()
}//end class
