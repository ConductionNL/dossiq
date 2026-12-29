<?php

/**
 * The billing overview reads board DqTenant's Facturatie tiles off the events.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use DateTimeImmutable;
use OCA\Dossiq\Service\Tenant\BillingWords;
use OCA\Dossiq\Service\Tenant\TenantBillingOverview;
use OCA\Dossiq\Service\Tenant\TenantPackageStanding;
use OCA\Dossiq\Service\TenantBillingService;
use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Tenant\TenantBillingOverview::class)]
#[CoversClass(\OCA\Dossiq\Service\Tenant\BillingWords::class)]
#[CoversClass(\OCA\Dossiq\Service\Tenant\TenantPackageStanding::class)]
#[UsesClass(\OCA\Dossiq\Service\TenantBillingService::class)]
class TenantBillingOverviewTest extends TestCase {
	/**
	 * Board DqTenant's Waterland events: September and October fees, a case and its refund on 13 October.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const EVENTS = [
		['eventType' => 'case_refund', 'quantity' => -1, 'unitPrice' => 1.2, 'occurredAt' => '2026-10-13T10:00:00+00:00', 'invoiceRef' => null],
		['eventType' => 'case_created', 'quantity' => 1, 'unitPrice' => 1.2, 'occurredAt' => '2026-10-13T09:00:00+00:00', 'invoiceRef' => null],
		['eventType' => 'subscription_fee', 'quantity' => 1, 'unitPrice' => 450, 'occurredAt' => '2026-10-07T00:00:00+00:00', 'invoiceRef' => 'INV-2026-10'],
		['eventType' => 'subscription_fee', 'quantity' => 1, 'unitPrice' => 450, 'occurredAt' => '2026-09-07T00:00:00+00:00', 'invoiceRef' => 'INV-2026-09'],
	];

	/**
	 * An IL10N in Dutch number format that keeps the English source words.
	 *
	 * @return IL10N The double.
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params = []): string => vsprintf($text, (array)$params));
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count, array $params = []): string {
				$text = str_replace('%n', (string)$count, ($count === 1 ? $one : $many));
				return vsprintf($text, $params);
			}
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		$l10n->method('getLanguageCode')->willReturn('nl');

		return $l10n;
	}//end l10n()

	/**
	 * A billing service that answers the events from memory, as fetchEventsForMonth filters them.
	 *
	 * @return TenantBillingService The service.
	 */
	private function billing(): TenantBillingService {
		$real = new TenantBillingService(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			shillinq: $this->createMock(\OCA\Dossiq\Service\ShillinqIntegrationService::class),
		);

		$billing = $this->getMockBuilder(TenantBillingService::class)
			->disableOriginalConstructor()
			->onlyMethods(['fetchEventsForMonth', 'aggregate'])
			->getMock();
		$billing->method('fetchEventsForMonth')->willReturnCallback(
			static fn (string $tenantId, string $prefix): array => array_values(
				array_filter(self::EVENTS, static fn (array $e): bool => str_starts_with($e['occurredAt'], $prefix))
			)
		);
		$billing->method('aggregate')->willReturnCallback(static fn (array $events): array => $real->aggregate(events: $events));

		return $billing;
	}//end billing()

	/**
	 * The overview over the board's events, with a fixed package standing.
	 *
	 * @param array<string, mixed>|null $standing The package standing.
	 *
	 * @return array<string, mixed> The overview on 20 October 2026.
	 */
	private function overview(?array $standing = ['within' => true, 'state' => 'Within the package', 'line' => '0 of 5.000 cases, 1 of 50 users']): array {
		$package = $this->createMock(TenantPackageStanding::class);
		$package->method('standing')->willReturn($standing);

		$service = new TenantBillingOverview(
			billing: $this->billing(),
			words: new BillingWords(l10n: $this->l10n()),
			package: $package,
			l10n: $this->l10n(),
		);

		return $service->overview(tenantId: 't-1', today: new DateTimeImmutable('2026-10-20T12:00:00Z'));
	}//end overview()

	/**
	 * This month reads € 450,00 made of one case, its refund and the fee, in the board's order.
	 *
	 * @return void
	 */
	public function testThisMonthNamesItsLinesInTheBoardsOrder(): void {
		$month = $this->overview()['month'];

		$this->assertSame('oktober', $month['name']);
		// Board DqTenant names the tile after its month: "Oktober".
		$this->assertSame('Oktober', $month['label']);
		$this->assertEqualsWithDelta(450.0, $month['amount'], 0.001);
		$this->assertMatchesRegularExpression('/^1 case € 1,20 · refund -€ 1,20 · monthly fee € 450,00$/u', str_replace(["\u{a0}", "\u{2212}"], [' ', '-'], $month['lines']));
	}//end testThisMonthNamesItsLinesInTheBoardsOrder()

	/**
	 * This year is € 900,00 over september and oktober; the year is expected at € 1.800,00.
	 *
	 * @return void
	 */
	public function testThisYearAndTheExpectedTotal(): void {
		$overview = $this->overview();

		$this->assertEqualsWithDelta(900.0, $overview['year']['amount'], 0.001);
		$this->assertSame('september and oktober', $overview['year']['months']);
		$this->assertEqualsWithDelta(1800.0, $overview['expected']['amount'], 0.001);
	}//end testThisYearAndTheExpectedTotal()

	/**
	 * One invoice per invoice reference, newest first, titled by its month.
	 *
	 * @return void
	 */
	public function testTheInvoicesAreTheStampedReferencesNewestFirst(): void {
		$invoices = $this->overview()['invoices'];

		$this->assertSame(['INV-2026-10', 'INV-2026-09'], array_column($invoices, 'invoiceRef'));
		$this->assertSame('Invoice oktober 2026', $invoices[0]['title']);
		$this->assertEqualsWithDelta(450.0, $invoices[0]['amount'], 0.001);
		$this->assertNotSame('', $invoices[0]['amountText']);
		$this->assertSame('2026-10', $invoices[0]['month']);
	}//end testTheInvoicesAreTheStampedReferencesNewestFirst()

	/**
	 * Early in November, with nothing billed yet, the first tile still reads October.
	 *
	 * @return void
	 */
	public function testTheFirstTileReadsTheLatestMonthWithEvents(): void {
		$service = new TenantBillingOverview(
			billing: $this->billing(),
			words: new BillingWords(l10n: $this->l10n()),
			package: $this->createMock(TenantPackageStanding::class),
			l10n: $this->l10n(),
		);

		$month = $service->overview(tenantId: 't-1', today: new DateTimeImmutable('2026-11-02T12:00:00Z'))['month'];

		$overview = $service->overview(tenantId: 't-1', today: new DateTimeImmutable('2026-11-02T12:00:00Z'));
		$this->assertSame('oktober', $month['name']);
		$this->assertEqualsWithDelta(450.0, $month['amount'], 0.001);
		// November and December are still to come at October's average.
		$this->assertEqualsWithDelta(1800.0, $overview['expected']['amount'], 0.001);
	}//end testTheFirstTileReadsTheLatestMonthWithEvents()

	/**
	 * A year without events expects nothing, rather than dividing by zero.
	 *
	 * @return void
	 */
	public function testAYearWithoutEventsExpectsNothing(): void {
		$service = new TenantBillingOverview(
			billing: $this->billing(),
			words: new BillingWords(l10n: $this->l10n()),
			package: $this->createMock(TenantPackageStanding::class),
			l10n: $this->l10n(),
		);

		$overview = $service->overview(tenantId: 't-1', today: new DateTimeImmutable('2025-05-01T12:00:00Z'));

		$this->assertSame(0.0, $overview['expected']['amount']);
		$this->assertSame('', $overview['month']['lines']);
		$this->assertSame('', $overview['year']['months']);
	}//end testAYearWithoutEventsExpectsNothing()

	/**
	 * Within the package while every usage fits its limit; over once one passes it; no limit always fits.
	 *
	 * @return void
	 */
	public function testThePackageStanding(): void {
		$standing = new TenantPackageStanding(
			organisations: $this->createMock(TenantOrganisationResolver::class),
			container: $this->createMock(ContainerInterface::class),
			words: new BillingWords(l10n: $this->l10n()),
			l10n: $this->l10n(),
			logger: $this->createMock(LoggerInterface::class),
		);

		$within = $standing->describe(figures: ['cases' => 0, 'caseLimit' => 5000, 'users' => 1, 'userLimit' => 50]);
		$this->assertTrue($within['within']);
		$this->assertSame('Within the package', $within['state']);
		$this->assertSame('0 of 5.000 cases, 1 of 50 users', $within['line']);

		$over = $standing->describe(figures: ['cases' => 12, 'caseLimit' => null, 'users' => 51, 'userLimit' => 50]);
		$this->assertFalse($over['within']);
		$this->assertSame('Over the package', $over['state']);
		$this->assertSame('12 cases, 51 of 50 users', $over['line']);
	}//end testThePackageStanding()
}//end class
