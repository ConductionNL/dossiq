<?php

/**
 * Dossiq TermExpiryActsListener test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\TermExpiryActsInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Listener\TermExpiryActsListener;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Service\Flow\Timer\EscalationNotice;
use OCA\OpenRegister\Service\Flow\Timer\TimerFiring;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The breach of a term's timer runs its declared expiry acts, unless the term ended.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Listener\TermExpiryActsListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\TimerFire::class)]
final class TermExpiryActsListenerTest extends TestCase {
	/**
	 * A breach runs the acts on the term as stored now.
	 *
	 * @return void
	 */
	public function testABreachRunsTheActs(): void {
		$stored = ['id' => 'ti-1', 'kind' => 'remedy', 'decision' => 'dec-1', 'status' => 'exceeded'];
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('getTermijnInstance')->with('ti-1')->willReturn($stored);
		$acts = $this->createMock(TermExpiryActsInterface::class);
		$acts->expects($this->once())->method('onBreach')->with($stored)->willReturn(['archiveDecision']);

		$this->listener(terms: $terms, acts: $acts)->handle(self::fire(rungKey: 'slaBreached:0'));
	}//end testABreachRunsTheActs()

	/**
	 * A reminder rung, a pause running out, another source, an ended or missing term run nothing.
	 *
	 * @return void
	 */
	public function testNothingElseRunsTheActs(): void {
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('getTermijnInstance')->willReturnOnConsecutiveCalls(['id' => 'ti-1', 'status' => 'completed'], null);
		$acts = $this->createMock(TermExpiryActsInterface::class);
		$acts->expects($this->never())->method('onBreach');
		$listener = $this->listener(terms: $terms, acts: $acts);

		$listener->handle(self::fire(rungKey: 'preBreach:7:calendarDays'));
		$listener->handle(self::fire(rungKey: 'slaBreached:0', metaKind: TermTimerServiceInterface::KIND_HERSTELTERMIJN));
		$listener->handle(self::fire(rungKey: 'slaBreached:0', source: 'dossiq-advice'));
		$listener->handle(new Event());
		$listener->handle(self::fire(rungKey: 'slaBreached:0'));
		$listener->handle(self::fire(rungKey: 'slaBreached:0'));
	}//end testNothingElseRunsTheActs()

	/**
	 * A failure is logged and does not escape.
	 *
	 * @return void
	 */
	public function testAFailureIsLogged(): void {
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('getTermijnInstance')->willThrowException(new RuntimeException('store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->listener(terms: $terms, acts: $this->createMock(TermExpiryActsInterface::class), logger: $logger)
			->handle(self::fire(rungKey: 'slaBreached:0'));
	}//end testAFailureIsLogged()

	/**
	 * The listener, writing as whoever runs it.
	 *
	 * @param TermServiceInterface    $terms  The term store.
	 * @param TermExpiryActsInterface $acts   The acts.
	 * @param LoggerInterface|null    $logger The logger.
	 *
	 * @return TermExpiryActsListener The listener.
	 */
	private function listener(TermServiceInterface $terms, TermExpiryActsInterface $acts, ?LoggerInterface $logger = null): TermExpiryActsListener {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAsWhenNobodyIsSignedIn')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new TermExpiryActsListener(
			terms: $terms,
			acts: $acts,
			serviceAccount: $account,
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end listener()

	/**
	 * A dossiq term timer fire.
	 *
	 * @param string $rungKey  The rung key.
	 * @param string $metaKind The term kind in the timer metadata.
	 * @param string $source   The timer source.
	 *
	 * @return FlowTimerFiredEvent The event.
	 */
	private static function fire(string $rungKey, string $metaKind = 'beslistermijn', string $source = TermTimerServiceInterface::METADATA_SOURCE): FlowTimerFiredEvent {
		$timer = new FlowTimer();
		$timer->setUuid('timer-1');
		$timer->setAppId('dossiq');
		$timer->setMetadata(['source' => $source, 'kind' => $metaKind, 'termijnInstanceId' => 'ti-1']);

		return new FlowTimerFiredEvent(
			timer: $timer,
			firing: new TimerFiring(kind: FlowTimerFiredEvent::KIND_RUNG, transition: 'escalation:' . $rungKey, rungKey: $rungKey),
			notice: new EscalationNotice(recipients: [], priority: 'medium'),
		);
	}//end fire()
}//end class
