<?php

/**
 * Dossiq Vendor Render Settled Listener
 *
 * Hears filinq's VendorRenderSettledEvent: a decision template on a vendor
 * engine was rendered asynchronously, and filinq has now filed the vendor's
 * document or recorded why there is none. The outcome is written onto the
 * beschikking that waits on the vendor job through VendorRenderRecorder.
 *
 * The event is filinq's class, registered by name in CrossAppListenerRegistrar;
 * `instanceof` autoloads nothing, so without filinq this listener does nothing. A SETTLED RENDER IS A SYSTEM EVENT (it
 * arrives from integriq's status sweep in cron), so it is written as dossiq's
 * background service account (decision 242), never as whoever is signed in.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Service\DocumentVendor\VendorRenderRecorder;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Filinq\Event\VendorRenderSettledEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records a settled vendor render on the beschikking that waits on it.
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 *
 * @template-implements IEventListener<Event>
 */
class VendorRenderSettledListener implements IEventListener {
	/**
	 * Filinq's settled-render event.
	 */
	public const EVENT = 'OCA\\Filinq\\Event\\VendorRenderSettledEvent';

	/**
	 * Constructor.
	 *
	 * @param VendorRenderRecorder     $recorder       Writes the outcome on the beschikking.
	 * @param BackgroundServiceAccount $serviceAccount The identity every outcome is written as.
	 * @param LoggerInterface          $logger         Logger.
	 */
	public function __construct(
		private readonly VendorRenderRecorder $recorder,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a settled vendor render.
	 *
	 * @param Event $event Filinq's VendorRenderSettledEvent; any other event is ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$outcome = $this->outcomeOf(event: $event);
		if ($outcome === null) {
			return;
		}

		try {
			$this->serviceAccount->runAs(
				operation: fn (): bool => $this->recorder->record(outcome: $outcome)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: a settled vendor render could not be recorded on its beschikking',
				['case' => $outcome['caseId'], 'vendorJob' => $outcome['jobId'], 'status' => $outcome['status'], 'error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Read the outcome off filinq's event, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return array<string, mixed>|null caseId, jobId, status, fileId, checksumSha256 and error; null for another event.
	 *
	 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
	 */
	private function outcomeOf(Event $event): ?array {
		// `instanceof` autoloads nothing: without filinq it is simply false.
		if (($event instanceof VendorRenderSettledEvent) === false) {
			return null;
		}

		$outcome = [
			'caseId' => (string)$event->getCaseId(),
			'jobId' => (string)$event->getJobId(),
			'status' => (string)$event->getStatus(),
			'fileId' => null,
			'checksumSha256' => null,
			'error' => (string)$event->getError(),
		];
		if ($event->getFileId() !== null) {
			$outcome['fileId'] = (int)$event->getFileId();
		}

		if ($event->getChecksumSha256() !== null) {
			$outcome['checksumSha256'] = (string)$event->getChecksumSha256();
		}

		return $outcome;
	}//end outcomeOf()
}//end class
