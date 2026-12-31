<?php

/**
 * Remaining Decision Delegation Unit Tests
 *
 * Covers the dossiq decision-delegation plumbing after the switch to the
 * decidesk IEventDispatcher contract: the shared raiseDecision core fails CLOSED
 * when the dispatched DecisionRequestedEvent is not handled (REQ-PDCD-002), and
 * the thin per-flow siblings (BezwaarDecisionDelegationService,
 * AdviceDelegationService) dispatch a Decision of the right decisionType and
 * return the decidesk decisionId when it is handled (REQ-PDCD-001).
 *
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @copyright 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

// The CURRENT namespace. The decision app renamed OCA\Decidesk -> OCA\Decidiq
// with no alias, and the production resolver now prefers the current spelling —
// so a test importing the OLD class asserts against an object the code no longer
// builds. CrossAppEventNamesTest guards the ordering these follow.
use OCA\Decidiq\Event\DecisionRequestedEvent;
use OCA\Dossiq\Service\Advice\AdviceRowTask;
use OCA\Dossiq\Service\AdviceDelegationService;
use OCA\Dossiq\Service\BezwaarDecisionDelegationService;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\ContractDecisionDelegationService::class)]
#[CoversClass(\OCA\Dossiq\Service\BezwaarDecisionDelegationService::class)]
#[CoversClass(\OCA\Dossiq\Service\AdviceDelegationService::class)]
#[UsesClass(\OCA\Dossiq\Service\DelegatedDecisionRequest::class)]
class RemainingDecisionDelegationTest extends TestCase {
	/**
	 * raiseDecision fails CLOSED when the dispatched event is not handled.
	 *
	 * @return void
	 */
	public function testRaiseDecisionFailsClosedWhenEventUnhandled(): void {
		// Dispatcher that does NOT handle the event (decidesk listener absent).
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped');

		$core = new ContractDecisionDelegationService(
			$dispatcher,
			$this->createMock(LoggerInterface::class),
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable');

		$core->raiseDecision(
			decisionType: ContractDecisionDelegationService::DECISION_TYPE_ADVICE,
			externalReference: 'case-1',
			subject: ['subjectSchema' => 'adviceRequestRecord', 'subjectId' => 'a-1'],
		);
	}//end testRaiseDecisionFailsClosedWhenEventUnhandled()

	/**
	 * raiseDecision returns the decidesk decisionId when the event is handled.
	 *
	 * @return void
	 */
	public function testRaiseDecisionReturnsRefWhenHandled(): void {
		$core = $this->coreThatHandlesWith(
			'decision-uuid-123',
			function (DecisionRequestedEvent $event): void {
				// The decisionType + sourceApp provenance must be carried.
				$this->assertSame('advice', $event->getDecisionType());
				// FROZEN: the sourceApp this app announces to decidesk stays
				// `procest` (ContractDecisionDelegationService). decidesk still
				// ships <id>decidesk</id> and filters on the emitted value, and
				// in-flight/persisted events already carry it.
				$this->assertSame('procest', $event->getSourceApp());
			}
		);

		$ref = $core->raiseDecision(
			decisionType: ContractDecisionDelegationService::DECISION_TYPE_ADVICE,
			externalReference: 'case-1',
			subject: ['subjectSchema' => 'adviceRequestRecord', 'subjectId' => 'a-1'],
		);

		$this->assertSame('decision-uuid-123', $ref);
	}//end testRaiseDecisionReturnsRefWhenHandled()

	/**
	 * The bezwaar sibling dispatches a bezwaar-decision Decision and returns the ref.
	 *
	 * @return void
	 */
	public function testBezwaarSiblingRaisesBezwaarDecision(): void {
		$core = $this->coreThatHandlesWith(
			'bd-1',
			function (DecisionRequestedEvent $event): void {
				$this->assertSame('bezwaar-decision', $event->getDecisionType());
				$this->assertSame('objectionDecision', $event->getSubjectSchema());
			}
		);

		$sibling = new BezwaarDecisionDelegationService($core);

		$ref = $sibling->raiseBezwaarDecision(
			'bezwaar-1',
			[
				'subjectId' => 'dec-1',
				'dispositionType' => 'dismissed',
				'reasoning' => 'r',
				'legalBasis' => 'Awb 7:11',
			]
		);

		$this->assertSame('bd-1', $ref);
	}//end testBezwaarSiblingRaisesBezwaarDecision()

	/**
	 * The advice sibling dispatches the same DecisionRequestedEvent as the
	 * bezwaar sibling, typed `advice`, with the advice context in its payload,
	 * and returns the decidesk decisionId. No IntegrationService leaf is read:
	 * the only collaborator the core has is the event dispatcher.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-001-contract-decisions-are-raised-as-decidesk-decisions-via-events
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-001-remaining-decisionadvice-flows-are-raised-as-decidesk-decisions
	 */
	public function testAdviceSiblingRaisesAdviceDecisionWithItsContext(): void {
		$core = $this->coreThatHandlesWith(
			decisionId: 'ad-1',
			assert: function (DecisionRequestedEvent $event): void {
				$this->assertSame(expected: 'advice', actual: $event->getDecisionType());
				$this->assertSame(expected: 'consultation', actual: $event->getSubjectSchema());
				$this->assertSame(expected: 'co-1', actual: $event->getSubjectId());
				$this->assertSame(expected: 'case-7', actual: $event->getExternalReference());
				$this->assertSame(
					expected: ['question' => 'Is het brandveilig?', 'adviceType' => 'brandweer', 'advisor' => 'vr'],
					actual: $event->getPayload()['context']
				);
			}
		);

		$ref = (new AdviceDelegationService(core: $core))->raiseAdviceDecision(
			subjectSchema: 'consultation',
			subjectId: 'co-1',
			payload: [
				'externalReference' => 'case-7',
				'question' => 'Is het brandveilig?',
				'adviceType' => 'brandweer',
				'advisor' => 'vr',
			]
		);

		$this->assertSame(expected: 'ad-1', actual: $ref);
	}//end testAdviceSiblingRaisesAdviceDecisionWithItsContext()

	/**
	 * The advice sibling fails CLOSED when the event is not handled.
	 *
	 * @return void
	 */
	public function testAdviceSiblingFailsClosed(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped');

		$core = new ContractDecisionDelegationService(
			$dispatcher,
			$this->createMock(LoggerInterface::class),
		);
		$sibling = new AdviceDelegationService($core);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable');

		$sibling->raiseAdviceDecision('adviceRequestRecord', 'a-1', ['externalReference' => 'case-1']);
	}//end testAdviceSiblingFailsClosed()

	/**
	 * An advice on a task raises its Decision with the task as the subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-001-remaining-decisionadvice-flows-are-raised-as-decidesk-decisions
	 */
	public function testAdviceOnATaskNamesTheTaskAsSubject(): void {
		$core = $this->coreThatHandlesWith(
			decisionId: 'ad-2',
			assert: function (DecisionRequestedEvent $event): void {
				$this->assertSame(expected: 'advice', actual: $event->getDecisionType());
				$this->assertSame(expected: 'task', actual: $event->getSubjectSchema());
				$this->assertSame(expected: 'task-4', actual: $event->getSubjectId());
				$this->assertSame(expected: 'case-7', actual: $event->getExternalReference());
			}
		);

		$ref = (new AdviceDelegationService(core: $core))->raiseTaskAdviceDecision(
			taskId: 'task-4',
			payload: ['externalReference' => 'case-7', 'question' => 'Is het brandveilig?']
		);

		$this->assertSame(expected: 'ad-2', actual: $ref);
	}//end testAdviceOnATaskNamesTheTaskAsSubject()

	/**
	 * An advice on a task fails CLOSED when decidesk does not handle the event: nothing is returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-002-delegation-fails-closed-when-decidesk-is-unavailable
	 */
	public function testAdviceOnATaskFailsClosed(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped');
		$sibling = new AdviceDelegationService(
			new ContractDecisionDelegationService($dispatcher, $this->createMock(LoggerInterface::class))
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable');

		$sibling->raiseTaskAdviceDecision('task-4', ['externalReference' => 'case-1']);
	}//end testAdviceOnATaskFailsClosed()

	/**
	 * A row moved onto an advice task raises its Decision on the task; a row without one stays its own subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/remaining-decision-delegation/spec.md#requirement-req-pdrd-001-remaining-decisionadvice-flows-are-raised-as-decidesk-decisions
	 */
	public function testARowMovedOntoATaskIsRaisedOnTheTask(): void {
		// AdviceRowTask&MockObject $rowTasks
		$rowTasks = $this->createMock(AdviceRowTask::class);
		$rowTasks->method('idOf')->willReturnCallback(
			static fn (string $slug, string $rowId): string => ($rowId === 'aa-1' ? 'task-aa-1' : '')
		);

		$onTask = $this->coreThatHandlesWith(
			decisionId: 'ad-3',
			assert: function (DecisionRequestedEvent $event): void {
				$this->assertSame(expected: 'task', actual: $event->getSubjectSchema());
				$this->assertSame(expected: 'task-aa-1', actual: $event->getSubjectId());
			}
		);
		$this->assertSame(
			expected: 'ad-3',
			actual: (new AdviceDelegationService(core: $onTask, rowTasks: $rowTasks))->raiseAdviceDecision('adviesAanvraag', 'aa-1', ['externalReference' => 'c'])
		);

		$onRow = $this->coreThatHandlesWith(
			decisionId: 'ad-4',
			assert: function (DecisionRequestedEvent $event): void {
				$this->assertSame(expected: 'adviesAanvraag', actual: $event->getSubjectSchema());
				$this->assertSame(expected: 'aa-2', actual: $event->getSubjectId());
			}
		);
		$this->assertSame(
			expected: 'ad-4',
			actual: (new AdviceDelegationService(core: $onRow, rowTasks: $rowTasks))->raiseAdviceDecision('adviesAanvraag', 'aa-2', ['externalReference' => 'c'])
		);
	}//end testARowMovedOntoATaskIsRaisedOnTheTask()

	/**
	 * Build a delegation core whose dispatcher simulates the decidesk listener
	 * marking the event handled and writing the given decisionId.
	 *
	 * @param string $decisionId The decisionId the simulated listener writes.
	 * @param callable|null $assert Optional assertion callback on the dispatched event.
	 *
	 * @return ContractDecisionDelegationService
	 */
	private function coreThatHandlesWith(string $decisionId, ?callable $assert = null): ContractDecisionDelegationService {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(
				function (Event $event) use ($decisionId, $assert): void {
					$this->assertInstanceOf(DecisionRequestedEvent::class, $event);
					if ($assert !== null) {
						$assert($event);
					}

					// Simulate the decidesk in-process listener writing the result.
					$event->setHandled(true);
					$event->setDecisionId($decisionId);
				}
			);

		return new ContractDecisionDelegationService(
			$dispatcher,
			$this->createMock(LoggerInterface::class),
		);
	}//end coreThatHandlesWith()
}//end class
