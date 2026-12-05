<?php

/**
 * Unit tests for sending a beschikking.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDelivery;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDispatch;
use OCA\Dossiq\Service\DecisionDocument\DecisionObjectionTerm;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending;
use OCA\Dossiq\Service\DecisionDocument\ObjectionTermScheduler;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\StateMachineService;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins the order of a send: the status check, the transport, then the save, the term and the clock.
 *
 * @covers \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending
 * @covers \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDispatch
 * @covers \OCA\Dossiq\Service\DecisionDocument\DecisionObjectionTerm
 *
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRecorder
 * @uses \OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSendRun
 * @uses \OCA\Dossiq\Exception\RefusedException
 */
class DecisionDocumentSendingTest extends TestCase {

	/**
	 * The state-machine guard.
	 *
	 * @var StateMachineService&MockObject
	 */
	private StateMachineService&MockObject $stateMachine;

	/**
	 * Beschikking persistence.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository&MockObject $repository;

	/**
	 * The transport.
	 *
	 * @var DecisionDocumentDelivery&MockObject
	 */
	private DecisionDocumentDelivery&MockObject $delivery;

	/**
	 * The objection term scheduler.
	 *
	 * @var ObjectionTermScheduler&MockObject
	 */
	private ObjectionTermScheduler&MockObject $scheduler;

	/**
	 * The case's remedy and clock.
	 *
	 * @var CaseRemedy&MockObject
	 */
	private CaseRemedy&MockObject $remedy;

	/**
	 * The case timeline.
	 *
	 * @var CaseTimeline&MockObject
	 */
	private CaseTimeline&MockObject $timeline;

	/**
	 * Build the collaborators around a signed beschikking on case-9.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(originalClassName: StateMachineService::class);
		$this->repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$this->delivery = $this->createMock(originalClassName: DecisionDocumentDelivery::class);
		$this->scheduler = $this->createMock(originalClassName: ObjectionTermScheduler::class);
		$this->remedy = $this->createMock(originalClassName: CaseRemedy::class);
		$this->timeline = $this->createMock(originalClassName: CaseTimeline::class);
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'signed', 'caseId' => 'case-9']);
	}//end setUp()

	/**
	 * The send under test, over the real dispatch and objection term.
	 *
	 * @return DecisionDocumentSending
	 */
	private function sending(): DecisionDocumentSending {
		return new DecisionDocumentSending(
			stateMachine: $this->stateMachine,
			repository: $this->repository,
			dispatch: new DecisionDocumentDispatch(delivery: $this->delivery, timeline: $this->timeline),
			objectionTerm: new DecisionObjectionTerm(bezwaarScheduler: $this->scheduler, remedy: $this->remedy),
		);
	}//end sending()

	/**
	 * A status that may not be sent is refused before any transport or term is asked.
	 *
	 * @return void
	 */
	public function testAStatusThatMayNotBeSentIsRefusedBeforeAnyTransport(): void {
		$this->stateMachine->method('validateTransition')->willReturn(false);
		$this->delivery->expects($this->never())->method('deliver');
		$this->remedy->expects($this->never())->method('termDaysFor');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'invalid_transition');
		$this->sending()->send(decisionId: 'b-1', actor: 'anna');
	}//end testAStatusThatMayNotBeSentIsRefusedBeforeAnyTransport()

	/**
	 * A beschikking no transport took is not saved, starts no clock, and gets an internal line.
	 *
	 * @return void
	 */
	public function testABeschikkingNoTransportTookIsNotSavedAndStartsNoClock(): void {
		$this->stateMachine->method('validateTransition')->willReturn(true);
		$this->delivery->method('deliver')->willReturn(['status' => 'not-sent', 'reason' => 'no address']);
		$this->repository->expects($this->never())->method('save');
		$this->scheduler->expects($this->never())->method('createBezwaarTrigger');
		$this->remedy->expects($this->never())->method('bindTerm');
		$this->stateMachine->expects($this->never())->method('logTransition');
		$this->timeline->expects($this->once())->method('record')
			->with('case-9', $this->anything(), 'Beschikking niet verzonden', $this->anything(), CaseTimeline::INTERNAL);

		$this->expectException(exception: RefusedException::class);
		$this->sending()->send(decisionId: 'b-1', actor: 'anna');
	}//end testABeschikkingNoTransportTookIsNotSavedAndStartsNoClock()

	/**
	 * A sent beschikking is stored with the transport's answer and its term, then starts the clock.
	 *
	 * @return void
	 */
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
			->with('b-1', 'signed', 'sent', $this->callback(callback: static fn (array $meta): bool => $meta['actor'] === 'anna'));
		$this->timeline->expects($this->once())->method('record');

		$saved = $this->sending()->send(decisionId: 'b-1', actor: 'anna');

		$this->assertSame(expected: 'sent', actual: $saved['currentStatus']);
		$this->assertSame(
			expected: ['notificationChannel' => 'email', 'messageId' => 'm-1', 'sentAt' => '2026-11-29T09:00:00+00:00'],
			actual: $saved['dispatch']
		);
		$this->assertSame(expected: '2027-01-10', actual: $saved['objectionTermEndDate']);
		$this->assertSame(expected: '2027-01-03', actual: $saved['reminderDate']);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}$/', string: $saved['announcementDate']);
	}//end testASentBeschikkingIsStoredWithItsTermAndStartsTheClock()
}//end class
