<?php

/**
 * Unit tests for BeschikkingSending: a status that may not be sent is refused
 * before any transport is asked, a beschikking no transport took is neither
 * saved nor given a term, and a sent one is stored with the transport's answer
 * and its term, starts the objection clock and logs the transition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Beschikking\BeschikkingDelivery;
use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCA\Dossiq\Service\Beschikking\BeschikkingSending;
use OCA\Dossiq\Service\Beschikking\BezwaarTermijnScheduler;
use OCA\Dossiq\Service\Beschikking\CaseRemedy;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\StateMachineService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Beschikking\BeschikkingSending
 *
 * @uses \OCA\Dossiq\Service\Beschikking\BeschikkingSendRecorder
 * @uses \OCA\Dossiq\Service\Beschikking\BeschikkingSendRun
 * @uses \OCA\Dossiq\Exception\RefusedException
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class BeschikkingSendingTest extends TestCase {

	private StateMachineService&MockObject $stateMachine;

	private BeschikkingRepository&MockObject $repository;

	private BeschikkingDelivery&MockObject $delivery;

	private BezwaarTermijnScheduler&MockObject $scheduler;

	private CaseRemedy&MockObject $remedy;

	private CaseTimeline&MockObject $timeline;

	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(StateMachineService::class);
		$this->repository = $this->createMock(BeschikkingRepository::class);
		$this->delivery = $this->createMock(BeschikkingDelivery::class);
		$this->scheduler = $this->createMock(BezwaarTermijnScheduler::class);
		$this->remedy = $this->createMock(CaseRemedy::class);
		$this->timeline = $this->createMock(CaseTimeline::class);
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'signed', 'caseId' => 'case-9']);
	}//end setUp()

	private function sending(): BeschikkingSending {
		return new BeschikkingSending(
			$this->stateMachine,
			$this->repository,
			$this->delivery,
			$this->scheduler,
			$this->remedy,
			$this->timeline,
		);
	}//end sending()

	public function testAStatusThatMayNotBeSentIsRefusedBeforeAnyTransport(): void {
		$this->stateMachine->method('validateTransition')->willReturn(false);
		$this->delivery->expects($this->never())->method('deliver');
		$this->remedy->expects($this->never())->method('termDaysFor');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');
		$this->sending()->send(decisionId: 'b-1', actor: 'anna');
	}//end testAStatusThatMayNotBeSentIsRefusedBeforeAnyTransport()

	public function testABeschikkingNoTransportTookIsNotSavedAndStartsNoClock(): void {
		$this->stateMachine->method('validateTransition')->willReturn(true);
		$this->delivery->method('deliver')->willReturn(['status' => 'not-sent', 'reason' => 'no address']);
		$this->repository->expects($this->never())->method('save');
		$this->scheduler->expects($this->never())->method('createBezwaarTrigger');
		$this->remedy->expects($this->never())->method('bindTerm');
		$this->stateMachine->expects($this->never())->method('logTransition');
		$this->timeline->expects($this->once())->method('record')
			->with('case-9', $this->anything(), 'Beschikking niet verzonden', $this->anything(), CaseTimeline::INTERNAL);

		$this->expectException(RefusedException::class);
		$this->sending()->send(decisionId: 'b-1', actor: 'anna');
	}//end testABeschikkingNoTransportTookIsNotSavedAndStartsNoClock()

	public function testASentBeschikkingIsStoredWithItsTermAndStartsTheClock(): void {
		$this->stateMachine->method('validateTransition')->with('signed', 'sent')->willReturn(true);
		$this->remedy->method('termDaysFor')->with('case-9')->willReturn(42);
		$this->delivery->method('deliver')->willReturn(
			['status' => RequesterNoticeSender::STATUS_SENT, 'channel' => 'email', 'messageId' => 'm-1', 'sentAt' => '2026-11-29T09:00:00+00:00']
		);
		$this->scheduler->expects($this->once())->method('computeTermijn')
			->with($this->anything(), [], 42)
			->willReturn(['endDate' => '2027-01-10', 'herinnering' => '2027-01-03']);
		$this->scheduler->expects($this->once())->method('createBezwaarTrigger')
			->with('b-1', $this->anything(), '2027-01-10', '2027-01-03');
		$this->remedy->expects($this->once())->method('bindTerm');
		$this->remedy->expects($this->once())->method('recordSent');
		$this->repository->method('save')->willReturnArgument(0);
		$this->stateMachine->expects($this->once())->method('logTransition')
			->with('b-1', 'signed', 'sent', $this->callback(static fn (array $meta): bool => $meta['actor'] === 'anna'));

		$saved = $this->sending()->send(decisionId: 'b-1', actor: 'anna');

		$this->assertSame('sent', $saved['currentStatus']);
		$this->assertSame(['notificationChannel' => 'email', 'messageId' => 'm-1', 'sentAt' => '2026-11-29T09:00:00+00:00'], $saved['dispatch']);
		$this->assertSame('2027-01-10', $saved['objectionTermEndDate']);
		$this->assertSame('2027-01-03', $saved['reminderDate']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $saved['announcementDate']);
	}//end testASentBeschikkingIsStoredWithItsTermAndStartsTheClock()
}//end class
