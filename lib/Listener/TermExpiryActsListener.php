<?php

/**
 * Dossiq TermExpiryActsListener
 *
 * Runs what a term declares to happen when it runs out, on the breach rung of
 * its timer: a remedy's `onExpiry` (archive the decision once the remedy term
 * passed without an objection). It listens beside TermTimerFiredListener,
 * which marks the term exceeded; it acts only on a term that is not completed
 * or withdrawn, so an objection lodged in time (which completes the remedy
 * term) leaves the decision alone.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\TermExpiryActsInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Listener\Support\TimerFire;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Hands a term whose timer breached to its declared expiry acts.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
class TermExpiryActsListener implements IEventListener {
	/**
	 * Statuses on which no expiry act runs any more.
	 *
	 * @var array<int, string>
	 */
	private const ENDED = ['completed', 'withdrawn'];

	/**
	 * Constructor.
	 *
	 * @param TermServiceInterface     $terms          Reads the term instance as stored now.
	 * @param TermExpiryActsInterface  $acts           Runs the declared acts.
	 * @param BackgroundServiceAccount $serviceAccount Who writes when the fire comes from cron.
	 * @param LoggerInterface          $logger         Logs a failed fire.
	 */
	public function __construct(
		private readonly TermServiceInterface $terms,
		private readonly TermExpiryActsInterface $acts,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle one timer fire.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof FlowTimerFiredEvent) === false || (new TimerFire())->isBreach(event: $event) === false) {
			return;
		}

		$metadata = (new TimerFire())->metadataFrom(event: $event, source: TermTimerServiceInterface::METADATA_SOURCE);
		$instanceId = (string)($metadata['termijnInstanceId'] ?? '');
		// The hersteltermijn helper timer of a paused term breaches too; that is the pause running out, not the term.
		if ($instanceId === '' || (string)($metadata['kind'] ?? '') === TermTimerServiceInterface::KIND_HERSTELTERMIJN) {
			return;
		}

		$failure = (new TimerFire())->runAsAccount(
			account: $this->serviceAccount,
			operation: fn () => $this->act(instanceId: $instanceId)
		);
		if ($failure !== null) {
			$this->logger->error(
				'Dossiq termijn: the expiry acts of a term failed',
				['instance' => $instanceId, 'error' => $failure->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Run the acts of the term as it is stored now, unless it ended.
	 *
	 * @param string $instanceId The term instance.
	 *
	 * @return void
	 */
	private function act(string $instanceId): void {
		$instance = $this->terms->getTermijnInstance($instanceId);
		if ($instance === null || in_array((string)($instance['status'] ?? ''), self::ENDED, true) === true) {
			return;
		}

		$this->acts->onBreach(instance: $instance);
	}//end act()
}//end class
