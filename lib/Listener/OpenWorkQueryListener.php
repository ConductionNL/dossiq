<?php

/**
 * Dossiq open work query listener.
 *
 * When a directory run or a SCIM deactivate removes an account, integriq asks
 * every app how much open work that account still holds, so a leaver's cases
 * are reported by number instead of guessed. Until dossiq answers, integriq's
 * run report reads "unknown" for dossiq. integriq reassigns nothing; the
 * answer only tells the administrator to run the leaver handover (#3226).
 *
 * The count is the leaver handover's own preview total: the cases the account
 * handles, the cases it coordinates and its open tasks. Drafts are left out,
 * as the handover leaves them out of its total, because nothing moves them.
 * A count that could not be made is not answered: integriq then reports
 * "unknown", which is true, rather than zero, which would be a guess.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\LeaverHandoverServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Integriq\Event\OpenWorkQueryEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers integriq's open-work query for an account that leaves.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
 */
class OpenWorkQueryListener implements IEventListener {

	/**
	 * Integriq's open-work query, named by string because integriq is optional.
	 */
	public const EVENT = 'OCA\\Integriq\\Event\\OpenWorkQueryEvent';

	/**
	 * The consumer id dossiq answers under.
	 */
	public const CONSUMER_ID = 'dossiq';

	/**
	 * Constructor.
	 *
	 * @param LeaverHandoverServiceInterface $handover       Counts what a leaver holds.
	 * @param BackgroundServiceAccount       $serviceAccount Reads every case, not only the caller's.
	 * @param LoggerInterface                $logger         Says why no answer was given.
	 */
	public function __construct(
		private readonly LeaverHandoverServiceInterface $handover,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer the query with the account's open work, or not at all.
	 *
	 * @param Event $event Integriq's OpenWorkQueryEvent; any other event is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
	 */
	public function handle(Event $event): void {
		// `instanceof` autoloads nothing: without integriq it is simply false.
		if (($event instanceof OpenWorkQueryEvent) === false) {
			return;
		}

		$userId = trim($event->getUserId());
		if ($userId === '') {
			return;
		}

		try {
			$preview = $this->serviceAccount->runAs(
				operation: fn (): array => $this->handover->preview(fromUser: $userId)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the open work of a leaving account could not be counted; integriq reports it as unknown',
				['user' => $userId, 'error' => $e->getMessage()]
			);
			return;
		}

		$event->answer(consumerId: self::CONSUMER_ID, count: (int)($preview['counts']['total'] ?? 0));
	}//end handle()
}//end class
