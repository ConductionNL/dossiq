<?php

/**
 * Unit tests for raising an already-recorded decision through ContractDecisionDelegationService.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Decidiq\Event\DecisionRequestedEvent;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\DelegatedDecisionRequest;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * raiseRecordedDecision dispatches the caller's request unchanged and fails closed like the other raises.
 *
 * @covers \OCA\Dossiq\Service\ContractDecisionDelegationService
 * @uses \OCA\Dossiq\Service\DelegatedDecisionRequest
 */
class ContractDecisionDelegationServiceCoverageTest extends TestCase {

	/**
	 * A filled request for a recorded besluit.
	 *
	 * @return DelegatedDecisionRequest
	 */
	private function request(): DelegatedDecisionRequest {
		$request = new DelegatedDecisionRequest(decisionType: 'zgw-besluit', externalReference: 'case-7');
		$request->subject = ['subjectRegister' => 'reg', 'subjectSchema' => 'besluit', 'subjectId' => 'b-1', 'subjectLabel' => 'Besluit 1'];
		$request->actorId = 'alice';
		$request->payload = ['title' => 'Besluit 1', 'record' => ['decisionDate' => '2026-12-01']];

		return $request;
	}//end request()

	/**
	 * The service over a dispatcher that answers the event as given.
	 *
	 * @param bool        $handled    Whether decidiq handles it.
	 * @param string|null $decisionId The id it answers.
	 * @param array<int, DecisionRequestedEvent> $seen The events dispatched.
	 *
	 * @return ContractDecisionDelegationService
	 */
	private function service(bool $handled, ?string $decisionId, array &$seen): ContractDecisionDelegationService {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($handled, $decisionId, &$seen): void {
				$seen[] = $event;
				$event->setHandled($handled);
				$event->setDecisionId($decisionId);
			}
		);

		return new ContractDecisionDelegationService($dispatcher, $this->createMock(originalClassName: LoggerInterface::class));
	}//end service()

	/**
	 * The request is dispatched as the caller filled it, and decidiq's id is returned.
	 *
	 * @return void
	 */
	public function testARecordedDecisionIsDispatchedAsFilled(): void {
		$seen = [];

		$id = $this->service(handled: true, decisionId: 'd-42', seen: $seen)->raiseRecordedDecision($this->request());

		self::assertSame('d-42', $id);
		self::assertCount(1, $seen);
		$event = $seen[0];
		self::assertInstanceOf(DecisionRequestedEvent::class, $event);
		self::assertSame('procest', $event->getSourceApp());
		self::assertSame('b-1', $event->getSubjectId());
		self::assertSame('zgw-besluit', $event->getDecisionType());
		self::assertSame('alice', $event->getActorId());
		self::assertSame(['title' => 'Besluit 1', 'record' => ['decisionDate' => '2026-12-01']], $event->getPayload());
		self::assertSame('case-7', $event->getExternalReference());
	}//end testARecordedDecisionIsDispatchedAsFilled()

	/**
	 * An unhandled recorded decision fails closed.
	 *
	 * @return void
	 */
	public function testAnUnhandledRecordedDecisionFailsClosed(): void {
		$seen = [];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Decision service unavailable: decidesk did not handle the decision request. Decision cannot proceed.');
		$this->service(handled: false, decisionId: null, seen: $seen)->raiseRecordedDecision($this->request());
	}//end testAnUnhandledRecordedDecisionFailsClosed()
}//end class
