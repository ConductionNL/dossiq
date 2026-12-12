<?php

/**
 * Dossiq AdviceBottleneckTimerFiredListenerTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\AdviceBottleneckTimerFiredListener;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Service\Flow\Timer\EscalationNotice;
use OCA\OpenRegister\Service\Flow\Timer\TimerFiring;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The daily bottleneck timer's breach runs the signal and arms tomorrow's run.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
#[CoversClass(AdviceBottleneckTimerFiredListener::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Listener\Support\TimerFire::class)]
class AdviceBottleneckTimerFiredListenerTest extends TestCase {

	/**
	 * The signal the listener drives.
	 *
	 * @var AdviceBottleneckSignal&MockObject
	 */
	private AdviceBottleneckSignal&MockObject $signal;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->signal = $this->createMock(AdviceBottleneckSignal::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The breach runs the signal as the service account and arms the next run.
	 *
	 * @return void
	 */
	public function testTheBreachRunsTheSignalAndArmsTomorrow(): void {
		$this->signal->expects($this->once())->method('run')->willReturn(2);
		$this->signal->expects($this->once())->method('arm');
		$this->logger->expects($this->never())->method('error');

		$this->listener()->handle(event: $this->fire(rungKey: 'slaBreached:0'));
	}//end testTheBreachRunsTheSignalAndArmsTomorrow()

	/**
	 * A failed run is logged and tomorrow's run is armed all the same.
	 *
	 * @return void
	 */
	public function testAFailedRunIsLoggedAndTomorrowStillArmed(): void {
		$this->signal->method('run')->willThrowException(new RuntimeException('no rows'));
		$this->signal->expects($this->once())->method('arm');
		$this->logger->expects($this->once())->method('error')
			->with('Dossiq advice: bottleneck timer fire handling failed', ['error' => 'no rows']);

		$this->listener()->handle(event: $this->fire(rungKey: 'slaBreached:0'));
	}//end testAFailedRunIsLoggedAndTomorrowStillArmed()

	/**
	 * A pre-breach rung, another source's timer and a foreign event are left alone.
	 *
	 * @return void
	 */
	public function testOtherFiresAreIgnored(): void {
		$this->signal->expects($this->never())->method('run');
		$this->signal->expects($this->never())->method('arm');

		$listener = $this->listener();
		$listener->handle(event: $this->fire(rungKey: 'preBreach:1:calendarDays'));
		$listener->handle(event: $this->fire(rungKey: 'slaBreached:0', source: 'dossiq-advice'));
		$listener->handle(event: new Event());
	}//end testOtherFiresAreIgnored()

	/**
	 * The listener under test, its service account running the operation directly.
	 *
	 * @return AdviceBottleneckTimerFiredListener
	 */
	private function listener(): AdviceBottleneckTimerFiredListener {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('runAsWhenNobodyIsSignedIn')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new AdviceBottleneckTimerFiredListener(signal: $this->signal, serviceAccount: $account, logger: $this->logger);
	}//end listener()

	/**
	 * One fire of the bottleneck timer.
	 *
	 * @param string $rungKey The rung key.
	 * @param string $source  The metadata source.
	 *
	 * @return FlowTimerFiredEvent
	 */
	private function fire(string $rungKey, string $source=AdviceBottleneckSignal::METADATA_SOURCE): FlowTimerFiredEvent {
		$timer = new FlowTimer();
		$timer->setUuid('timer-1');
		$timer->setAppId('dossiq');
		$timer->setMetadata(['source' => $source]);

		return new FlowTimerFiredEvent(
			timer: $timer,
			firing: new TimerFiring(kind: FlowTimerFiredEvent::KIND_RUNG, transition: 'escalation:'.$rungKey, rungKey: $rungKey),
			notice: new EscalationNotice(priority: 'normal'),
		);
	}//end fire()
}//end class
