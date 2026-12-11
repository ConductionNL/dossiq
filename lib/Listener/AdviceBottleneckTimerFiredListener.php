<?php

/**
 * Dossiq advice bottleneck timer fired-listener.
 *
 * Consumes OpenRegister's `FlowTimerFiredEvent` for the daily timer
 * {@see AdviceBottleneckSignal} arms: on the breach it runs the bottleneck
 * signal as the background service account, which tells the coordinators,
 * and arms the next day's timer (dossiq#5293).
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Listener\Support\TimerFire;
use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Turns the daily bottleneck timer's breach into the coordinators' signal.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
class AdviceBottleneckTimerFiredListener implements IEventListener {

	/**
	 * Build the listener.
	 *
	 * @param AdviceBottleneckSignal   $signal         Tells the coordinators and arms the next run.
	 * @param BackgroundServiceAccount $serviceAccount The identity a cron-driven fire reads as.
	 * @param LoggerInterface          $logger         Logs a failed fire.
	 */
	public function __construct(
		private readonly AdviceBottleneckSignal $signal,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle one fire.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof FlowTimerFiredEvent) === false) {
			return;
		}

		$fire = new TimerFire();
		if ($fire->metadataFrom(event: $event, source: AdviceBottleneckSignal::METADATA_SOURCE) === null || $fire->isBreach(event: $event) === false) {
			return;
		}

		$failure = $fire->runAsAccount(account: $this->serviceAccount, operation: fn (): int => $this->signal->run());
		if ($failure !== null) {
			$this->logger->error('Dossiq advice: bottleneck timer fire handling failed', ['error' => $failure->getMessage()]);
		}

		// Tomorrow's run is armed whether or not today's could be read.
		$this->signal->arm();
	}//end handle()
}//end class
