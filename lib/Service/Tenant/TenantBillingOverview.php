<?php

/**
 * Dossiq Tenant Billing Overview
 *
 * The figures board DqTenant draws at the head of the Facturatie card: this
 * month with its lines, this year with its months, the year's expected total
 * and the invoices made so far. All of it is read from the tenant's billing
 * events; nothing is stored.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Tenant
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
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Tenant;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TenantBillingServiceInterface;
use OCP\IL10N;

/**
 * A tenant's billing figures for the overview tiles and the invoice list.
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */
class TenantBillingOverview {
	/**
	 * The order event types are named in a month's line (board DqTenant:
	 * cases, then the refund, then the monthly fee).
	 *
	 * @var array<int, string>
	 */
	private const LINE_ORDER = [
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
	 * Constructor.
	 *
	 * @param TenantBillingServiceInterface $billing The tenant's billing events and their sums.
	 * @param BillingWords                  $words   Amounts and months in the reader's language.
	 * @param TenantPackageStanding         $package Whether the tenant is within its package.
	 * @param IL10N                         $l10n    Words the invoice titles.
	 */
	public function __construct(
		private readonly TenantBillingServiceInterface $billing,
		private readonly BillingWords $words,
		private readonly TenantPackageStanding $package,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The overview of one tenant on a given day.
	 *
	 * @param string                 $tenantId The tenant (organisation) uuid.
	 * @param DateTimeImmutable|null $today    The day to read from; now when null.
	 *
	 * @return array<string, mixed> Keys month, year, expected, quota (null when unreadable) and invoices.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function overview(string $tenantId, ?DateTimeImmutable $today = null): array {
		$today = ($today ?? new DateTimeImmutable('now'));

		// The billing service filters on the start of occurredAt, so a year reads as its own prefix.
		$yearEvents = $this->billing->fetchEventsForMonth(tenantId: $tenantId, month: $today->format('Y'));
		$allEvents  = $this->billing->fetchEventsForMonth(tenantId: $tenantId, month: '');
		$month      = $this->latestMonth(events: $yearEvents, today: $today);

		$year = $this->year(events: $yearEvents);

		return [
			'month' => $this->month(events: $this->inMonth(events: $yearEvents, month: $month), month: $month),
			'year' => $year,
			'expected' => $this->expected(year: $year, month: $month),
			'quota' => $this->package->standing(tenantId: $tenantId),
			'invoices' => $this->invoices(events: $allEvents),
		];
	}//end overview()

	/**
	 * This month's tile: its total and one line naming what it is made of.
	 *
	 * @param array<int, array<string, mixed>> $events The month's events.
	 * @param string                           $month  YYYY-MM.
	 *
	 * @return array{name: string, label: string, amount: float, lines: string}
	 */
	private function month(array $events, string $month): array {
		$summary = $this->billing->aggregate(events: $events);
		$parts   = [];
		foreach (self::LINE_ORDER as $type) {
			if (isset($summary['byType'][$type]) === false) {
				continue;
			}

			$part    = $summary['byType'][$type];
			$parts[] = $this->words->eventPart(
				eventType: $type,
				count: (float)$part['count'],
				amount: $this->words->money(amount: round((float)$part['amount'], 2))
			);
		}

		$name = $this->words->monthName(month: $month);

		return [
			'name' => $name,
			// The tile's own label, as board DqTenant writes it ("Oktober").
			'label' => mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1),
			'amount' => (float)$summary['totalAmount'],
			'lines' => implode(' · ', $parts),
		];
	}//end month()

	/**
	 * This year's tile: its total and the months that carried events.
	 *
	 * @param array<int, array<string, mixed>> $events The year's events.
	 *
	 * @return array{amount: float, monthCount: int, months: string}
	 */
	private function year(array $events): array {
		$months = [];
		foreach ($events as $event) {
			$months[substr((string)($event['occurredAt'] ?? ''), 0, 7)] = true;
		}

		$months = array_keys($months);
		sort($months);

		return [
			'amount' => (float)$this->billing->aggregate(events: $events)['totalAmount'],
			'monthCount' => count($months),
			'months' => $this->words->listOf(names: array_map(fn (string $yearMonth): string => $this->words->monthName(month: $yearMonth), $months)),
		];
	}//end year()

	/**
	 * The year's expected total: what it has cost so far, plus its average
	 * month for every month after the latest one with events (so early in
	 * December the December fee is still expected).
	 *
	 * @param array{amount: float, monthCount: int, months: string} $year  This year's tile.
	 * @param string                                                  $month The latest month with events, YYYY-MM.
	 *
	 * @return array{amount: float}
	 */
	private function expected(array $year, string $month): array {
		if ($year['monthCount'] === 0) {
			return ['amount' => 0.0];
		}

		$monthsToCome = (float)(12 - (int)substr($month, 5, 2));
		$average      = ($year['amount'] / (float)$year['monthCount']);

		return ['amount' => round($year['amount'] + ($average * $monthsToCome), 2)];
	}//end expected()

	/**
	 * The invoices made so far, newest first: one per invoice reference the
	 * billing run stamped on its events.
	 *
	 * @param array<int, array<string, mixed>> $events Every event of the tenant.
	 *
	 * @return array<int, array{invoiceRef: string, month: string, title: string, amount: float, amountText: string}>
	 */
	private function invoices(array $events): array {
		$invoices = [];
		foreach ($this->groupedByInvoice(events: $events) as $ref => $billed) {
			$invoices[] = $this->invoiceOf(ref: (string)$ref, billed: $billed);
		}

		usort($invoices, static fn (array $a, array $b): int => strcmp($b['month'], $a['month']));

		return $invoices;
	}//end invoices()

	/**
	 * The events that carry an invoice reference, grouped by it.
	 *
	 * @param array<int, array<string, mixed>> $events Every event of the tenant.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The events per invoice reference.
	 */
	private function groupedByInvoice(array $events): array {
		$byRef = [];
		foreach ($events as $event) {
			$ref = (string)($event['invoiceRef'] ?? '');
			if ($ref !== '') {
				$byRef[$ref][] = $event;
			}
		}

		return $byRef;
	}//end groupedByInvoice()

	/**
	 * One invoice: its month, its title and what its events add up to.
	 *
	 * @param string                           $ref    The invoice reference.
	 * @param array<int, array<string, mixed>> $billed The events billed on it.
	 *
	 * @return array{invoiceRef: string, month: string, title: string, amount: float, amountText: string} The invoice.
	 */
	private function invoiceOf(string $ref, array $billed): array {
		$month  = min(array_map(static fn (array $e): string => substr((string)($e['occurredAt'] ?? ''), 0, 7), $billed));
		$amount = (float)$this->billing->aggregate(events: $billed)['totalAmount'];

		return [
			'invoiceRef' => $ref,
			'month' => $month,
			'title' => $this->l10n->t('Invoice %s', [$this->words->monthAndYear(month: $month)]),
			'amount' => $amount,
			'amountText' => $this->words->money(amount: $amount),
		];
	}//end invoiceOf()

	/**
	 * The month the first tile reads: the latest of this year with events,
	 * so on the first of a month the tile still shows the month just billed
	 * rather than an empty one; the current month when the year has none.
	 *
	 * @param array<int, array<string, mixed>> $events The year's events.
	 * @param DateTimeImmutable                $today  The day read from.
	 *
	 * @return string YYYY-MM.
	 */
	private function latestMonth(array $events, DateTimeImmutable $today): string {
		$current = $today->format('Y-m');
		$latest  = '';
		foreach ($events as $event) {
			$month = substr((string)($event['occurredAt'] ?? ''), 0, 7);
			if ($month > $latest && $month <= $current) {
				$latest = $month;
			}
		}

		if ($latest === '') {
			return $current;
		}

		return $latest;
	}//end latestMonth()

	/**
	 * The events that occurred in one month.
	 *
	 * @param array<int, array<string, mixed>> $events The events.
	 * @param string                           $month  YYYY-MM.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function inMonth(array $events, string $month): array {
		return array_values(array_filter($events, static fn (array $e): bool => str_starts_with((string)($e['occurredAt'] ?? ''), $month)));
	}//end inMonth()
}//end class
