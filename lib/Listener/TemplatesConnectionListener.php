<?php

/**
 * Reports the Document templates connection when an app it depends on changes.
 *
 * The templates row is the one integriq row that only dossiq can answer: an
 * empty `beschikking_template_adapter` binds filinq's adapter when filinq is
 * enabled and the mock otherwise. Until now dossiq reported it only when an
 * administrator saved the templates setting, so a fresh install never told
 * integriq which adapter answers and the row read "Not checked yet" while every
 * beschikking was rendered by the mock (live, 30 Nov 2026, dossiq#7413).
 *
 * So the report also goes out when dossiq, integriq or filinq is enabled or
 * disabled: enabling dossiq or integriq is when integriq creates the row, and
 * filinq coming or going is what flips the answer.
 *
 * Registered by name with a LOW priority: integriq syncs the declaration into
 * rows on the same AppEnableEvent, and a report on a row that does not exist
 * yet is refused. Running after integriq's own listener means the row is there.
 *
 * Never throws: an app enable must not fail because a status report could not
 * be sent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Service\IntegrationStatusService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends the templates report after dossiq, integriq or filinq is enabled or disabled.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class TemplatesConnectionListener implements IEventListener {

	/**
	 * The app events this listener is registered for, by name.
	 *
	 * @var array<int, string>
	 */
	public const EVENTS = [
		'OCP\App\Events\AppEnableEvent',
		'OCP\App\Events\AppDisableEvent',
	];

	/**
	 * Below integriq's own listener (priority 0), so its sync runs first.
	 *
	 * @var int
	 */
	public const PRIORITY = -100;

	/**
	 * The apps whose enable or disable changes the row or creates it.
	 *
	 * @var array<int, string>
	 */
	public const WATCHED_APPS = ['dossiq', 'integriq', 'filinq'];

	/**
	 * Constructor.
	 *
	 * @param IntegrationStatusService $status Reports the templates connection.
	 * @param LoggerInterface          $logger Records a report that failed.
	 */
	public function __construct(
		private readonly IntegrationStatusService $status,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Report the templates connection when a watched app changed.
	 *
	 * @param Event $event The app enable or disable event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (method_exists($event, 'getAppId') === false) {
			return;
		}

		$appId = (string) $event->getAppId();
		if (in_array($appId, self::WATCHED_APPS, true) === false) {
			return;
		}

		try {
			$this->status->recordTemplates();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not report the Document templates connection after {changedApp} changed: {reason}',
				['app' => 'dossiq', 'changedApp' => $appId, 'reason' => $e->getMessage()]
			);
		}

		// The Decision tables card is reported, not derived from a setting
		// (dossiq#10473), so a fresh install sends it when its row is created.
		try {
			$this->status->recordDmn();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not report the Decision tables connection after {changedApp} changed: {reason}',
				['app' => 'dossiq', 'changedApp' => $appId, 'reason' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
