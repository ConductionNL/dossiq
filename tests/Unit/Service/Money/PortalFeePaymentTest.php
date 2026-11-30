<?php

/**
 * Tests for PortalFeePayment: the pay action behind a portal fee.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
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

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use InvalidArgumentException;
use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\PortalFeeCases;
use OCA\Dossiq\Service\Money\PortalFeePayment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class PortalFeePaymentTest extends TestCase {
	private PortalFeeCases&MockObject $cases;

	private CasePaymentReader&MockObject $payments;

	/**
	 * What the leaf was asked, as [appId, register, schema, objectId, payload].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $asked = [];

	protected function setUp(): void {
		$this->cases    = $this->createMock(PortalFeeCases::class);
		$this->payments = $this->createMock(CasePaymentReader::class);
		$this->asked    = [];
	}//end setUp()

	private function service(): PortalFeePayment {
		return new PortalFeePayment(cases: $this->cases, payments: $this->payments, logger: $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A leaf that records what it is asked and answers with $answer, or throws it.
	 */
	private function leaf(array|\Throwable $answer): object {
		$test = $this;
		return new class($test, $answer) {
			public function __construct(private PortalFeePaymentTest $test, private array|\Throwable $answer) {
			}

			public function list(): array {
				return ['items' => []];
			}

			public function createAsApp(string $appId, string $register, string $schema, string $objectId, array $payload): array {
				$this->test->asked[] = [$appId, $register, $schema, $objectId, $payload];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end leaf()

	private function ownCase(array $case = []): void {
		$this->cases->method('ownCase')->willReturn($case + ['id' => 'case-uuid-1', 'identifier' => '2026-0042', 'portalSubject' => 'subject-ref-anna', 'paymentState' => 'outstanding']);
	}//end ownCase()

	private const ANNA = ['subject' => 'subject-ref-anna', 'trust' => 'substantial'];

	private const FEE = ['reference' => '2026-0042', 'amount' => '25.00', 'currency' => 'EUR', 'description' => 'Leges evenementenvergunning'];

	public function testTheResidentsOwnCaseGetsALegesRequestAndItsCheckout(): void {
		$this->cases->expects(self::once())->method('ownCase')->with('subject-ref-anna', '2026-0042')
			->willReturn(['id' => 'case-uuid-1', 'identifier' => '2026-0042', 'portalSubject' => 'subject-ref-anna', 'paymentState' => 'outstanding']);
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(['id' => 'req-1', 'paymentLink' => 'https://www.mollie.com/checkout/abc', 'paymentIntentId' => 'tr_abc']));

		$result = $this->service()->pay(holder: self::ANNA, fee: self::FEE);

		self::assertSame(201, $result['status']);
		self::assertSame(['checkoutUrl' => 'https://www.mollie.com/checkout/abc', 'paymentIntentId' => 'tr_abc', 'paymentRequestId' => 'req-1'], $result['body']);
		self::assertCount(1, $this->asked);
		[$appId, $register, $schema, $objectId, $payload] = $this->asked[0];
		self::assertSame(['dossiq', 'dossiq', 'case', 'case-uuid-1'], [$appId, $register, $schema, $objectId]);
		self::assertSame('leges', $payload['requestType']);
		self::assertSame(25.0, $payload['amount']);
		self::assertSame('EUR', $payload['currency']);
		self::assertSame('Leges evenementenvergunning', $payload['description']);
		self::assertSame('case', $payload['subjectType']);
	}//end testTheResidentsOwnCaseGetsALegesRequestAndItsCheckout()

	/**
	 * The portal's return address is passed on to shillinq; anything unusable is dropped.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#1-2
	 */
	public function testThePortalsReturnAddressIsPassedOn(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(['id' => 'req-1', 'paymentLink' => 'https://instance.example/checkout/1', 'paymentIntentId' => 'MOCK-PAY-1']));
		$back = 'https://instance.example/index.php/apps/portaliq/site?portal=p&route=%2Ff&reference=2026-0042';

		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['returnUrl' => '  ' . $back . ' ']);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['returnUrl' => ['not', 'a', 'string']]);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['returnUrl' => "https://instance.example/\r\nLocation: x"]);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['returnUrl' => 'https://instance.example/' . str_repeat('a', 2100)]);

		self::assertSame([$back, '', '', '', ''], array_map(static fn (array $asked): string => $asked[4]['returnUrl'], $this->asked));
	}//end testThePortalsReturnAddressIsPassedOn()

	/**
	 * The portal names its channel when the amount is the case type's own fee;
	 * dossiq passes only `portal` on, so shillinq prices the leges from the
	 * schedule for that channel (REQ-FEE-01). Anything else is dropped.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-types-fee-is-published-in-shillinq-per-intake-channel-req-fee-01
	 *
	 * @return void
	 */
	public function testThePortalChannelIsPassedOnAndNothingElse(): void {
		$this->ownCase();
		$checkout = ['id' => 'req-1', 'paymentLink' => 'https://pay.example/x', 'paymentIntentId' => 'pi-1'];
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(answer: $checkout));

		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['intakeChannel' => 'portal']);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['intakeChannel' => 'desk']);
		$this->service()->pay(holder: self::ANNA, fee: self::FEE + ['intakeChannel' => ['portal']]);

		self::assertSame(expected: 'portal', actual: $this->asked[0][4]['intakeChannel']);
		foreach ([1, 2, 3] as $i) {
			self::assertArrayNotHasKey(key: 'intakeChannel', array: $this->asked[$i][4]);
		}
	}//end testThePortalChannelIsPassedOnAndNothingElse()

	public function testWithoutADescriptionTheCaseNumberNamesIt(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(['id' => 'req-1', 'paymentLink' => 'https://pay.example/x', 'paymentIntentId' => 'pi-1']));

		$this->service()->pay(holder: self::ANNA, fee: ['description' => ''] + self::FEE);

		self::assertSame('Leges 2026-0042', $this->asked[0][4]['description']);
	}//end testWithoutADescriptionTheCaseNumberNamesIt()

	public function testSomeoneElsesCaseIsNotFoundAndNothingIsRaised(): void {
		$this->cases->method('ownCase')->willReturn(null);
		$this->payments->expects(self::never())->method('paymentLeaf');

		$result = $this->service()->pay(holder: self::ANNA, fee: self::FEE);

		self::assertSame([404, ['error' => 'not_found']], [$result['status'], $result['body']]);
	}//end testSomeoneElsesCaseIsNotFoundAndNothingIsRaised()

	public function testACaseStoreThatCannotBeReadIsUnavailable(): void {
		$this->cases->method('ownCase')->willThrowException(new RuntimeException('database gone'));
		$this->payments->expects(self::never())->method('paymentLeaf');

		$result = $this->service()->pay(holder: self::ANNA, fee: self::FEE);

		self::assertSame([503, ['error' => 'payment_unavailable']], [$result['status'], $result['body']]);
	}//end testACaseStoreThatCannotBeReadIsUnavailable()

	public function testAPaidCaseHasNothingToPay(): void {
		$this->ownCase(['paymentState' => 'paid']);
		$this->payments->expects(self::never())->method('paymentLeaf');

		self::assertSame(409, $this->service()->pay(holder: self::ANNA, fee: self::FEE)['status']);
	}//end testAPaidCaseHasNothingToPay()

	public function testAWaivedCaseHasNothingToPay(): void {
		$this->ownCase(['paymentState' => 'waived']);

		self::assertSame(['error' => 'nothing_to_pay'], $this->service()->pay(holder: self::ANNA, fee: self::FEE)['body']);
	}//end testAWaivedCaseHasNothingToPay()

	public function testWithoutTheFinanceAppTheFeeIsUnavailable(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn(null);

		$result = $this->service()->pay(holder: self::ANNA, fee: self::FEE);

		self::assertSame([503, ['error' => 'payment_unavailable']], [$result['status'], $result['body']]);
	}//end testWithoutTheFinanceAppTheFeeIsUnavailable()

	public function testALeafWithoutAnAppCallerIsUnavailable(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn(new class {
			public function list(): array {
				return [];
			}
		});

		self::assertSame(503, $this->service()->pay(holder: self::ANNA, fee: self::FEE)['status']);
	}//end testALeafWithoutAnAppCallerIsUnavailable()

	public function testARequestShillinqRefusesIsPending(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(new InvalidArgumentException('A pending leges request already stands on this object (req-0).')));

		$result = $this->service()->pay(holder: self::ANNA, fee: self::FEE);

		self::assertSame([409, ['error' => 'payment_pending']], [$result['status'], $result['body']]);
	}//end testARequestShillinqRefusesIsPending()

	public function testAnAppWithoutTheGrantIsUnavailable(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(new RuntimeException('403 This app is not granted the payment.request action (paymentActionApps).')));

		self::assertSame(503, $this->service()->pay(holder: self::ANNA, fee: self::FEE)['status']);
	}//end testAnAppWithoutTheGrantIsUnavailable()

	public function testARequestWithoutACheckoutLinkIsUnavailable(): void {
		$this->ownCase();
		$this->payments->method('paymentLeaf')->willReturn($this->leaf(['id' => 'req-1', 'state' => 'pending']));

		self::assertSame(503, $this->service()->pay(holder: self::ANNA, fee: self::FEE)['status']);
	}//end testARequestWithoutACheckoutLinkIsUnavailable()

	public function testASessionBelowSubstantialIsRefusedBeforeAnythingIsRead(): void {
		$this->cases->expects(self::never())->method('ownCase');

		$result = $this->service()->pay(holder: ['subject' => 'subject-ref-anna', 'trust' => 'low'], fee: self::FEE);

		self::assertSame([403, ['error' => 'forbidden']], [$result['status'], $result['body']]);
	}//end testASessionBelowSubstantialIsRefusedBeforeAnythingIsRead()

	/**
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function unusableFees(): array {
		return [
			'no reference' => [['reference' => ' '] + self::FEE],
			'no amount' => [['amount' => ''] + self::FEE],
			'zero' => [['amount' => '0.00'] + self::FEE],
			'negative' => [['amount' => '-5'] + self::FEE],
			'three decimals' => [['amount' => '25.001'] + self::FEE],
			'comma' => [['amount' => '25,00'] + self::FEE],
			'currency' => [['currency' => 'euro'] + self::FEE],
		];
	}//end unusableFees()

	/**
	 * @dataProvider unusableFees
	 */
	public function testAnUnusableFeeIsRefusedBeforeAnythingIsRead(array $fee): void {
		$this->cases->expects(self::never())->method('ownCase');

		self::assertSame([400, ['error' => 'invalid']], array_values($this->service()->pay(holder: self::ANNA, fee: $fee)));
	}//end testAnUnusableFeeIsRefusedBeforeAnythingIsRead()
}//end class
