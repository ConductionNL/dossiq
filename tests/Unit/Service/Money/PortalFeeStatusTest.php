<?php

/**
 * Tests for PortalFeeStatus: the live payment state of the resident's own case.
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

use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\PortalFeeCases;
use OCA\Dossiq\Service\Money\PortalFeeStatus;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class PortalFeeStatusTest extends TestCase {
	private PortalFeeCases&MockObject $cases;

	private CasePaymentReader&MockObject $payments;

	private const ANNA = ['subject' => 'subject-ref-anna', 'trust' => 'substantial'];

	protected function setUp(): void {
		$this->cases    = $this->createMock(PortalFeeCases::class);
		$this->payments = $this->createMock(CasePaymentReader::class);
	}//end setUp()

	private function service(): PortalFeeStatus {
		return new PortalFeeStatus(cases: $this->cases, payments: $this->payments, logger: $this->createMock(LoggerInterface::class));
	}//end service()

	public function testTheOwnCaseAnswersTheLiveStateFromShillinq(): void {
		$this->cases->expects(self::once())->method('ownCase')->with('subject-ref-anna', '2026-0042')
			->willReturn(['id' => 'case-uuid-1', 'identifier' => '2026-0042', 'paymentState' => 'outstanding']);
		$this->payments->expects(self::once())->method('stateOf')->with('case-uuid-1')
			->willReturn(['paymentState' => 'paid', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']);

		$result = $this->service()->status(holder: self::ANNA, reference: ' 2026-0042 ');

		// The live read wins over the stored hourly projection ('outstanding').
		self::assertSame(
			['status' => 200, 'body' => ['reference' => '2026-0042', 'paymentState' => 'paid', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']],
			$result
		);
	}//end testTheOwnCaseAnswersTheLiveStateFromShillinq()

	public function testAnUnreadableLedgerIsAnsweredAsStaleNotAsNothingOwed(): void {
		$this->cases->method('ownCase')->willReturn(['id' => 'case-uuid-1', 'identifier' => '2026-0042']);
		$this->payments->method('stateOf')->willReturn(['paymentState' => 'stale', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']);

		$result = $this->service()->status(holder: self::ANNA, reference: '2026-0042');

		self::assertSame([200, 'stale'], [$result['status'], $result['body']['paymentState']]);
	}//end testAnUnreadableLedgerIsAnsweredAsStaleNotAsNothingOwed()

	public function testSomeoneElsesCaseIsNotFoundAndNothingIsRead(): void {
		$this->cases->method('ownCase')->willReturn(null);
		$this->payments->expects(self::never())->method('stateOf');

		self::assertSame(['status' => 404, 'body' => ['error' => 'not_found']], $this->service()->status(holder: self::ANNA, reference: '2026-0042'));
	}//end testSomeoneElsesCaseIsNotFoundAndNothingIsRead()

	public function testASessionBelowSubstantialIsRefusedBeforeAnyRead(): void {
		$this->cases->expects(self::never())->method('ownCase');
		$this->payments->expects(self::never())->method('stateOf');

		$result = $this->service()->status(holder: ['subject' => 'subject-ref-anna', 'trust' => 'low'], reference: '2026-0042');

		self::assertSame(403, $result['status']);
	}//end testASessionBelowSubstantialIsRefusedBeforeAnyRead()

	public function testAMissingOrOverlongReferenceIsInvalid(): void {
		$this->cases->expects(self::never())->method('ownCase');

		self::assertSame(400, $this->service()->status(holder: self::ANNA, reference: '  ')['status']);
		self::assertSame(400, $this->service()->status(holder: self::ANNA, reference: str_repeat('x', 256))['status']);
	}//end testAMissingOrOverlongReferenceIsInvalid()

	public function testAFailingCaseReadIs503(): void {
		$this->cases->method('ownCase')->willThrowException(new RuntimeException('register down'));
		$this->payments->expects(self::never())->method('stateOf');

		self::assertSame(['status' => 503, 'body' => ['error' => 'payment_unavailable']], $this->service()->status(holder: self::ANNA, reference: '2026-0042'));
	}//end testAFailingCaseReadIs503()
}//end class
