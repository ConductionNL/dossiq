<?php

/**
 * The billing endpoints answer from TenantBillingService, and refuse a bad month.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/tenant-billing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\TenantBillingController;
use OCA\Dossiq\Service\Tenant\TenantBillingOverview;
use OCA\Dossiq\Service\TenantBillingService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Controller\TenantBillingController::class)]
class TenantBillingControllerTest extends TestCase {
	/**
	 * The controller over a billing double.
	 *
	 * @param TenantBillingService       $billing  The billing service.
	 * @param TenantBillingOverview|null $overview The overview, a double when null.
	 *
	 * @return TenantBillingController The controller.
	 */
	private function controller(TenantBillingService $billing, ?TenantBillingOverview $overview = null): TenantBillingController {
		return new TenantBillingController(
			request: $this->createMock(IRequest::class),
			billingService: $billing,
			overview: ($overview ?? $this->createMock(TenantBillingOverview::class))
		);
	}//end controller()

	/**
	 * The summary is the service's answer for that tenant and month.
	 *
	 * @return void
	 */
	public function testTheSummaryIsTheServicesAnswer(): void {
		$billing = $this->createMock(TenantBillingService::class);
		$billing->expects($this->once())->method('getMonthBilling')->with('t-1', '2026-09')->willReturn(['amount' => 12.5]);

		$response = $this->controller(billing: $billing)->summary('t-1', '2026-09');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true, 'summary' => ['amount' => 12.5]], $response->getData());
	}//end testTheSummaryIsTheServicesAnswer()

	/**
	 * The overview is the overview service's answer for that tenant.
	 *
	 * @return void
	 */
	public function testTheOverviewIsTheOverviewsAnswer(): void {
		$overview = $this->createMock(TenantBillingOverview::class);
		$overview->expects($this->once())->method('overview')->with('t-1')->willReturn(['month' => ['amount' => 450.0]]);

		$response = $this->controller(billing: $this->createMock(TenantBillingService::class), overview: $overview)->overview('t-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true, 'overview' => ['month' => ['amount' => 450.0]]], $response->getData());
	}//end testTheOverviewIsTheOverviewsAnswer()

	/**
	 * The run answers with the invoice.
	 *
	 * @return void
	 */
	public function testTheRunAnswersWithTheInvoice(): void {
		$billing = $this->createMock(TenantBillingService::class);
		$billing->expects($this->once())->method('runInvoicing')->with('t-1', '2026-09')->willReturn(['invoiceRef' => 'INV-9']);

		$response = $this->controller(billing: $billing)->run('t-1', '2026-09');

		$this->assertSame(['success' => true, 'invoice' => ['invoiceRef' => 'INV-9']], $response->getData());
	}//end testTheRunAnswersWithTheInvoice()

	/**
	 * A run that hands nothing to the finance app is a 409 with the reason.
	 *
	 * @return void
	 */
	public function testARunThatExportsNothingSaysWhy(): void {
		$billing = $this->createMock(TenantBillingService::class);
		$billing->method('runInvoicing')->willReturn(['exported' => false, 'error' => 'no unbilled events']);

		$response = $this->controller(billing: $billing)->run('t-1', 'previous');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('no unbilled events', $response->getData()['error']);
	}//end testARunThatExportsNothingSaysWhy()

	/**
	 * A month the service refuses is a 400 on both endpoints.
	 *
	 * @return void
	 */
	public function testARefusedMonthIsABadRequest(): void {
		$billing = $this->createMock(TenantBillingService::class);
		$billing->method('getMonthBilling')->willThrowException(new InvalidArgumentException('Invalid month'));
		$billing->method('runInvoicing')->willThrowException(new InvalidArgumentException('Invalid month'));
		$controller = $this->controller(billing: $billing);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->summary('t-1', 'not-a-month')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->run('t-1', 'not-a-month')->getStatus());
	}//end testARefusedMonthIsABadRequest()
}//end class
