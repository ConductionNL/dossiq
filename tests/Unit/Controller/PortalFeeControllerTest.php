<?php

/**
 * Tests for PortalFeeController: the portal's pay action for a fee.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PortalFeeController;
use OCA\Dossiq\Controller\Support\PortalAssertionGate;
use OCA\Dossiq\Portal\PortalAssertionVerifier;
use OCA\Dossiq\Service\Money\PortalFeePayment;
use OCA\Dossiq\Tests\Unit\Portal\PortalAssertionVerifierTest;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PortalFeeControllerTest extends TestCase {
	private PortalFeePayment&MockObject $payments;

	private function controller(string $assertion, array $body): PortalFeeController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($name === PortalAssertionVerifier::HEADER) ? $assertion : '');
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');
		$this->payments = $this->createMock(PortalFeePayment::class);

		return new PortalFeeController(
			appName: 'dossiq',
			request: $request,
			gate: new PortalAssertionGate(
				verifier: new PortalAssertionVerifier(config: null, secretOverride: 'a-dedicated-portaliq-secret-0123'),
				throttler: $this->createMock(IThrottler::class),
				logger: $this->createMock(LoggerInterface::class),
			),
			payments: $this->payments,
		);
	}//end controller()

	private const BODY = ['reference' => '2026-0042', 'amount' => '25.00', 'currency' => 'EUR', 'description' => 'Leges', 'returnUrl' => 'https://portal.example/x', 'subjectRef' => 'subj-mallory'];

	public function testTheAssertedSubjectPaysWithTheForwardedFee(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(), self::BODY);
		$this->payments->expects(self::once())->method('pay')
			->with(
				['subject' => 'subject-ref-anna', 'trust' => 'substantial'],
				[
					'reference' => '2026-0042',
					'amount' => '25.00',
					'currency' => 'EUR',
					'description' => 'Leges',
					'returnUrl' => 'https://portal.example/x',
					'intakeChannel' => '',
				]
			)
			->willReturn(['status' => 201, 'body' => ['checkoutUrl' => 'https://www.mollie.com/checkout/abc', 'paymentIntentId' => 'tr_abc']]);

		$response = $controller->pay();

		self::assertSame(201, $response->getStatus());
		self::assertSame('https://www.mollie.com/checkout/abc', $response->getData()['checkoutUrl']);
	}//end testTheAssertedSubjectPaysWithTheForwardedFee()

	public function testANumericAmountIsReadAsADecimal(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(), ['amount' => 25] + self::BODY);
		$this->payments->expects(self::once())->method('pay')
			->with(self::anything(), self::callback(static fn (array $fee): bool => $fee['amount'] === '25.00'))
			->willReturn(['status' => 201, 'body' => []]);

		$controller->pay();
	}//end testANumericAmountIsReadAsADecimal()

	public function testWithoutAValidAssertionTheAnswerIs401(): void {
		$controller = $this->controller('not-a-jwt', self::BODY);
		$this->payments->expects(self::never())->method('pay');

		self::assertSame(401, $controller->pay()->getStatus());
	}//end testWithoutAValidAssertionTheAnswerIs401()

	public function testASupplierIsRefused(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['audience' => 'supplier']), self::BODY);
		$this->payments->expects(self::never())->method('pay');

		self::assertSame(403, $controller->pay()->getStatus());
	}//end testASupplierIsRefused()

	public function testTheAssertedTrustIsPassedOn(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['trust' => 'low']), self::BODY);
		$this->payments->expects(self::once())->method('pay')
			->with(['subject' => 'subject-ref-anna', 'trust' => 'low'], self::anything())
			->willReturn(['status' => 403, 'body' => ['error' => 'forbidden']]);

		self::assertSame(403, $controller->pay()->getStatus());
	}//end testTheAssertedTrustIsPassedOn()

	public function testARefusalKeepsItsStatus(): void {
		$controller = $this->controller(PortalAssertionVerifierTest::mint(['trust' => 'high']), self::BODY);
		$this->payments->method('pay')->willReturn(['status' => 409, 'body' => ['error' => 'nothing_to_pay']]);

		$response = $controller->pay();

		self::assertSame([409, ['error' => 'nothing_to_pay']], [$response->getStatus(), $response->getData()]);
	}//end testARefusalKeepsItsStatus()

	/**
	 * The status is read for the asserted subject, never a subject in the body.
	 *
	 * @return void
	 */
	public function testTheStatusIsReadForTheAssertedSubjectAndReference(): void {
		$controller = $this->controller(assertion: PortalAssertionVerifierTest::mint(), body: ['reference' => '2026-0042', 'subjectRef' => 'subj-mallory']);
		$this->payments->expects(self::once())->method('status')
			->with(['subject' => 'subject-ref-anna', 'trust' => 'substantial'], '2026-0042')
			->willReturn(['status' => 200, 'body' => ['reference' => '2026-0042', 'paymentState' => 'paid', 'paymentStateCheckedAt' => 'now']]);

		$response = $controller->status();

		self::assertSame(expected: [200, 'paid'], actual: [$response->getStatus(), $response->getData()['paymentState']]);
	}//end testTheStatusIsReadForTheAssertedSubjectAndReference()

	/**
	 * Without a valid assertion the status is 401.
	 *
	 * @return void
	 */
	public function testTheStatusWithoutAValidAssertionIs401(): void {
		$controller = $this->controller(assertion: 'not-a-jwt', body: ['reference' => '2026-0042']);
		$this->payments->expects(self::never())->method('status');

		self::assertSame(expected: 401, actual: $controller->status()->getStatus());
	}//end testTheStatusWithoutAValidAssertionIs401()

	/**
	 * A supplier is refused the status.
	 *
	 * @return void
	 */
	public function testTheStatusRefusesASupplier(): void {
		$controller = $this->controller(assertion: PortalAssertionVerifierTest::mint(['audience' => 'supplier']), body: ['reference' => '2026-0042']);
		$this->payments->expects(self::never())->method('status');

		self::assertSame(expected: 403, actual: $controller->status()->getStatus());
	}//end testTheStatusRefusesASupplier()
}//end class
