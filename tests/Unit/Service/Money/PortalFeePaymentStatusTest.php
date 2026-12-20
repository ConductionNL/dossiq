<?php

/**
 * Tests for PortalFeePayment::status(): the live payment state of the resident's own case.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\PortalFeeCases;
use OCA\Dossiq\Service\Money\PortalFeePayment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The fee state the portal's return page reads.
 *
 * @spec openspec/changes/archive/2026-11-29-portal-fee-pay-action/tasks.md#5-1
 */
final class PortalFeePaymentStatusTest extends TestCase {

	/**
	 * Finds the resident's own case.
	 *
	 * @var PortalFeeCases&MockObject
	 */
	private PortalFeeCases&MockObject $cases;

	/**
	 * Reads the state from shillinq.
	 *
	 * @var CasePaymentReader&MockObject
	 */
	private CasePaymentReader&MockObject $payments;

	/**
	 * The resident at substantial trust.
	 *
	 * @var array{subject: string, trust: string}
	 */
	private const ANNA = ['subject' => 'subject-ref-anna', 'trust' => 'substantial'];

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cases    = $this->createMock(originalClassName: PortalFeeCases::class);
		$this->payments = $this->createMock(originalClassName: CasePaymentReader::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return PortalFeePayment
	 */
	private function service(): PortalFeePayment {
		return new PortalFeePayment(
			cases: $this->cases,
			payments: $this->payments,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * The live read wins over the stored hourly projection.
	 *
	 * @return void
	 */
	public function testTheOwnCaseAnswersTheLiveStateFromShillinq(): void {
		$this->cases->expects(self::once())->method('ownCase')->with('subject-ref-anna', '2026-0042')
			->willReturn(['id' => 'case-uuid-1', 'identifier' => '2026-0042', 'paymentState' => 'outstanding']);
		$this->payments->expects(self::once())->method('stateOf')->with('case-uuid-1')
			->willReturn(['paymentState' => 'paid', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']);

		$result = $this->service()->status(holder: self::ANNA, reference: ' 2026-0042 ');

		self::assertSame(
			expected: [
				'status' => 200,
				'body' => ['reference' => '2026-0042', 'paymentState' => 'paid', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00'],
			],
			actual: $result
		);
	}//end testTheOwnCaseAnswersTheLiveStateFromShillinq()

	/**
	 * The answer names the case by its own identifier, not by how the resident typed the reference.
	 *
	 * @return void
	 */
	public function testTheAnswerCarriesTheCasesOwnIdentifier(): void {
		$this->cases->method('ownCase')->willReturn(['id' => 'case-uuid-1', 'identifier' => 'ZAAK-2026-0042']);
		$this->payments->method('stateOf')->willReturn(['paymentState' => 'paid', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']);

		$result = $this->service()->status(holder: self::ANNA, reference: '2026-0042');

		self::assertSame(expected: 'ZAAK-2026-0042', actual: $result['body']['reference']);
	}//end testTheAnswerCarriesTheCasesOwnIdentifier()

	/**
	 * A ledger that cannot be read stays stale, never "nothing owed".
	 *
	 * @return void
	 */
	public function testAnUnreadableLedgerIsAnsweredAsStaleNotAsNothingOwed(): void {
		$this->cases->method('ownCase')->willReturn(['id' => 'case-uuid-1', 'identifier' => '2026-0042']);
		$this->payments->method('stateOf')->willReturn(['paymentState' => 'stale', 'paymentStateCheckedAt' => '2026-11-29T17:00:00+00:00']);

		$result = $this->service()->status(holder: self::ANNA, reference: '2026-0042');

		self::assertSame(expected: [200, 'stale'], actual: [$result['status'], $result['body']['paymentState']]);
	}//end testAnUnreadableLedgerIsAnsweredAsStaleNotAsNothingOwed()

	/**
	 * Someone else's case is not found, and shillinq is not asked.
	 *
	 * @return void
	 */
	public function testSomeoneElsesCaseIsNotFoundAndNothingIsRead(): void {
		$this->cases->method('ownCase')->willReturn(null);
		$this->payments->expects(self::never())->method('stateOf');

		$result = $this->service()->status(holder: self::ANNA, reference: '2026-0042');

		self::assertSame(expected: ['status' => 404, 'body' => ['error' => 'not_found']], actual: $result);
	}//end testSomeoneElsesCaseIsNotFoundAndNothingIsRead()

	/**
	 * A session below substantial is refused before anything is read.
	 *
	 * @return void
	 */
	public function testASessionBelowSubstantialIsRefusedBeforeAnyRead(): void {
		$this->cases->expects(self::never())->method('ownCase');
		$this->payments->expects(self::never())->method('stateOf');

		$result = $this->service()->status(holder: ['subject' => 'subject-ref-anna', 'trust' => 'low'], reference: '2026-0042');

		self::assertSame(expected: 403, actual: $result['status']);
	}//end testASessionBelowSubstantialIsRefusedBeforeAnyRead()

	/**
	 * An empty or overlong reference is invalid.
	 *
	 * @return void
	 */
	public function testAMissingOrOverlongReferenceIsInvalid(): void {
		$this->cases->expects(self::never())->method('ownCase');

		self::assertSame(expected: 400, actual: $this->service()->status(holder: self::ANNA, reference: '  ')['status']);
		self::assertSame(expected: 400, actual: $this->service()->status(holder: self::ANNA, reference: str_repeat('x', 256))['status']);
	}//end testAMissingOrOverlongReferenceIsInvalid()

	/**
	 * A case read that fails answers 503.
	 *
	 * @return void
	 */
	public function testAFailingCaseReadIs503(): void {
		$this->cases->method('ownCase')->willThrowException(new RuntimeException('register down'));
		$this->payments->expects(self::never())->method('stateOf');

		$result = $this->service()->status(holder: self::ANNA, reference: '2026-0042');

		self::assertSame(expected: ['status' => 503, 'body' => ['error' => 'payment_unavailable']], actual: $result);
	}//end testAFailingCaseReadIs503()
}//end class
