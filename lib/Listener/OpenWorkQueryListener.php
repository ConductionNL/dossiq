<?php

/**
 * Answers integriq's open-work query for an account that left.
 *
 * Integriq's directory sync and SCIM deactivate remove a person and then ask
 * every app, through `OCA\Integriq\Event\OpenWorkQueryEvent`, how much open
 * work that person still holds. Until an app answers, integriq's run report
 * reads `unknown` for it, never zero. dossiq answers with the total the leaver
 * handover preview counts: the open cases they handle, the cases they
 * coordinate and their open tasks. Nothing is reassigned here; the handover
 * itself stays an administrator's act.
 *
 * The count runs as the background service account. A directory run or a
 * SCIM call has no handler session, and a read as nobody would see no cases
 * and answer a confident zero. When the account is not configured, or the read
 * fails, the listener does not answer, so integriq keeps saying `unknown`.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-a-leavers-open-work-is-counted-for-integriqs-directory-sync-req-hand-08
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\LeaverHandoverServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Counts a leaver's open dossiq work for integriq.
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-a-leavers-open-work-is-counted-for-integriqs-directory-sync-req-hand-08
 *
 * @template-implements IEventListener<Event>
 */
class OpenWorkQueryListener implements IEventListener {

	/**
	 * Integriq's event, by name: integriq is an optional runtime dependency.
	 *
	 * @var string
	 */
	public const EVENT_CLASS = 'OCA\Integriq\Event\OpenWorkQueryEvent';

	/**
	 * Constructor.
	 *
	 * @param LeaverHandoverServiceInterface $handover       Counts what a leaver holds.
	 * @param BackgroundServiceAccount       $serviceAccount The account the count reads as.
	 * @param LoggerInterface                $logger         Records why no answer was given.
	 */
	public function __construct(
		private readonly LeaverHandoverServiceInterface $handover,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer the query with the leaver's open work, or stay silent.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-a-leavers-open-work-is-counted-for-integriqs-directory-sync-req-hand-08
	 */
	#[Override]
	public function handle(Event $event): void {
		// Instanceof on an absent class is false, so this is inert without integriq.
		if (($event instanceof \OCA\Integriq\Event\OpenWorkQueryEvent) === false) {
			return;
		}

		$userId = trim($event->getUserId());
		if ($userId === '') {
			return;
		}

		try {
			$preview = $this->serviceAccount->runAs(fn (): array => $this->handover->preview(fromUser: $userId));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not count the open work of a removed account; integriq reports it as unknown',
				['user' => $userId, 'exception' => $e->getMessage()]
			);
			return;
		}

		$event->answer(consumerId: AppIdentity::APP_ID, count: (int)($preview['counts']['total'] ?? 0));
	}//end handle()
}//end class
