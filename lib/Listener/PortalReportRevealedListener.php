<?php

/**
 * A custodian's reveal of a report's reporter, written for the custodians.
 *
 * Portaliq raises `OCA\Portaliq\Event\PortalReportRevealedEvent`
 * (`portal.report.revealed`) when a custodian allows a handler to see who
 * made a report filed without an account. This listener hands it to
 * {@see \OCA\Dossiq\Portal\PortalReportRevealRecorder}, which writes it on
 * the report's case for the case type's custodian group alone.
 *
 * 🔴 IT IMPORTS NO PORTALIQ CLASS, for the reason
 * {@see PortalClientWriteListener} gives, and IT NEVER THROWS: the reveal
 * already happened in portaliq, and a failed line must not undo it.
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
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Portal\PortalReportReveal;
use OCA\Dossiq\Portal\PortalReportRevealRecorder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands a reveal to the recorder.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportRevealedListener implements IEventListener {

	/**
	 * The portaliq event this listener is registered for.
	 *
	 * A plain string, never imported: see the class docblock.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\\Portaliq\\Event\\PortalReportRevealedEvent';

	/**
	 * The getters the event must carry.
	 *
	 * @var array<int, string>
	 */
	private const GETTERS = ['getReportId', 'getRequestedBy', 'getCustodian', 'getMotivation', 'getRevealedFields', 'getOccurredAt'];

	/**
	 * Constructor.
	 *
	 * @param PortalReportRevealRecorder $recorder Writes the reveal on the case.
	 * @param LoggerInterface            $logger   Logger.
	 */
	public function __construct(
		private readonly PortalReportRevealRecorder $recorder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Hand one reveal to the recorder.
	 *
	 * @param Event $event The portaliq reveal event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$values = [];
		foreach (self::GETTERS as $getter) {
			if (method_exists($event, $getter) === false) {
				return;
			}

			$values[$getter] = $event->{$getter}();
		}

		try {
			$this->recorder->record(
				reveal: new PortalReportReveal(
					reportId: (string)$values['getReportId'],
					requestedBy: (string)$values['getRequestedBy'],
					custodian: (string)$values['getCustodian'],
					motivation: (string)$values['getMotivation'],
					revealedFields: array_values(array_map('strval', (array)$values['getRevealedFields'])),
					occurredAt: (string)$values['getOccurredAt']
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'PortalReportRevealedListener: a reveal could not be written on the case',
				['error' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
