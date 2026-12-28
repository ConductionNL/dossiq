<?php

/**
 * Unit tests for MandateDecisionUseListener: an approved mandate-decision task
 * records its use in decidiq, attributed to whoever completed it, once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\MandateDecisionUseListener;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
 */
#[CoversClass(\OCA\Dossiq\Listener\MandateDecisionUseListener::class)]
class MandateDecisionUseListenerTest extends TestCase {

	private DecidiqMandates&MockObject $mandates;

	private MandateDecisionUseListener $listener;

	protected function setUp(): void {
		$this->mandates = $this->createMock(DecidiqMandates::class);
		$this->listener = new MandateDecisionUseListener($this->mandates, $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * A terminal event for a task as CaseMandates::escalate() opened it.
	 *
	 * @param string               $state     The terminal state.
	 * @param string|null          $outcome   The outcome.
	 * @param array<string, mixed> $metadata  The task metadata.
	 * @param bool                 $committed Whether the write committed.
	 *
	 * @return TaskTerminalEvent
	 */
	private function event(string $state, ?string $outcome, array $metadata, bool $committed=true): TaskTerminalEvent {
		$task = new class($state, $outcome, $metadata) {
			public function __construct(private string $state, private ?string $outcome, private array $metadata) {
			}

			public function getState(): string {
				return $this->state;
			}

			public function getOutcome(): ?string {
				return $this->outcome;
			}

			public function getMetadata(): array {
				return $this->metadata;
			}

			public function getCompletedBy(): string {
				return 'carol';
			}

			public function getObjectUuid(): string {
				return 'case-1';
			}
		};

		$event = $this->createMock(TaskTerminalEvent::class);
		$event->method('getTask')->willReturn($task);
		$event->method('isCommitted')->willReturn($committed);

		return $event;
	}//end event()

	/**
	 * The mandate metadata escalate() writes.
	 *
	 * @return array<string, mixed>
	 */
	private function mandate(): array {
		return ['dossiq' => ['mandate' => ['act' => 'M.3.1.3', 'decisionType' => 'vergunning', 'amountCents' => 25000000]]];
	}//end mandate()

	/**
	 * Scenario: a holder approves and the use is recorded, attributed to the approver.
	 *
	 * @return void
	 */
	public function testAnApprovedMandateDecisionRecordsTheUse(): void {
		$this->mandates->expects($this->once())->method('recordUse')
			->with(actor: 'carol', act: 'M.3.1.3', caseId: 'case-1', amountCents: 25000000)
			->willReturn(true);

		$this->listener->handle(event: $this->event(state: 'completed', outcome: 'approved', metadata: $this->mandate()));
	}//end testAnApprovedMandateDecisionRecordsTheUse()

	/**
	 * A rejection, an uncommitted write, a non-mandate task and another event record nothing.
	 *
	 * @return void
	 */
	public function testNothingElseRecordsAUse(): void {
		$this->mandates->expects($this->never())->method('recordUse');

		$this->listener->handle(event: $this->event(state: 'completed', outcome: 'rejected', metadata: $this->mandate()));
		$this->listener->handle(event: $this->event(state: 'cancelled', outcome: 'approved', metadata: $this->mandate()));
		$this->listener->handle(event: $this->event(state: 'completed', outcome: 'approved', metadata: $this->mandate(), committed: false));
		$this->listener->handle(event: $this->event(state: 'completed', outcome: 'approved', metadata: ['dossiq' => []]));
		$this->listener->handle(event: new Event());
	}//end testNothingElseRecordsAUse()

	/**
	 * A use decidiq does not record is logged, and a decision without an amount records null cents.
	 *
	 * @return void
	 */
	public function testAnUnrecordedUseWithoutAnAmountIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Dossiq: decidiq did not record a mandate use');
		$this->mandates->expects($this->once())->method('recordUse')
			->with(actor: 'carol', act: 'M.3.1.3', caseId: 'case-1', amountCents: null)
			->willReturn(false);

		$listener = new MandateDecisionUseListener($this->mandates, $logger);
		$listener->handle(event: $this->event(state: 'completed', outcome: 'approved', metadata: ['dossiq' => ['mandate' => ['act' => 'M.3.1.3']]]));
	}//end testAnUnrecordedUseWithoutAnAmountIsLogged()

	/**
	 * A task that cannot say who completed it records no use.
	 *
	 * @return void
	 */
	public function testATaskWithoutACompleterRecordsNothing(): void {
		$task = new class {
			public function getState(): string {
				return 'completed';
			}

			public function getOutcome(): string {
				return 'approved';
			}

			public function getMetadata(): array {
				return ['dossiq' => ['mandate' => ['act' => 'M.3.1.3']]];
			}
		};
		$event = $this->createMock(TaskTerminalEvent::class);
		$event->method('getTask')->willReturn($task);
		$event->method('isCommitted')->willReturn(true);
		$this->mandates->expects($this->never())->method('recordUse');

		$this->listener->handle(event: $event);
	}//end testATaskWithoutACompleterRecordsNothing()
}//end class
