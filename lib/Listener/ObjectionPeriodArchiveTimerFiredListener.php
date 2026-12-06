<?php

/**
 * Dossiq bezwaartermijn timer fired-listener.
 *
 * Consumes OpenRegister's `FlowTimerFiredEvent` for the timers
 * {@see ObjectionPeriodArchiveTimer} arms. On the breach rung it reads the trigger
 * FRESH (an objection may have come in after the timer was armed) and hands
 * it to {@see ObjectionPeriodArchiveTrigger}, which archives the beschikking or, with
 * an objection, only switches the trigger off. The fire comes from the
 * engine's cron worker with nobody signed in, so it writes as the background
 * service account, as BezwaarTermijnJob did.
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
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectionPeriodArchiveTimerInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectionPeriodArchiveTriggerInterface;
use OCA\Dossiq\Listener\Support\TimerFire;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Turns a bezwaartermijn breach into the archive or the switch-off.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */
class ObjectionPeriodArchiveTimerFiredListener implements IEventListener {

	/**
	 * Build the listener.
	 *
	 * @param ObjectionPeriodArchiveTriggerInterface    $trigger        Reads and acts on the trigger.
	 * @param BackgroundServiceAccount $serviceAccount The identity a cron-driven fire writes as.
	 * @param LoggerInterface          $logger         Logs a failed fire.
	 */
	public function __construct(
		private readonly ObjectionPeriodArchiveTriggerInterface $trigger,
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
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof FlowTimerFiredEvent) === false) {
			return;
		}

		$metadata  = (new TimerFire())->metadataFrom(event: $event, source: ObjectionPeriodArchiveTimerInterface::METADATA_SOURCE);
		$triggerId = (string) ($metadata['triggerId'] ?? '');
		if ($metadata === null || $triggerId === '' || (new TimerFire())->isBreach(event: $event) === false) {
			return;
		}

		$failure = (new TimerFire())->runAsAccount(
			account: $this->serviceAccount,
			operation: fn () => $this->processTrigger(triggerId: $triggerId)
		);
		if ($failure !== null) {
			$this->logger->error(
				'Dossiq bezwaar: timer fire handling failed',
				['trigger' => $triggerId, 'error' => $failure->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Process the archive trigger as it is stored now, when it still exists.
	 *
	 * @param string $triggerId The trigger.
	 *
	 * @return void
	 */
	private function processTrigger(string $triggerId): void {
		$fresh = $this->trigger->find(triggerId: $triggerId);
		if ($fresh !== null) {
			$this->trigger->process(trigger: $fresh);
		}
	}//end processTrigger()
}//end class
